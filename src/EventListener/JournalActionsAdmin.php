<?php

namespace App\EventListener;

use App\Entity\Box;
use App\Entity\Commande;
use App\Entity\JournalAdmin;
use App\Entity\FaqEntree;
use App\Entity\Produit;
use App\Entity\ProduitImage;
use App\Entity\TuileAccueil;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Journalise automatiquement les actions sensibles faites DANS l'administration (requête /admin par un administrateur ou un
 * gestionnaire connecté) : prix, stock, taux de TVA, activation / désactivation, rôles, suppressions.
 * Les mouvements de stock causés par les commandes des clients ne sont pas des actions d'administration : ils ne sont pas journalisés ici.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
class JournalActionsAdmin
{
    /** @var array<class-string, array<string, string>> champ => libellé */
    public const SUIVI = [
        Produit::class => ['prix' => 'Prix', 'stock' => 'Stock', 'isActive' => 'Actif', 'tauxTva' => 'Taux de TVA', 'allergenes' => 'Allergènes', 'ingredients' => 'Ingrédients', 'poidsGrammes' => 'Poids (g)', 'conservation' => 'Conservation', 'conseils' => 'Conseils', 'nouveauteJusquAu' => "Nouveauté jusqu'au", 'editionLimitee' => 'Édition limitée', 'disponibleDu' => 'Disponible du', 'disponibleJusquAu' => "Disponible jusqu'au", 'misEnAvant' => 'Mise à la une', 'ordreMiseEnAvant' => 'Ordre à la une'],
        Box::class => ['prix' => 'Prix', 'prix6' => 'Prix 6', 'prix12' => 'Prix 12', 'prix24' => 'Prix 24', 'isActive' => 'Actif', 'tauxTva' => 'Taux de TVA'],
        FaqEntree::class => ['rubrique' => 'Rubrique', 'question' => 'Question', 'reponse' => 'Réponse', 'ordre' => 'Ordre', 'publiee' => 'Publiée', 'relueParLaPatissiere' => 'Relue par la pâtissière'],
        ProduitImage::class => ['fichier' => 'Photo', 'texteAlternatif' => 'Texte alternatif', 'ordre' => 'Ordre', 'principale' => 'Photo principale'],
        TuileAccueil::class => ['role' => 'Tuile', 'active' => 'Affichée', 'titre' => 'Titre', 'texte' => 'Texte', 'lien' => 'Lien', 'image' => 'Photo', 'video' => 'Vidéo', 'pointX' => 'Point central X', 'pointY' => 'Point central Y'],
        User::class => ['roles' => 'Rôles', 'nom' => 'Nom', 'prenom' => 'Prénom', 'telephone' => 'Téléphone', 'email' => 'E-mail'],
    ];

    /** Données personnelles : le journal ne se purge jamais, on y garde QUE le fait que le champ a été modifié, pas sa valeur (RGPD). */
    private const SANS_VALEUR = [
        User::class => ['nom', 'prenom', 'telephone', 'email'],
    ];

    /** Contenus éditoriaux dont les créations et les suppressions sont aussi journalisées (en plus des modifications). */
    private const CREATIONS_ET_SUPPRESSIONS = [FaqEntree::class, TuileAccueil::class, ProduitImage::class];

    /** @var list<array{0: string, 1: object}> créations en attente de leur identifiant (connu après l'écriture) */
    private array $creations = [];

    public function __construct(private Security $security, private RequestStack $requetes)
    {
    }

