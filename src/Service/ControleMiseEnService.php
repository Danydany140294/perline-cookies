<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Liste de contrôle « peut-on vendre réellement ? » de la page « Mise en service » (et de app:verifier-production en
 * mode réel). Chaque point dit ce qui manque et ce qu'il faut faire.
 *
 * Aucune valeur secrète n'en sort jamais : pour une clé ou un secret, seulement « présente / absente » et son préfixe
 * (pk_live, sk_test, whsec...). Les adresses e-mail ne sont pas recopiées non plus.
 */
class ControleMiseEnService
{
    /** Morceaux des valeurs d'exemple de config/boutique.yaml : une valeur qui en contient un n'est pas réelle. */
    private const FICTIF = ['exemple', 'example', '.invalid', 'à renseigner', 'a renseigner', 'à définir', 'a definir', 'prénom nom', '00000', 'a-remplacer', 'lorem'];

    public function __construct(
        private IdentiteBoutique $boutique,
        #[Autowire('%env(default::STRIPE_PUBLIC_KEY)%')] private ?string $stripePublique,
        #[Autowire('%env(default::STRIPE_SECRET_KEY)%')] private ?string $stripeSecrete,
        #[Autowire('%env(default::STRIPE_WEBHOOK_SECRET)%')] private ?string $stripeWebhook,
        #[Autowire('%env(default::MAILER_DSN)%')] private ?string $mailer,
        #[Autowire('%env(default::DEFAULT_URI)%')] private ?string $adresseSite,
        #[Autowire('%env(default::SAUVEGARDE_DESTINATION)%')] private ?string $sauvegardeDestination,
        #[Autowire('%env(default::SAUVEGARDE_CLE_PUBLIQUE)%')] private ?string $sauvegardeCle,
    ) {
    }

    /**
     * @return list<array{cle: string, groupe: string, libelle: string, ok: bool, etat: string, a_faire: string}>
     */
    public function points(): array
    {
        $publique = trim((string) $this->stripePublique);
        $secrete = trim((string) $this->stripeSecrete);
        $webhook = trim((string) $this->stripeWebhook);
        $b = $this->boutique;

        $points = [];
        $points[] = self::point('stripe_cles', 'paiement', 'Clés Stripe live', str_starts_with($publique, 'pk_live_') && str_starts_with($secrete, 'sk_live_') && !self::fictif($secrete),
            sprintf('clé publique : %s · clé secrète : %s', self::prefixe($publique), self::prefixe($secrete)),
            'Dans le .env du serveur : STRIPE_PUBLIC_KEY=pk_live_… et STRIPE_SECRET_KEY=sk_live_… (tableau de bord Stripe, mode live, « Développeurs → Clés API »).');
        $points[] = self::point('stripe_webhook', 'paiement', 'Secret du webhook Stripe', str_starts_with($webhook, 'whsec_') && !self::fictif($webhook),
            'secret : '.self::prefixe($webhook),
            'Créer le point d\'entrée LIVE https://votre-domaine/webhook/stripe dans Stripe (mode live), puis STRIPE_WEBHOOK_SECRET=whsec_… de CE point d\'entrée dans le .env du serveur (pas celui du mode test).');

        $points[] = self::point('identite_nom', 'identite', 'Nom de la boutique et raison sociale', self::reel($b->get('nom_marque')) && self::reel($b->get('raison_sociale')) && self::reel($b->get('forme_juridique')),
            self::reel($b->get('raison_sociale')) ? 'renseignés' : 'valeur d\'exemple',
            'Paramètres de la boutique → Identité légale : nom de la marque, raison sociale, forme juridique.');
        $points[] = self::point('identite_siret', 'identite', 'SIRET', self::siretValide($b->get('siret')),
            self::siretValide($b->get('siret')) ? '14 chiffres' : ('' === trim($b->get('siret')) ? 'absent' : 'valeur d\'exemple ou incomplète'),
            'Paramètres de la boutique → Identité légale : le SIRET de l\'entreprise (14 chiffres).');
        $adresse = self::reel($b->get('adresse_rue')) && self::reel($b->get('adresse_ville')) && 1 === preg_match('/^\d{5}$/', trim($b->get('adresse_code_postal'))) && '00000' !== trim($b->get('adresse_code_postal'));
        $points[] = self::point('identite_adresse', 'identite', 'Adresse du siège', $adresse,
            $adresse ? 'renseignée' : 'valeur d\'exemple',
            'Paramètres de la boutique → Identité légale : rue, code postal, ville.');
        $contact = self::emailReel($b->emailContact()) && self::emailReel($b->get('email_expediteur'));
        $points[] = self::point('identite_email', 'identite', 'E-mail de contact réel', $contact,
            $contact ? 'renseigné' : 'adresse d\'exemple (exemple.invalid) ou absente',
            'Paramètres de la boutique → Contact : e-mail de contact et e-mail d\'expédition sur votre domaine (jamais @exemple.invalid).');
        $legales = $this->pagesLegalesRemplies();
        $points[] = self::point('pages_legales', 'identite', 'CGV et mentions légales remplies', [] === $legales,
            [] === $legales ? 'complètes' : 'à compléter : '.implode(', ', $legales),
            'Paramètres de la boutique → Identité légale et Pages légales : directeur de la publication, médiateur, hébergeur, service d\'e-mails, horaires, date de mise à jour. Faire relire CGV et mentions légales.');

        $mailer = trim((string) $this->mailer);
        $points[] = self::point('mailer', 'serveur', 'Envoi réel des e-mails', self::mailerReel($mailer),
            '' === $mailer ? 'absent' : (self::mailerReel($mailer) ? 'service d\'envoi configuré' : 'aucun e-mail ne part (null://) ou serveur local de test'),
            'Dans le .env du serveur : MAILER_DSN du vrai service d\'envoi (ex. smtp://… ou brevo+api://…).');
        $uri = trim((string) $this->adresseSite);
        $points[] = self::point('default_uri', 'serveur', 'Adresse du site en https', self::adresseHttps($uri),
            '' === $uri ? 'absente' : (self::adresseHttps($uri) ? 'https' : (str_contains(strtolower($uri), 'localhost') ? 'localhost' : 'pas en https')),
            'Dans le .env du serveur : DEFAULT_URI=https://votre-domaine (liens des e-mails).');
        $sauvegardes = '' !== trim((string) $this->sauvegardeDestination) && str_starts_with(trim((string) $this->sauvegardeCle), 'age1');
        $points[] = self::point('sauvegardes', 'serveur', 'Sauvegardes chiffrées hors du serveur', $sauvegardes,
            sprintf('copie hors serveur : %s · chiffrement : %s', '' !== trim((string) $this->sauvegardeDestination) ? 'configurée' : 'absente', str_starts_with(trim((string) $this->sauvegardeCle), 'age1') ? 'clé age présente' : 'absent'),
            'Dans le .env du serveur : SAUVEGARDE_DESTINATION (copie hors du serveur) et SAUVEGARDE_CLE_PUBLIQUE=age1… (chiffrement).');

        return $points;
    }

