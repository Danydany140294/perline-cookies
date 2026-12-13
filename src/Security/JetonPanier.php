<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Jeton anti-CSRF des actions du panier (ajouts, quantités, retraits, vider) et du paiement (choix de l'adresse,
 * création de la session Stripe). Un seul jeton, lié à la session du visiteur.
 *
 * Le jeton n'est PAS écrit dans les pages publiques (catalogue, fiches) : il ouvrirait une session pour chaque
 * visiteur et chaque robot. Le JavaScript le demande à /panier/jeton juste avant la première action, puis l'envoie
 * dans l'en-tête X-CSRF-TOKEN. Les formulaires classiques (bouton « Vider le panier ») le portent dans le champ _token.
 */
final class JetonPanier
{
    public const ID = 'panier';
    public const MESSAGE = 'Votre session a expiré : rechargez la page et réessayez.';

    public function __construct(private CsrfTokenManagerInterface $jetons)
    {
    }

    public function valeur(): string
    {
        return $this->jetons->getToken(self::ID)->getValue();
    }

    public function estValide(Request $request): bool
    {
        $valeur = $request->headers->get('X-CSRF-TOKEN') ?? $request->request->get('_token');
        if ($valeur === null && $request->getContentTypeFormat() === 'json') {
            $donnees = json_decode($request->getContent(), true);
            $valeur = is_array($donnees) ? ($donnees['_token'] ?? null) : null;
        }

        return is_string($valeur) && $valeur !== '' && $this->jetons->isTokenValid(new CsrfToken(self::ID, $valeur));
    }

    /**
     * Refus 403 : JSON pour les appels JavaScript, page d'erreur 403 pour un formulaire classique.
     *
     * @throws AccessDeniedHttpException (formulaire classique)
     */
    public function refus(Request $request): JsonResponse
    {
        if ($request->isXmlHttpRequest() || $request->getContentTypeFormat() === 'json' || in_array('application/json', $request->getAcceptableContentTypes(), true)) {
            return new JsonResponse(['success' => false, 'message' => self::MESSAGE, 'error' => self::MESSAGE], 403);
        }

        throw new AccessDeniedHttpException(self::MESSAGE);
    }
}
