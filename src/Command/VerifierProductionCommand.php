<?php

namespace App\Command;

use App\Service\ControleMiseEnService;
use App\Service\IdentiteBoutique;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Liste de contrôle AUTOMATIQUE avant (et après) une mise en ligne : chaque point est OK, À VOIR (conseil) ou REFUS
 * (à corriger avant d'ouvrir). La commande échoue s'il reste un REFUS. Elle n'affiche jamais un secret.
 *   docker compose exec app php bin/console app:verifier-production.
 */
#[AsCommand(name: 'app:verifier-production', description: 'Vérifie la configuration du serveur avant la mise en ligne (secrets, base, limites, e-mails, Stripe, sauvegardes)')]
class VerifierProductionCommand extends Command
{
    /** Limites de tentatives au-delà desquelles la protection est jugée trop permissive */
    public const LOGIN_MAX = 10;               // par 15 minutes et par adresse IP
    public const COMPTE_PAIEMENT_IP_MAX = 20;  // par heure et par adresse IP
    public const COMPTE_PAIEMENT_EMAIL_MAX = 5;
    public const PANIER_MAX = 300;             // ajouts au panier par minute et par adresse IP
    public const PAIEMENT_SESSION_MAX = 30;    // sessions de paiement par 15 minutes et par client

    /** Empreintes (sha256) de secrets publiés par erreur dans l'historique Git : à ne jamais réutiliser */
    private const SECRETS_GRILLES = ['833f262ebcfe801191af4921e46f1744564358d53da7ba1d1bf864c65880f5e6'];
    private const MOTS_DE_PASSE_FAIBLES = ['', 'password', 'root', 'user', 'admin', 'a-remplacer', 'motdepasse', 'perline', 'creaself', '123456'];

    /** @var list<array{string, string, string}> */
    private array $lignes = [];
    private int $refus = 0;

    public function __construct(
        private Connection $connexion,
        private IdentiteBoutique $boutique,
        private ControleMiseEnService $controle,
        #[Autowire('%kernel.environment%')] private string $environnement,
        #[Autowire('%kernel.debug%')] private bool $debug,
        #[Autowire('%env(default::APP_SECRET)%')] private ?string $secret,
        #[Autowire('%env(int:LOGIN_LIMITE)%')] private int $limiteConnexion,
        #[Autowire('%env(int:COMPTE_PAIEMENT_LIMITE_IP)%')] private int $limiteCompteIp,
        #[Autowire('%env(int:COMPTE_PAIEMENT_LIMITE_EMAIL)%')] private int $limiteCompteEmail,
        #[Autowire('%env(int:PANIER_LIMITE)%')] private int $limitePanier,
        #[Autowire('%env(int:PAIEMENT_SESSION_LIMITE)%')] private int $limitePaiement,
        #[Autowire('%env(bool:DEMO_INSCRIPTIONS_OUVERTES)%')] private bool $inscriptionsDemoOuvertes,
        #[Autowire('%env(default::MAILER_DSN)%')] private ?string $mailer,
        #[Autowire('%env(default::MESSENGER_TRANSPORT_DSN)%')] private ?string $messenger,
        #[Autowire('%env(default::STRIPE_PUBLIC_KEY)%')] private ?string $stripePublique,
        #[Autowire('%env(default::STRIPE_SECRET_KEY)%')] private ?string $stripeSecrete,
        #[Autowire('%env(default::STRIPE_WEBHOOK_SECRET)%')] private ?string $stripeWebhook,
        #[Autowire('%env(default::DOMAINE)%')] private ?string $domaine,
        #[Autowire('%env(default::DEFAULT_URI)%')] private ?string $adresseSite,
        #[Autowire('%env(default::ALERTE_EMAIL)%')] private ?string $alerteEmail,
        #[Autowire('%env(default::SAUVEGARDE_CLE_PUBLIQUE)%')] private ?string $clePublique,
        #[Autowire('%env(default::SAUVEGARDE_DESTINATION)%')] private ?string $destination,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $reel = !$this->boutique->modeDemo();
        $io->title(sprintf('Vérification de la mise en ligne (%s)', $reel ? 'boutique RÉELLE' : 'mode démonstration'));

        // Application
        $this->point('Environnement', 'prod' === $this->environnement && !$this->debug, 'APP_ENV=prod et APP_DEBUG=0 (les erreurs ne sont jamais affichées aux visiteurs)');
        $secret = (string) $this->secret;
        $this->point('Secret de l\'application', strlen($secret) >= 32 && !in_array($secret, self::MOTS_DE_PASSE_FAIBLES, true) && !in_array(hash('sha256', $secret), self::SECRETS_GRILLES, true),
            'APP_SECRET : au moins 32 caractères, propre à ce serveur, jamais un ancien secret publié (openssl rand -hex 32)');

        // Base de données
        $p = $this->connexion->getParams();
        $utilisateur = (string) ($p['user'] ?? '');
        $motDePasse = (string) ($p['password'] ?? '');
        $this->point('Base : utilisateur', !in_array(strtolower($utilisateur), ['root', 'user', 'admin', ''], true), 'utilisateur MySQL dédié (jamais « root » ni « user »)');
        $this->point('Base : mot de passe', strlen($motDePasse) >= 16 && !in_array(strtolower($motDePasse), self::MOTS_DE_PASSE_FAIBLES, true), 'au moins 16 caractères (openssl rand -hex 24), jamais « password »');
        try {
            $this->connexion->fetchOne('SELECT 1');
            $this->point('Base : connexion', true, 'la base répond');
        } catch (\Throwable $e) {
            $this->point('Base : connexion', false, 'la base ne répond pas : '.$e->getMessage());
        }

        // Limites de tentatives : refus si désactivées (0 ou moins) ou trop permissives
        $this->point('Limite de connexion', self::limiteAcceptable($this->limiteConnexion, self::LOGIN_MAX),
            sprintf('%d tentative(s) par 15 minutes et par adresse IP (autorisé : 1 à %d ; défaut 5)', $this->limiteConnexion, self::LOGIN_MAX));
        $this->point('Limite des créations de compte', self::limiteAcceptable($this->limiteCompteIp, self::COMPTE_PAIEMENT_IP_MAX) && self::limiteAcceptable($this->limiteCompteEmail, self::COMPTE_PAIEMENT_EMAIL_MAX),
            sprintf('%d par heure et par IP (1 à %d), %d par heure et par e-mail (1 à %d)', $this->limiteCompteIp, self::COMPTE_PAIEMENT_IP_MAX, $this->limiteCompteEmail, self::COMPTE_PAIEMENT_EMAIL_MAX));
        $this->point('Limite du panier et du paiement', self::limiteAcceptable($this->limitePanier, self::PANIER_MAX) && self::limiteAcceptable($this->limitePaiement, self::PAIEMENT_SESSION_MAX),
            sprintf('%d ajouts par minute et par IP (1 à %d), %d sessions de paiement par 15 minutes et par client (1 à %d)', $this->limitePanier, self::PANIER_MAX, $this->limitePaiement, self::PAIEMENT_SESSION_MAX));
        $this->point('Création de compte en démonstration', !$this->inscriptionsDemoOuvertes, $this->inscriptionsDemoOuvertes
            ? 'DEMO_INSCRIPTIONS_OUVERTES=1 : réservé aux tests de bout en bout, à retirer du .env (la démo publique ne doit collecter aucune donnée réelle)'
            : 'fermée en mode démonstration (DEMO_INSCRIPTIONS_OUVERTES absente ou à 0)');

        // E-mails
        $mailer = (string) $this->mailer;
        $this->point('Envoi des e-mails', !str_starts_with($mailer, 'null://') && '' !== $mailer, 'MAILER_DSN : un vrai service d\'envoi (aujourd\'hui : '.(str_starts_with($mailer, 'null://') ? 'aucun e-mail ne part' : 'configuré').')', $reel);
        $this->point('E-mails par le worker', !str_starts_with((string) $this->messenger, 'sync://'), 'les e-mails passent par le worker (nouvel essai automatique en cas de panne du service d\'envoi)', false);
        $this->point('Destinataire des alertes', '' !== (string) $this->alerteEmail || '' !== $this->boutique->emailAlertes(), 'ALERTE_EMAIL ou « E-mail des alertes » des Paramètres');

        // Stripe
        $publique = (string) $this->stripePublique;
        $secrete = (string) $this->stripeSecrete;
        $cles = $reel ? (str_starts_with($publique, 'pk_live_') && str_starts_with($secrete, 'sk_live_')) : (str_starts_with($publique, 'pk_') && str_starts_with($secrete, 'sk_'));
        $this->point('Clés Stripe', $cles && !str_contains($secrete, 'a-remplacer'), $reel ? 'clés LIVE (pk_live_, sk_live_) pour encaisser de vrais paiements' : 'clés de test en démonstration');
        if (!$reel && str_starts_with($secrete, 'sk_live_')) {
            $this->point('Clés Stripe et démonstration', false, 'clé LIVE avec le mode démonstration : de vrais paiements seraient encaissés', false);
        }
        $this->point('Secret du webhook Stripe', str_starts_with((string) $this->stripeWebhook, 'whsec_') && !str_contains((string) $this->stripeWebhook, 'a-remplacer'), 'STRIPE_WEBHOOK_SECRET (whsec_...) du point d\'entrée /webhook/stripe de CE serveur');

        // Adresse du site
        $domaine = (string) $this->domaine;
        $this->point('Nom de domaine', '' !== $domaine && !str_contains($domaine, 'localhost') && !str_starts_with($domaine, 'http://'), 'DOMAINE : le vrai nom de domaine (HTTPS automatique)', $reel);
        $this->point('Adresse du site (liens des e-mails)', self::adresseSiteAcceptable((string) $this->adresseSite),
            'DEFAULT_URI : l\'adresse publique en https:// (ex. https://perlinecookies.com), sinon les liens des e-mails envoyés par le worker pointent vers localhost');

        // Sauvegardes
        $this->point('Copie hors du serveur', '' !== (string) $this->destination, 'SAUVEGARDE_DESTINATION : sans elle, la perte du serveur emporte aussi les sauvegardes', $reel);
        if ('' !== (string) $this->destination) {
            $this->point('Chiffrement des sauvegardes', str_starts_with((string) $this->clePublique, 'age1'), 'SAUVEGARDE_CLE_PUBLIQUE (age1...) : jamais de sauvegarde en clair hors du serveur');
        } else {
            $this->point('Chiffrement des sauvegardes', str_starts_with((string) $this->clePublique, 'age1'), 'SAUVEGARDE_CLE_PUBLIQUE (age1...) conseillée', false);
        }

        // Comptes
        // Rôles entre guillemets : « ROLE_ADMIN » seul, jamais « ROLE_ADMIN_DEMO » (compte de démonstration)
        $admins = (int) $this->connexion->fetchOne("SELECT COUNT(*) FROM user WHERE roles LIKE '%\"ROLE_ADMIN\"%'");
        $comptesTest = (int) $this->connexion->fetchOne("SELECT COUNT(*) FROM user WHERE roles LIKE '%\"ROLE_ADMIN\"%' AND (email LIKE '%@perline.test' OR email LIKE '%@exemple.%' OR email = 'admin@creaself.com')");
        $comptesDemo = (int) $this->connexion->fetchOne("SELECT COUNT(*) FROM user WHERE roles LIKE '%ROLE_ADMIN_DEMO%' OR roles LIKE '%ROLE_CLIENT_DEMO%'");
        $this->point('Compte administrateur', $admins > 0, sprintf('%d compte(s) administrateur (php bin/console app:creer-admin)', $admins), false);
        $this->point('Comptes de test', 0 === $comptesTest, 'aucun compte administrateur de test (@perline.test, @exemple..., admin@creaself.com)');
        // Boutique réelle : les comptes de démonstration sont gardés mais désactivés (connexion refusée, sessions fermées)
        $this->point('Comptes de démonstration', true, $reel
            ? sprintf('%d compte(s) de démonstration désactivé(s) : aucune connexion possible (DEMO_*_MDP peuvent être vidés dans .env)', $comptesDemo)
            : sprintf('%d compte(s) de démonstration (site vitrine, remis à neuf chaque nuit)', $comptesDemo), false);

        // Exigences du mode réel (liste de contrôle de la page « Mise en service ») : identité légale, contact, pages légales.
        // Les clés Stripe, le webhook, les e-mails, l'adresse du site et les sauvegardes sont vérifiés plus haut.
        foreach ($this->controle->points() as $p) {
            if ('identite' === $p['groupe']) {
                $this->point($p['libelle'], $p['ok'], $p['ok'] ? $p['etat'] : $p['etat'].' : '.$p['a_faire'], $reel);
            }
        }
        $this->point('Mode', true, $reel ? 'boutique réelle (page « Mise en service », ou BOUTIQUE_MODE_DEMO=0)' : 'démonstration : bandeau, filigrane, site non indexé (bascule : page « Mise en service »)', false);

        $io->table(['Point', 'Résultat', 'Détail'], $this->lignes);
        if ($this->refus > 0) {
            $io->error(sprintf('%d point(s) à corriger avant la mise en ligne.', $this->refus));

            return Command::FAILURE;
        }
        $io->success('Configuration prête.');

        return Command::SUCCESS;
    }

    /** Une limite de tentatives protège si elle est active (au moins 1) et pas trop permissive (au plus $maximum). */
    public static function limiteAcceptable(int $valeur, int $maximum): bool
    {
        return $valeur >= 1 && $valeur <= $maximum;
    }

    /** L'adresse des liens des e-mails : renseignée, publique (jamais localhost) et en HTTPS. */
    public static function adresseSiteAcceptable(string $adresse): bool
    {
        $adresse = trim($adresse);

        return '' !== $adresse && !str_contains(strtolower($adresse), 'localhost') && str_starts_with($adresse, 'https://');
    }

    /** @param bool $bloquant faux : un échec n'est qu'un conseil (« À VOIR ») */
    private function point(string $nom, bool $ok, string $detail, bool $bloquant = true): void
    {
        $resultat = $ok ? 'OK' : ($bloquant ? 'REFUS' : 'À VOIR');
        $this->refus += (!$ok && $bloquant) ? 1 : 0;
        $this->lignes[] = [$nom, $resultat, $detail];
    }
}
