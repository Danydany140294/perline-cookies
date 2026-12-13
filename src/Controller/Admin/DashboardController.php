<?php

namespace App\Controller\Admin;

use App\Entity\Box;
use App\Entity\Commande;
use App\Entity\FaqEntree;
use App\Entity\JournalAdmin;
use App\Entity\LigneCommande;
use App\Entity\LignePanier;
use App\Entity\Panier;
use App\Entity\Produit;
use App\Entity\ProduitImage;
use App\Entity\TuileAccueil;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Form\ParametresBoutiqueType;
use App\Service\IdentiteBoutique;
use App\Service\JournalAdminService;
use App\Service\ParametresBoutique;
use App\Service\StatistiquesAdmin;
use App\Service\StatistiquesPeriode;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GESTIONNAIRE')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private UserRepository $userRepository,
        private StatistiquesAdmin $statistiques,
        private StatistiquesPeriode $statistiquesPeriode,
        private IdentiteBoutique $boutique,
    ) {
    }

    #[Route('/admin', name: 'admin_dashboard')]
    public function index(?Request $request = null): Response
    {
        $contexte = ['stats' => $this->statistiques->calculer(), 'seuil_global' => $this->boutique->seuilStockGlobal()];

        // Statistiques sur une période (formulaire du tableau de bord ; par défaut les 30 derniers jours)
        $aujourdhui = new \DateTimeImmutable('today');
        $contexte['periode'] = $this->statistiquesPeriode->calculer(
            self::date($request?->query->get('du'), $aujourdhui->modify('-29 days')),
            self::date($request?->query->get('au'), $aujourdhui)
        );

        // Statistiques d'utilisateurs : secondaires, réservées à l'administrateur
        if ($this->isGranted('ROLE_ADMIN')) {
            $total = $this->userRepository->count([]);
            $admins = count($this->userRepository->findByRole('ROLE_ADMIN'));
            $contexte += [
                'userCount' => $total,
                'adminsCount' => $admins,
                'usersCount' => $total - $admins,
                'derniersUtilisateurs' => $this->userRepository->findBy([], ['id' => 'DESC'], 5),
            ];
        }

        return $this->render('admin/dashboard.html.twig', $contexte);
    }

    /** Date saisie (AAAA-MM-JJ) ; valeur par défaut si absente ou invalide. */
    private static function date(mixed $saisie, \DateTimeImmutable $defaut): \DateTimeImmutable
    {
        $date = is_string($saisie) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie) : false;

        return $date !== false && $date->format('Y-m-d') === $saisie ? $date : $defaut;
    }

    /** Page des exports CSV (dans le contrôleur du tableau de bord : le gabarit EasyAdmin a besoin de son contexte). Administrateur seulement. */
    #[Route('/admin/export', name: 'admin_export', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function export(): Response
    {
        return $this->render('admin/export.html.twig');
    }

    /**
     * « Paramètres de la boutique » : identité, contact, retrait, livraison, stock, fonctions optionnelles, mode démo. Administrateur
     * seulement. Les valeurs de config/boutique.yaml sont les valeurs par défaut ; aucun secret ici ; chaque modification est journalisée.
     */
    #[Route('/admin/parametres', name: 'admin_parametres', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function parametres(Request $requete, ParametresBoutique $parametres, JournalAdminService $journal): Response
    {
        $donnees = [];
        foreach ($parametres->valeursEffectives() as $cle => $valeur) {
            $donnees[ParametresBoutiqueType::nomChamp($cle)] = $valeur;
        }
        $formulaire = $this->createForm(ParametresBoutiqueType::class, $donnees);
        $formulaire->handleRequest($requete);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $saisie = [];
            foreach ((array) $formulaire->getData() as $nom => $valeur) {
                $saisie[str_replace('__', '.', (string) $nom)] = $valeur;
            }
            if (empty($saisie['livraison.modes.livraison']) && empty($saisie['livraison.modes.retrait'])) {
                $formulaire->addError(new FormError('Au moins un mode de réception doit rester actif (livraison à domicile ou retrait sur place).'));
            } else {
                $changements = $parametres->enregistrer($saisie, (string) $this->getUser()?->getUserIdentifier(), $journal);
                $this->addFlash('success', $changements === [] ? 'Aucun changement.' : sprintf('Paramètres enregistrés (%d modification(s), tracées dans le journal).', count($changements)));

                return $this->redirectToRoute('admin_parametres');
            }
        }

        $groupes = [];
        foreach (ParametresBoutique::CHAMPS as $cle => $champ) {
            $groupes[$champ['groupe']][] = ParametresBoutiqueType::nomChamp($cle);
        }

        return $this->render('admin/parametres.html.twig', ['formulaire' => $formulaire, 'groupes' => $groupes]);
    }

    public function configureDashboard(): Dashboard
    {
        // Clair / sombre : sélecteur d'EasyAdmin (menu de l'utilisateur), choix mémorisé ; par défaut celui du système
        return Dashboard::new()->setTitle('Administration · ' . $this->boutique->get('nom_marque'))
            ->setDefaultColorScheme(\EasyCorp\Bundle\EasyAdminBundle\Config\Option\ColorScheme::AUTO);
    }

    /** Thème « sauge sur ardoise » : variables d'EasyAdmin remplacées, sur toutes les pages de l'administration. */
    public function configureAssets(): \EasyCorp\Bundle\EasyAdminBundle\Config\Assets
    {
        return \EasyCorp\Bundle\EasyAdminBundle\Config\Assets::new()->addCssFile('css/admin/perline-admin.css');
    }

    public function configureMenuItems(): iterable
    {
        // Chaque rubrique a sa couleur (titre et icônes) : classes « menu-g-… » mises en forme par css/admin/perline-admin.css
        yield MenuItem::linktoDashboard('Tableau de bord', 'fa fa-home')->setCssClass('menu-g-pilotage');
        yield MenuItem::linkToRoute('Administration mobile', 'fa fa-mobile-screen', 'admin_mobile')->setCssClass('menu-g-pilotage');

        yield MenuItem::section('Ventes & Commandes')->setCssClass('menu-g-ventes');
        yield MenuItem::linkToCrud('Commandes', 'fa fa-shopping-cart', Commande::class)
            ->setController(CommandeCrudController::class)->setCssClass('menu-g-ventes');
        yield MenuItem::linkToCrud('Lignes de Commande', 'fa fa-list', LigneCommande::class)->setCssClass('menu-g-ventes');

        yield MenuItem::section('Catalogue')->setCssClass('menu-g-catalogue');
        yield MenuItem::linkToCrud('Cookies', 'fa fa-cookie', Produit::class)
            ->setController(ProduitCrudController::class)->setCssClass('menu-g-catalogue');
        yield MenuItem::linkToCrud('Boxes', 'fa fa-box', Box::class)
            ->setController(BoxCrudController::class)->setCssClass('menu-g-catalogue');
        yield MenuItem::linkToCrud('Photos des cookies', 'fa fa-images', ProduitImage::class)->setCssClass('menu-g-catalogue');
        yield MenuItem::linkToCrud('Accueil : tuiles', 'fa fa-table-cells-large', TuileAccueil::class)->setCssClass('menu-g-catalogue');
        yield MenuItem::linkToCrud('FAQ', 'fa fa-circle-question', FaqEntree::class)->setCssClass('menu-g-catalogue');

        yield MenuItem::section('Paniers')->setPermission('ROLE_ADMIN')->setCssClass('menu-g-paniers');
        yield MenuItem::linkToCrud('Paniers Actifs', 'fa fa-shopping-basket', Panier::class)->setPermission('ROLE_ADMIN')->setCssClass('menu-g-paniers');
        yield MenuItem::linkToCrud('Lignes de Panier', 'fa fa-align-justify', LignePanier::class)->setPermission('ROLE_ADMIN')->setCssClass('menu-g-paniers');

        yield MenuItem::section('Boutique et clients')->setPermission('ROLE_ADMIN')->setCssClass('menu-g-clients');
        yield MenuItem::linkToRoute('Paramètres de la boutique', 'fa fa-gear', 'admin_parametres')->setPermission('ROLE_ADMIN')->setCssClass('menu-g-clients');
        yield MenuItem::linkToRoute('Exports CSV', 'fa fa-file-csv', 'admin_export')->setPermission('ROLE_ADMIN')->setCssClass('menu-g-clients');
        yield MenuItem::linkToCrud('Utilisateurs', 'fa fa-users', User::class)
            ->setController(UserCrudController::class)->setPermission('ROLE_ADMIN')->setCssClass('menu-g-clients');
        yield MenuItem::linkToCrud('Journal des actions', 'fa fa-clipboard-list', JournalAdmin::class)
            ->setController(JournalAdminCrudController::class)->setPermission('ROLE_ADMIN')->setCssClass('menu-g-clients');

        yield MenuItem::section('Navigation')->setCssClass('menu-g-nav');
        yield MenuItem::linkToRoute('Retour au site', 'fa fa-arrow-left', 'app_home')->setCssClass('menu-g-nav');
    }
}
