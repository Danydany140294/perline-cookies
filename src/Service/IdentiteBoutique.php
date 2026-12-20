<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;

/** Identité de l'entreprise (config/boutique.yaml) : un seul point d'accès pour le code PHP. */
class IdentiteBoutique
{
    public function __construct(#[Autowire(expression: 'service("parametres_boutique").boutique()')] private array $boutique)
    {
    }

    public function get(string $cle): string
    {
        return (string) ($this->boutique[$cle] ?? '');
    }

    /** Fonction optionnelle activée (config/boutique.yaml, surchargée par l'écran Paramètres) ? */
    public function fonction(string $nom): bool
    {
        return (bool) ($this->boutique['fonctions'][$nom] ?? false);
    }

    /**
     * Nom sous l'icône de l'écran d'accueil (application installée) : le nom de la marque s'il tient (12 caractères
     * au plus, sinon le téléphone le coupe), à défaut son premier mot.
     */
    public function nomCourt(): string
    {
        $nom = trim($this->get('nom_marque'));
        if (mb_strlen($nom) <= 12) {
            return $nom;
        }

        return explode(' ', $nom)[0];
    }

    public function modeDemo(): bool
    {
        return (bool) ($this->boutique['mode_demo'] ?? true);
    }

    public function expediteur(): Address
    {
        return new Address($this->get('email_expediteur'), $this->get('nom_expediteur'));
    }

    /** Adresse des alertes d'administration : mail_alertes, ou l'e-mail de contact par défaut. */
    public function emailAlertes(): string
    {
        return '' !== $this->get('email_alertes') ? $this->get('email_alertes') : $this->emailContact();
    }

    /**
     * Destinataire des messages du formulaire de contact, jamais affiché : « E-mail de réception des messages »,
     * sinon « E-mail des alertes », et seulement en dernier recours l'e-mail de contact (affiché au public).
     */
    public function emailReceptionContact(): string
    {
        return '' !== $this->get('email_reception_contact') ? $this->get('email_reception_contact') : $this->emailAlertes();
    }

    /** Seuil global d'alerte de stock (cookies). */
    public function seuilStockGlobal(): int
    {
        return max(0, (int) ($this->boutique['stock_seuil_global'] ?? 5));
    }

    /** Adresse AFFICHÉE au public uniquement (ne reçoit pas les messages du formulaire). */
    public function emailContact(): string
    {
        return $this->get('email_contact');
    }

    /** « 1 rue de l'Exemple, 00000 Exemple-Ville » */
    public function adresseSiege(): string
    {
        return sprintf('%s, %s %s', $this->get('adresse_rue'), $this->get('adresse_code_postal'), $this->get('adresse_ville'));
    }

    /** @return array<string, mixed> */
    public function toutes(): array
    {
        return $this->boutique;
    }
}
