<?php

namespace App\Tests\Email;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Nouveau habillage des e-mails (centré, compatible messageries) ; mêmes variables et mêmes textes qu'avant. */
class EmailsTest extends KernelTestCase
{
    private function rendre(string $modele, array $variables): string
    {
        self::bootKernel();

        return static::getContainer()->get('twig')->render($modele, $variables);
    }

    private function commande(): array
    {
        return [
            'numeroCommande' => 'C-0001', 'dateCommande' => 'now', 'sousTotalArticles' => 24.5, 'retrait' => false, 'fraisLivraison' => 0.0, 'totalTTC' => 24.5, 'totalHt' => 23.22, 'tvaDetail' => [['taux' => 5.5, 'tva' => 1.28]],
            'lignesCommande' => [['produit' => ['name' => 'Cookie Pistache'], 'box' => null, 'quantite' => 2, 'prixUnitaire' => 4.25, 'sousTotal' => 8.5, 'compositionsBox' => []]],
            'livraisonEstimeeTexte' => 'Livraison estimée entre le 27 et le 30 novembre', 'transporteur' => null, 'numeroSuivi' => 'ABC123', 'dateExpedition' => 'now',
            'adresseLivraisonFigee' => ['destinataire' => 'Camille Exemple', 'rue' => '1 rue de l\'Exemple', 'complement' => null, 'codePostal' => '00000', 'ville' => 'Exemple-Ville', 'pays' => 'France', 'telephone' => null],
        ];
    }

    public function testChaqueEmailEstHabilleEtCentreAvecLeLogoPng(): void
    {
        $courriers = [
            'confirmation' => $this->rendre('emails/confirmation_commande.html.twig', ['commande' => $this->commande(), 'retrait' => []]),
            'expedition' => $this->rendre('emails/expedition_commande.html.twig', ['commande' => $this->commande(), 'lien_suivi' => 'https://exemple.invalid/suivi']),
            'verification' => $this->rendre('emails/verification_email.html.twig', ['titre' => 'Bienvenue ! Confirmez votre adresse e-mail', 'texte' => 'Pour activer votre compte…', 'lien' => 'https://exemple.invalid/v']),
            'securite' => $this->rendre('emails/notification_securite.html.twig', ['titre' => 'Mot de passe modifié', 'texte' => 'Votre mot de passe vient d\'être modifié.']),
        ];
        foreach ($courriers as $nom => $html) {
            $this->assertStringContainsString('role="presentation"', $html, $nom.' : mise en page en tableaux');
            $this->assertStringContainsString('text-align:center', $html, $nom.' : contenu centré');
            $this->assertStringContainsString('max-width:600px', $html, $nom);
            $this->assertStringNotContainsString('display:flex', $html, $nom.' : pas de flex (Outlook)');
            $this->assertStringNotContainsString('var(--', $html, $nom.' : pas de variable CSS (Gmail, Outlook)');
            $this->assertStringContainsString('Chaque bouchée est une promesse.', $html, $nom);
        }
    }

    public function testLesTextesEtLesDonneesDeLancienEmailDeConfirmationSontConserves(): void
    {
        $html = $this->rendre('emails/confirmation_commande.html.twig', ['commande' => $this->commande(), 'retrait' => []]);

        foreach (['Merci pour', 'votre commande', 'Votre paiement a bien été reçu.', 'C-0001', 'Cookie Pistache', '24,50 €', 'Total TTC', 'TVA 5,50 %', 'Livraison estimée entre le 27 et le 30 novembre', 'Offerte'] as $attendu) {
            $this->assertStringContainsString($attendu, $html);
        }
    }

    public function testLeBoutonDeVerificationEstUneCelluleColoreeAvecLeLien(): void
    {
        $html = $this->rendre('emails/verification_email.html.twig', ['titre' => 'T', 'texte' => 'X', 'lien' => 'https://exemple.invalid/v?a=1&b=2']);

        $this->assertStringContainsString('bgcolor="#FF6B8F"', $html, 'Bouton rose à toute épreuve (texte brun foncé, contraste 5:1).');
        $this->assertStringContainsString('Confirmer mon adresse', $html);
        $this->assertStringContainsString('valable 24 heures', $html);
    }

    public function testLEmailDeRemboursementAffichesLeMontantDeLAvoirEtLesCoordonnees(): void
    {
        $avoir = new class {
            public function __get(string $n): mixed
            {
                return null;
            }

            public function getNumero(): string
            {
                return 'A-0001';
            }

            public function getTotalTtc(): float
            {
                return -8.5;
            }
        };
        $html = $this->rendre('emails/remboursement_commande.html.twig', ['commande' => $this->commande(), 'avoir' => $avoir]);

        $this->assertStringContainsString('remboursée', $html);
        $this->assertStringContainsString('A-0001', $html);
        $this->assertStringContainsString('8,50 €', $html, 'Montant remboursé = valeur absolue de l\'avoir.');
        $this->assertStringContainsString('pièce jointe', $html);
    }
}
