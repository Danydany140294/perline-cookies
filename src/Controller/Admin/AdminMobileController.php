<?php

namespace App\Controller\Admin;

use App\Entity\Commande;
use App\Entity\CommandeHistorique;
use App\Entity\Produit;
use App\Enum\CommandeStatut;
use App\Service\ChangementStatutCommande;
use App\Service\EmailExpeditionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Administration sur mobile (lot 12), fonctions SANS RISQUE seulement : consultation, recherche d'une commande, changement de statut
 * autorisé par le workflow (étapes courantes), ajustement du stock avec journalisation. Rien ne se supprime ici ; les statuts « à risque »
 * (annulée, remboursée, retournée, à vérifier) restent réservés à l'écran complet, avec leurs notes et leurs avertissements.
 * Accessible comme le reste de /admin (gestionnaire et administrateur).
 */
class AdminMobileController extends AbstractController
{
    public const ID_JETON = 'admin_mobile';

    /** Étapes courantes proposées d'un geste. Le workflow reste le seul juge : une étape non autorisée est refusée. */
    public const ETAPES_RAPIDES = [CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION, CommandeStatut::EXPEDIEE, CommandeStatut::LIVREE, CommandeStatut::PRETE_A_RETIRER, CommandeStatut::RETIREE];
    public const PAS_STOCK = [-5, -1, 1, 5];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ChangementStatutCommande $statuts,
        private readonly EmailExpeditionService $emailExpedition,
    ) {
    }

    #[Route('/admin/mobile', name: 'admin_mobile', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $q = trim((string) $request->query->get('q', ''));
        $statut = CommandeStatut::tryFrom((string) $request->query->get('statut', ''));

        $qb = $this->em->getRepository(Commande::class)->createQueryBuilder('c')
            ->leftJoin('c.user', 'u')->addSelect('u')
            ->orderBy('c.dateCommande', 'DESC')->setMaxResults(30);
        if ('' !== $q) {
            $qb->andWhere('c.numeroCommande LIKE :q OR u.email LIKE :q OR u.nom LIKE :q OR u.prenom LIKE :q')
                ->setParameter('q', '%' . addcslashes($q, '%_\\') . '%');
        }
        if (null !== $statut) {
            $qb->andWhere('c.statut = :s')->setParameter('s', $statut);
        }
        /** @var list<Commande> $commandes */
        $commandes = $qb->getQuery()->getResult();

        $suivantes = [];
        foreach ($commandes as $commande) {
            $suivantes[(int) $commande->getId()] = $this->etapesPossibles($commande);
        }

        return $this->render('admin/mobile.html.twig', [
            'commandes' => $commandes,
            'suivantes' => $suivantes,
            'produits' => $this->em->getRepository(Produit::class)->findBy([], ['stock' => 'ASC', 'name' => 'ASC']),
            'q' => $q,
            'statut_filtre' => $statut?->value,
            'statuts' => CommandeStatut::cases(),
            'jeton' => $this->container->get('security.csrf.token_manager')->getToken(self::ID_JETON)->getValue(),
            'pas_stock' => self::PAS_STOCK,
        ]);
    }

    #[Route('/admin/mobile/commande/{id}/statut', name: 'admin_mobile_statut', methods: ['POST'])]
    public function statut(Commande $commande, Request $request): RedirectResponse
    {
        $retour = $this->retour($request);
        if (!$this->isCsrfTokenValid(self::ID_JETON, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Session expirée : rechargez la page.');

            return $retour;
        }
        $vers = CommandeStatut::tryFrom((string) $request->request->get('statut'));
        if (null === $vers || !\in_array($vers, $this->etapesPossibles($commande), true)) {
            $this->addFlash('danger', 'Ce changement de statut n\'est pas autorisé depuis cet écran.');

            return $retour;
        }

        try {
            $this->statuts->appliquer($commande, $vers, CommandeHistorique::SOURCE_ADMIN, $this->getUser()?->getUserIdentifier(), 'Depuis l\'administration mobile');
            $this->em->flush();
        } catch (\LogicException $e) {
            $this->addFlash('danger', $e->getMessage());

            return $retour;
        }
        $this->addFlash('success', sprintf('Commande %s : %s.', $commande->getNumeroCommande(), $vers->getLibelle()));
        if ($this->emailExpedition->envoyer($commande)) {
            $this->addFlash('success', $commande->isRetrait() ? 'E-mail « commande prête à retirer » envoyé au client.' : 'E-mail d\'expédition envoyé au client.');
        }

        return $retour;
    }

    #[Route('/admin/mobile/produit/{id}/stock', name: 'admin_mobile_stock', methods: ['POST'])]
    public function stock(Produit $produit, Request $request): RedirectResponse
    {
        $retour = $this->retour($request);
        if (!$this->isCsrfTokenValid(self::ID_JETON, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Session expirée : rechargez la page.');

            return $retour;
        }
        $pas = (int) $request->request->get('pas');
        if (!\in_array($pas, self::PAS_STOCK, true)) {
            $this->addFlash('danger', 'Ajustement de stock non autorisé.');

            return $retour;
        }
        $avant = (int) $produit->getStock();
        $produit->setStock(max(0, $avant + $pas)); // jamais négatif ; le journal des actions (/admin) enregistre avant → après et l'auteur
        $this->em->flush();
        $this->addFlash('success', sprintf('%s : stock %d → %d.', $produit->getName(), $avant, (int) $produit->getStock()));

        return $retour;
    }

    /** @return list<CommandeStatut> étapes rapides permises par le workflow ET choisissables par un administrateur depuis le statut actuel */
    public function etapesPossibles(Commande $commande): array
    {
        $permises = $this->statuts->statutsChoisissablesParAdmin($commande);

        return array_values(array_filter(self::ETAPES_RAPIDES, static fn (CommandeStatut $e): bool => \in_array($e, $permises, true) && $e !== $commande->getStatut()));
    }

    private function retour(Request $request): RedirectResponse
    {
        return $this->redirectToRoute('admin_mobile', array_filter(['q' => $request->request->get('q'), 'statut' => $request->request->get('filtre')], static fn ($v): bool => null !== $v && '' !== $v));
    }
}
