<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationForm;
use App\Security\LoginFormAuthenticator;
use App\Service\VerificationEmail;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\UserAuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\PreAuthenticatedUserBadge;

/**
 * Création de compte PENDANT le paiement (lot 3) : le client saisit ses informations, son compte est créé, il est connecté
 * pour la session du paiement et peut payer tout de suite. Son adresse e-mail reste à confirmer : l'e-mail de confirmation part
 * immédiatement, et il ne pourra PAS se reconnecter plus tard tant qu'il n'a pas cliqué sur le lien (règle inchangée :
 * VerifieEmailChecker continue de refuser toute connexion par formulaire). Seule la session ouverte ici échappe à ce contrôle.
 */
class PaiementCompteController extends AbstractController
{
    public const ID_JETON = 'paiement_creer_compte';

    #[Route('/paiement/creer-compte', name: 'app_paiement_creer_compte', methods: ['POST'])]
    public function creer(
        Request $request,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $entityManager,
        VerificationEmail $verification,
        UserAuthenticatorInterface $userAuthenticator,
        LoginFormAuthenticator $authenticator,
        LoggerInterface $logger,
        RateLimiterFactory $comptePaiementIpLimiter,
        RateLimiterFactory $comptePaiementEmailLimiter,
    ): JsonResponse {
        if ($this->getUser() instanceof User) {
            return new JsonResponse(['success' => false, 'error' => 'Vous êtes déjà connecté.'], 409);
        }

        $donnees = 'json' === $request->getContentTypeFormat() ? $request->toArray() : $request->request->all();
        if (!$this->isCsrfTokenValid(self::ID_JETON, (string) ($donnees['_token'] ?? ''))) {
            return new JsonResponse(['success' => false, 'error' => 'Session expirée : rechargez la page et réessayez.'], 403);
        }

        // Limite de débit : par adresse IP, puis par adresse e-mail (évite la création en masse et l'envoi répété d'e-mails à un tiers).
        $limites = [$comptePaiementIpLimiter->create($request->getClientIp() ?? 'inconnue')->consume()];
        $emailSaisi = mb_strtolower(trim((string) ($donnees['email'] ?? '')));
        if ('' !== $emailSaisi) {
            $limites[] = $comptePaiementEmailLimiter->create($emailSaisi)->consume();
        }
        foreach ($limites as $limite) {
            if (!$limite->isAccepted()) {
                $reponse = new JsonResponse(['success' => false, 'error' => 'Trop de tentatives de création de compte. Merci de réessayer dans quelques minutes.'], 429);
                $reponse->headers->set('Retry-After', (string) max(1, $limite->getRetryAfter()->getTimestamp() - time()));

                return $reponse;
            }
        }

        $user = new User();
        $form =$this->createForm(RegistrationForm::class, $user, ['csrf_protection' => false]);
        $form->submit([
            'Nom' => $donnees['nom'] ?? '',
            'Prenom' => $donnees['prenom'] ?? '',
            'email' => $donnees['email'] ?? '',
            'Telephone' => $donnees['telephone'] ?? '',
            'plainPassword' => $donnees['mot_de_passe'] ?? '',
        ]);

        if (!$form->isValid()) {
            return new JsonResponse(['success' => false, 'errors' => $this->erreurs($form)], 422);
        }

        /** @var string $motDePasse */
        $motDePasse = $form->get('plainPassword')->getData();
        $user->setPassword($hasher->hashPassword($user, $motDePasse));
        $user->setRoles(['ROLE_USER']);
        $user->setEmailVerifie(false); // l'adresse reste à confirmer
        $entityManager->persist($user);
        $entityManager->flush();

        $emailEnvoye = true;
        try {
            $verification->envoyerInscription($user);
        } catch (\Throwable $e) {
            $emailEnvoye = false;
            $logger->error('Compte créé au paiement : échec de l\'envoi de l\'e-mail de confirmation.', ['erreur' => $e->getMessage()]);
        }

        // Connexion de la SEULE session du paiement : le badge de pré-authentification saute le contrôle « e-mail confirmé ».
        // Le panier de la session est migré vers le compte par LoginFormAuthenticator::onAuthenticationSuccess.
        $userAuthenticator->authenticateUser($user, $authenticator, $request, [new PreAuthenticatedUserBadge()]);
        $request->getSession()->set('paiement_email_a_confirmer', $user->getEmail());

        return new JsonResponse([
            'success' => true,
            'email' => $user->getEmail(),
            'email_envoye' => $emailEnvoye,
            'message' => sprintf('Votre compte est créé. Un e-mail de confirmation a été envoyé à %s : cliquez sur le lien qu\'il contient pour pouvoir vous reconnecter plus tard.', $user->getEmail()),
            'redirect' => $this->generateUrl('app_paiement'),
        ], 201);
    }

    /** Jeton CSRF de la création de compte (la page de paiement l'intègre ; point d'accès utile aux tests et au futur écran de paiement). */
    #[Route('/paiement/creer-compte/jeton', name: 'app_paiement_creer_compte_jeton', methods: ['GET'])]
    public function jeton(): JsonResponse
    {
        $reponse = new JsonResponse(['token' => $this->container->get('security.csrf.token_manager')->getToken(self::ID_JETON)->getValue()]);
        $reponse->headers->set('Cache-Control', 'no-store, private');

        return $reponse;
    }

    /** @return array<string, list<string>> messages d'erreur par champ du formulaire (noms en minuscules, comme la requête) */
    private function erreurs(FormInterface $form): array
    {
        $noms = ['Nom' => 'nom', 'Prenom' => 'prenom', 'email' => 'email', 'Telephone' => 'telephone', 'plainPassword' => 'mot_de_passe'];
        $resultat = [];
        foreach ($form->getErrors(true) as $erreur) {
            $origine = $erreur->getOrigin();
            $cle = $noms[$origine?->getName() ?? ''] ?? 'general';
            $message = $erreur->getMessage();
            if ('email' === $cle && str_contains($message, 'There is already an account')) {
                $message = 'Un compte existe déjà avec cette adresse e-mail : connectez-vous ou réinitialisez votre mot de passe.';
            }
            $resultat[$cle][] = $message;
        }

        return $resultat;
    }
}
