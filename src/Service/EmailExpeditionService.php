<?php

namespace App\Service;

use App\Entity\Commande;
use App\Enum\CommandeStatut;
use App\Enum\ModeLivraison;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;

/**
 * E-mail qui prévient le client que sa commande est en route ou l'attend, une seule fois par commande :
 * - livraison à domicile, statut « Expédiée » : « Votre commande est expédiée » ;
 * - retrait sur place, statut « Prête à retirer » : « Votre commande est prête à retirer » (adresse et horaires des Paramètres).
 * La date d'envoi est gardée dans la même colonne (email_expedition_envoye_le) : une commande n'a qu'un des deux modes.
 */
class EmailExpeditionService
{
    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private EntityManagerInterface $em,
        private SuiviColis $suivi,
        private LoggerInterface $logger,
        private IdentiteBoutique $boutique,
        private ParametresBoutique $parametres,
    ) {
    }

    /** @return bool true si un e-mail a été envoyé */
    public function envoyer(Commande $commande): bool
    {
        $retrait = match (true) {
            CommandeStatut::EXPEDIEE === $commande->getStatut() && ModeLivraison::LIVRAISON === $commande->getModeLivraison() => false,
            CommandeStatut::PRETE_A_RETIRER === $commande->getStatut() && ModeLivraison::RETRAIT === $commande->getModeLivraison() => true,
            default => null,
        };
        if (null === $retrait || $commande->getEmailExpeditionEnvoyeLe() !== null || !$commande->getUser()?->getEmail()) {
            return false;
        }

        try {
            $html = $retrait
                ? $this->twig->render('emails/commande_prete.html.twig', ['commande' => $commande, 'retrait' => $this->parametres->retrait()])
                : $this->twig->render('emails/expedition_commande.html.twig', ['commande' => $commande, 'lien_suivi' => $this->suivi->lien($commande)]);
            $this->mailer->send(
                (new Email())
                    ->from($this->boutique->expediteur())
                    ->to($commande->getUser()->getEmail())
                    ->subject('Votre commande ' . $commande->getNumeroCommande() . ($retrait ? ' est prête à retirer' : ' est expédiée'))
                    ->html($html)
            );
        } catch (\Throwable $e) {
            $this->logger->error('Échec de l\'envoi de l\'e-mail d\'expédition ou de retrait.', ['numero' => $commande->getNumeroCommande(), 'erreur' => $e->getMessage()]);

            return false; // pas de date : un nouvel essai reste possible
        }

        $commande->setEmailExpeditionEnvoyeLe(new \DateTimeImmutable());
        $this->em->flush();

        return true;
    }
}