    /** Après l'écriture : les nouveaux contenus ont un identifiant, on peut les inscrire au journal. */
    public function postFlush(PostFlushEventArgs $args): void
    {
        if ([] === $this->creations) {
            return;
        }
        $attente = $this->creations;
        $this->creations = []; // vidé AVANT d'écrire : l'écriture du journal relance les écouteurs
        /** @var EntityManagerInterface $em */
        $em = $args->getObjectManager();
        foreach ($attente as [$auteur, $entite]) {
            $em->persist(new JournalAdmin($auteur, JournalAdmin::ACTION_CREATION, $this->nomEntite($entite), $entite->getId(), $this->libelle($entite), null, $this->apercu($entite, $em)));
        }
        $em->flush();
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $auteur = $this->auteur();
        if ($auteur === null) {
            return;
        }

        /** @var EntityManagerInterface $em */
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $meta = $em->getClassMetadata(JournalAdmin::class);
        $lignes = [];

        foreach ($uow->getScheduledEntityUpdates() as $entite) {
            $suivi = self::SUIVI[$entite::class] ?? null;
            if ($suivi === null) {
                continue;
            }
            $avant = $apres = [];
            foreach ($uow->getEntityChangeSet($entite) as $champ => $changement) {
                $ancien = $changement[0];
                $nouveau = $changement[1];
                if (!isset($suivi[$champ]) || $this->normaliser($ancien) === $this->normaliser($nouveau)) {
                    continue;
                }
                if (in_array($champ, self::SANS_VALEUR[$entite::class] ?? [], true)) {
                    $avant[$suivi[$champ]] = '(donnée personnelle)';
                    $apres[$suivi[$champ]] = '(modifiée)';
                    continue;
                }
                $avant[$suivi[$champ]] = $this->normaliser($ancien);
                $apres[$suivi[$champ]] = $this->normaliser($nouveau);
            }
            if ($avant === []) {
                continue;
            }
            $lignes[] = new JournalAdmin($auteur, $this->action($avant, $apres), $this->nomEntite($entite), $entite->getId(), $this->libelle($entite), $avant, $apres);
        }

        foreach ($uow->getScheduledEntityInsertions() as $entite) {
            if (\in_array($entite::class, self::CREATIONS_ET_SUPPRESSIONS, true)) {
                $this->creations[] = [$auteur, $entite];
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entite) {
            if ($entite instanceof Produit || $entite instanceof Box || $entite instanceof User || $entite instanceof Commande) {
                $lignes[] = new JournalAdmin($auteur, JournalAdmin::ACTION_SUPPRESSION, $this->nomEntite($entite), $entite->getId(), $this->libelle($entite));
            } elseif (\in_array($entite::class, self::CREATIONS_ET_SUPPRESSIONS, true)) {
                $lignes[] = new JournalAdmin($auteur, JournalAdmin::ACTION_SUPPRESSION, $this->nomEntite($entite), $entite->getId(), $this->libelle($entite), $this->apercu($entite, $em), null);
            }
        }

        foreach ($lignes as $ligne) {
            $em->persist($ligne);
            $uow->computeChangeSet($meta, $ligne);
        }
    }

    /** E-mail du back-office connecté si on est dans une requête d'administration, sinon null. */
    private function auteur(): ?string
    {
        $requete = $this->requetes->getMainRequest();
        // Le chemin d'abord : hors administration (webhook Stripe, site), on ne touche JAMAIS à la session ni à l'utilisateur
        // (sinon une requête portant un cookie de session attend le verrou de cette session pendant une transaction).
        if ($requete === null || !str_starts_with($requete->getPathInfo(), '/admin')) {
            return null;
        }
        $utilisateur = $this->security->getUser();
        if (!$utilisateur instanceof User) {
            return null;
        }

        return $this->security->isGranted('ROLE_GESTIONNAIRE') ? $utilisateur->getEmail() : null;
    }

    /** @param array<string, mixed> $avant @param array<string, mixed> $apres */
    private function action(array $avant, array $apres): string
    {
        if (isset($apres['Rôles'])) {
            return JournalAdmin::ACTION_ROLES;
        }
        if (count($apres) === 1 && isset($apres['Actif'])) {
            return $apres['Actif'] === true ? JournalAdmin::ACTION_REACTIVATION : JournalAdmin::ACTION_DESACTIVATION;
        }

        return JournalAdmin::ACTION_MODIFICATION;
    }

    /** @return array<string, mixed> les champs suivis d'un contenu, au moment de sa création ou de sa suppression */
    private function apercu(object $entite, EntityManagerInterface $em): array
    {
        $meta = $em->getClassMetadata($entite::class);
        $resultat = [];
        foreach (self::SUIVI[$entite::class] as $champ => $libelle) {
            if ($meta->hasField($champ)) {
                $resultat[$libelle] = $this->normaliser($meta->getFieldValue($entite, $champ));
            }
        }

        return $resultat;
    }

    private function normaliser(mixed $valeur): mixed
    {
        // Les dates sont gardées en texte court : lisibles et comparables (jamais l'objet brut)
        if ($valeur instanceof \DateTimeInterface) {
            return '00:00' === $valeur->format('H:i') ? $valeur->format('Y-m-d') : $valeur->format('Y-m-d H:i');
        }
        if (is_numeric($valeur) && !is_int($valeur)) {
            return (float) $valeur;
        }

        return $valeur;
    }

    private function nomEntite(object $entite): string
    {
        return (new \ReflectionClass($entite))->getShortName();
    }

    private function libelle(object $entite): string
    {
        return match (true) {
            $entite instanceof Produit => 'Cookie « ' . $entite->getName() . ' »',
            $entite instanceof Box => 'Box « ' . $entite->getNom() . ' »',
            $entite instanceof User => 'Utilisateur ' . $entite->getEmail(),
            $entite instanceof Commande => 'Commande ' . $entite->getNumeroCommande(),
            $entite instanceof FaqEntree => 'Question « ' . $entite->getQuestion() . ' »',
            $entite instanceof TuileAccueil => 'Tuile de l\'accueil « ' . $entite->getRole() . ' »',
            $entite instanceof ProduitImage => 'Photo « ' . $entite->getFichier() . ' »',
            default => $this->nomEntite($entite),
        };
    }
}