    /** Tous les points sont-ils au vert ? */
    public function pret(): bool
    {
        foreach ($this->points() as $point) {
            if (!$point['ok']) {
                return false;
            }
        }

        return true;
    }

    /** Préfixe d'une clé, jamais sa valeur : « pk_live », « sk_test », « whsec », « absente » ou « format inconnu ». */
    public static function prefixe(string $valeur): string
    {
        $valeur = trim($valeur);
        if ('' === $valeur) {
            return 'absente';
        }
        if (1 === preg_match('/^(pk|sk|rk)_(live|test)_/', $valeur, $m)) {
            return $m[1].'_'.$m[2];
        }
        if (str_starts_with($valeur, 'whsec_')) {
            return self::fictif($valeur) ? 'whsec (valeur d\'exemple)' : 'whsec (présent)';
        }

        return 'format inconnu';
    }

    public static function fictif(string $valeur): bool
    {
        $valeur = mb_strtolower(trim($valeur));
        foreach (self::FICTIF as $morceau) {
            if (str_contains($valeur, $morceau)) {
                return true;
            }
        }

        return false;
    }

    public static function reel(string $valeur): bool
    {
        return '' !== trim($valeur) && !self::fictif($valeur);
    }

    public static function emailReel(string $email): bool
    {
        return false !== filter_var(trim($email), \FILTER_VALIDATE_EMAIL) && !self::fictif($email);
    }

    /** SIRET : 14 chiffres (espaces ignorés), jamais que des zéros. */
    public static function siretValide(string $siret): bool
    {
        $chiffres = preg_replace('/\s+/', '', $siret) ?? '';

        return 1 === preg_match('/^\d{14}$/', $chiffres) && '00000000000000' !== $chiffres;
    }

    /** Un vrai service d'envoi : ni vide, ni null://, ni un serveur de test local (Mailpit sur 127.0.0.1). */
    public static function mailerReel(string $dsn): bool
    {
        $dsn = strtolower(trim($dsn));

        return '' !== $dsn && !str_starts_with($dsn, 'null://') && !str_contains($dsn, '127.0.0.1') && !str_contains($dsn, 'localhost') && !str_contains($dsn, 'mailpit');
    }

    public static function adresseHttps(string $adresse): bool
    {
        $adresse = trim($adresse);

        return str_starts_with($adresse, 'https://') && !str_contains(strtolower($adresse), 'localhost') && !self::fictif($adresse);
    }

    /** @return list<string> libellés des champs des pages légales encore vides ou d'exemple */
    private function pagesLegalesRemplies(): array
    {
        $manquants = [];
        foreach ([
            'directeur_publication' => 'directeur de la publication',
            'mediateur' => 'médiateur',
            'hebergeur_nom' => 'hébergeur',
            'hebergeur_adresse' => 'adresse de l\'hébergeur',
            'hebergeur_pays_donnees' => 'pays des données',
            'service_emails' => 'service d\'e-mails',
            'horaires_service_client' => 'horaires du service client',
            'date_maj_pages_legales' => 'date de mise à jour',
        ] as $cle => $libelle) {
            if (!self::reel($this->boutique->get($cle))) {
                $manquants[] = $libelle;
            }
        }

        return $manquants;
    }

    /** @return array{cle: string, groupe: string, libelle: string, ok: bool, etat: string, a_faire: string} */
    private static function point(string $cle, string $groupe, string $libelle, bool $ok, string $etat, string $aFaire): array
    {
        return ['cle' => $cle, 'groupe' => $groupe, 'libelle' => $libelle, 'ok' => $ok, 'etat' => $etat, 'a_faire' => $aFaire];
    }
}
