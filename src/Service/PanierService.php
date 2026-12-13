<?php

namespace App\Service;

use App\Entity\Box;
use App\Entity\CompositionPanierPersonnalisable;
use App\Entity\LignePanier;
use App\Entity\Panier;
use App\Entity\Produit;
use App\Entity\User;
use App\Repository\PanierRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Core\Security;

class PanierService
{
    private const SESSION_KEY = 'panier';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PanierRepository $panierRepository,
        private RequestStack $requestStack,
        private Security $security,
        private StockCookiesService $stockCookies = new StockCookiesService(),
    ) {
    }

    // ======================================================
    // PANIER GLOBAL
    // ======================================================

    public function getPanier(): array
    {
        $user = $this->security->getUser();

        return $user instanceof User
            ? $this->getPanierBDD($user)
            : $this->getPanierSession();
    }

    /** Vrai si le panier courant (compte ou session du visiteur) ne contient aucun article. */
    public function estVide(): bool
    {
        $panier = $this->getPanier();
        foreach (['produits', 'boxes', 'boxes_perso', 'lignes'] as $cle) {
            if (!empty($panier[$cle])) {
                return false;
            }
        }

        return true;
    }

    private function getPanierSession(): array
    {
        $session = $this->requestStack->getSession();

        $panier = $session->get(self::SESSION_KEY, [
            'produits' => [],
            'boxes' => [],
            'boxes_perso' => [],
            'date_expiration' => new \DateTime('+10 minutes'),
        ]);

        if ($panier['date_expiration'] < new \DateTime()) {
            $this->viderPanierSession();

            return [
                'produits' => [],
                'boxes' => [],
                'boxes_perso' => [],
                'date_expiration' => new \DateTime('+10 minutes'),
            ];
        }

        // Les prix des box perso affichées viennent TOUJOURS de l'admin du moment (jamais d'un prix figé en session)
        $panier['boxes_perso'] = $this->actualiserBoxesPerso($panier['boxes_perso'] ?? []);

        return $panier;
    }

    /**
     * Relit en base chaque box perso du panier de session : box fraîche et prix de sa taille (admin).
     * Une box dont le prix n'est plus défini est retirée. Les clés sont conservées (elles servent d'identifiant).
     */
    private function actualiserBoxesPerso(array $boxesPerso): array
    {
        foreach ($boxesPerso as $cle => $item) {
            $box = isset($item['box']) ? $this->entityManager->getRepository(Box::class)->find($item['box']->getId()) : null;
            $prix = $box?->getPrixPourTaille((int) ($item['taille'] ?? 0));

            if (null === $prix) {
                unset($boxesPerso[$cle]);
                continue;
            }

            $boxesPerso[$cle]['box'] = $box;
            $boxesPerso[$cle]['prix'] = $prix;
        }

        return $boxesPerso;
    }

    private function getPanierBDD(User $user): array
    {
        $panier = $this->panierRepository->findByUser($user);

        if (!$panier) {
            $panier = new Panier();
            $panier->setUser($user);
            $this->entityManager->persist($panier);
            $this->entityManager->flush();
        }

        if ($panier->isExpire()) {
            $this->viderPanierBDD($panier);
        } else {
            $panier->rafraichirExpiration();
            $this->entityManager->flush();
        }

        $lignes = [];

        foreach ($panier->getLignesPanier() as $ligne) {
            $data = [
                'id' => $ligne->getId(),
                'quantite' => $ligne->getQuantite(),
                'prix_unitaire' => $ligne->getPrixUnitaire(),
                'sous_total' => $ligne->getSousTotal(),
                'is_box_perso' => $ligne->isBoxPersonnalisable(),
                'taille_box' => $ligne->getTailleBox(),
            ];

            if ($ligne->getProduit()) {
                $data['produit'] = [
                    'id' => $ligne->getProduit()->getId(),
                    'name' => $ligne->getProduit()->getName(),
                    'prix' => $ligne->getProduit()->getPrix(),
                ];
            }

            if ($ligne->getBox()) {
                $data['box'] = [
                    'id' => $ligne->getBox()->getId(),
                    'nom' => $ligne->getBox()->getNom(),
                    'prix' => $ligne->getBox()->getPrix(),
                ];
            }

            if ($ligne->isBoxPersonnalisable()) {
                $compo = [];

                foreach ($ligne->getCompositionsPanier() as $c) {
                    $compo[] = [
                        'produit' => [
                            'id' => $c->getProduit()->getId(),
                            'name' => $c->getProduit()->getName(),
                            'prix' => $c->getProduit()->getPrix(),
                        ],
                        'quantite' => $c->getQuantite(),
                    ];
                }

                $data['compositions'] = $compo;
            }

            $lignes[] = $data;
        }

        return [
            'panier_id' => $panier->getId(),
            'lignes' => $lignes,
            'total' => $panier->getTotal(),
        ];
    }

    // ======================================================
    // PRODUITS
    // ======================================================

    public function ajouterProduit(Produit $produit, int $quantite = 1): void
    {
        if ($quantite <= 0) {
            throw new \Exception('Quantité invalide');
        }

        if (!$produit->isDisponible()) {
            throw new \Exception('Produit indisponible');
        }

        $user = $this->security->getUser();

        // Stock : la quantité demandée CUMULÉE avec ce que le panier contient déjà (cookies seuls, boxes, box perso)
        $this->verifierStockCumule(
            $user instanceof User ? $this->panierRepository->findByUser($user) : null,
            [$produit->getId() => ['produit' => $produit, 'quantite' => $quantite + $this->quantiteProduitEnSession($produit, $user)]]
        );

        $user instanceof User
            ? $this->ajouterProduitBDD($user, $produit, $quantite)
            : $this->ajouterProduitSession($produit, $quantite);
    }

    /** Quantité déjà présente dans le panier de SESSION (invité) pour ce cookie ; 0 pour un client connecté. */
    private function quantiteProduitEnSession(Produit $produit, mixed $user): int
    {
        return $user instanceof User ? 0 : (int) ($this->getPanierSession()['produits'][$produit->getId()]['quantite'] ?? 0);
    }

    private function ajouterProduitSession(Produit $produit, int $quantite): void
    {
        $session = $this->requestStack->getSession();
        $panier = $this->getPanierSession();

        $id = $produit->getId();

        $panier['produits'][$id]['quantite'] =
            ($panier['produits'][$id]['quantite'] ?? 0) + $quantite;

        $panier['produits'][$id]['produit'] = $produit;

        $panier['date_expiration'] = new \DateTime('+10 minutes');

        $session->set(self::SESSION_KEY, $panier);
    }

    private function ajouterProduitBDD(User $user, Produit $produit, int $quantite): void
    {
        $panier = $this->panierRepository->findByUser($user);

        if (!$panier) {
            $panier = new Panier();
            $panier->setUser($user);
            $this->entityManager->persist($panier);
        }

        foreach ($panier->getLignesPanier() as $ligne) {
            if ($ligne->getProduit() && $ligne->getProduit() === $produit) {
                $ligne->setQuantite($ligne->getQuantite() + $quantite);
                $this->entityManager->flush();

                return;
            }
        }

        $ligne = new LignePanier();
        $ligne->setPanier($panier);
        $ligne->setProduit($produit);
        $ligne->setQuantite($quantite);

        $this->entityManager->persist($ligne);
        $this->entityManager->flush();
    }

    public function ajouterBox(Box $box, int $quantite = 1): void
    {
        if ($quantite <= 0) {
            throw new \Exception('Quantité invalide');
        }

        $user = $this->security->getUser();
        $dejaEnSession = $user instanceof User ? 0 : (int) ($this->getPanierSession()['boxes'][$box->getId()]['quantite'] ?? 0);

        // Box inactive ou sans recette : pas vendable. Sinon, ses cookies doivent être en stock (cumulé avec le panier).
        $this->verifierBoxVendable($box);
        $this->verifierStockCumule(
            $user instanceof User ? $this->panierRepository->findByUser($user) : null,
            $this->besoinsDeLaBox($box, $quantite + $dejaEnSession)
        );

        $user instanceof User
            ? $this->ajouterBoxBDD($user, $box, $quantite)
            : $this->ajouterBoxSession($box, $quantite);
    }

    private function ajouterBoxSession(Box $box, int $quantite): void
    {
        $session = $this->requestStack->getSession();
        $panier = $this->getPanierSession();

        $id = $box->getId();

        $panier['boxes'][$id]['quantite'] =
            ($panier['boxes'][$id]['quantite'] ?? 0) + $quantite;

        $panier['boxes'][$id]['box'] = $box;
        $panier['date_expiration'] = new \DateTime('+10 minutes');

        $session->set(self::SESSION_KEY, $panier);
    }

    private function ajouterBoxBDD(User $user, Box $box, int $quantite): void
    {
        $panier = $this->panierRepository->findByUser($user);

        if (!$panier) {
            $panier = new Panier();
            $panier->setUser($user);
            $this->entityManager->persist($panier);
        }

        foreach ($panier->getLignesPanier() as $ligne) {
            if ($ligne->getBox() && $ligne->getBox() === $box && !$ligne->isBoxPersonnalisable()) {
                $ligne->setQuantite($ligne->getQuantite() + $quantite);
                $this->entityManager->flush();

                return;
            }
        }

        $ligne = new LignePanier();
        $ligne->setPanier($panier);
        $ligne->setBox($box);
        $ligne->setQuantite($quantite);

        $this->entityManager->persist($ligne);
        $this->entityManager->flush();
    }
    // ======================================================
    // BOX PERSONNALISÉE
    // ======================================================

    public function ajouterBoxPersonnalisable(
        Box $box,
        array $cookies,
        int $taille,
    ): void {
        if (!in_array($taille, Box::TAILLES_PERSO, true)) {
            throw new \Exception('Taille invalide');
        }

        $this->verifierBoxVendable($box);

        // Prix : uniquement celui de l'admin pour cette taille (aucun prix de repli)
        $prix = $box->getPrixPourTaille($taille);
        if (null === $prix) {
            throw new \Exception(sprintf('La box de %d cookies n\'est pas disponible pour le moment.', $taille));
        }

        $user = $this->security->getUser();

        // Le navigateur ne décide de rien : on valide la composition reçue (quantités, cookies, stock)
        $cookies = $this->validerCompositionBoxPerso(
            $cookies,
            $taille,
            $user instanceof User ? $this->panierRepository->findByUser($user) : null
        );

        $user instanceof User
            ? $this->ajouterBoxPersoBDD($user, $box, $cookies, $taille)
            : $this->ajouterBoxPersoSession($box, $cookies, $taille, $prix);
    }

    /** @throws \Exception si la box est désactivée ou n'a pas de recette (box classique) */
    private function verifierBoxVendable(Box $box): void
    {
        if (!$box->isActive()) {
            throw new \Exception('Cette box n\'est plus disponible.');
        }

        if (!$box->estPersonnalisable() && $box->getCompositions()->isEmpty()) {
            throw new \Exception('Cette box n\'est pas disponible pour le moment.');
        }
    }

    /**
     * Cookies nécessaires pour N exemplaires d'une box classique (recette actuelle).
     *
     * @return array<int, array{produit: Produit, quantite: int}>
     */
    private function besoinsDeLaBox(Box $box, int $quantite): array
    {
        $besoins = [];
        foreach ($box->getCompositions() as $composition) {
            $produit = $composition->getProduit();
            if (null !== $produit) {
                $besoins[$produit->getId()] = ['produit' => $produit, 'quantite' => $quantite * $composition->getQuantite()];
            }
        }

        return $besoins;
    }

    /**
     * Valide une composition de box personnalisable et la renvoie « nettoyée » (id du cookie => quantité > 0).
     * Règles : quantités entières et positives (les 0 sont ignorés), cookies existants et disponibles,
     * somme égale à la taille, stock suffisant (cumulé avec le reste du panier du client).
     *
     * @return array<int, int>
     *
     * @throws \Exception avec un message affichable au client
     */
    private function validerCompositionBoxPerso(array $cookies, int $taille, ?Panier $panier): array
    {
        $composition = [];

        foreach ($cookies as $id => $quantite) {
            if (!is_int($id) || !is_int($quantite) || $quantite < 0) {
                throw new \Exception(sprintf('Composition invalide : la quantité du cookie n°%s doit être un entier positif.', (string) $id));
            }
            if ($quantite > 0) {
                $composition[$id] = $quantite;
            }
        }

        if (array_sum($composition) !== $taille) {
            throw new \Exception("La box doit contenir {$taille} cookies");
        }

        $repo = $this->entityManager->getRepository(Produit::class);
        $besoins = [];
        foreach ($composition as $id => $quantite) {
            $produit = $repo->find($id);
            if (!$produit) {
                throw new \Exception(sprintf('Cookie introuvable (n°%d) : votre composition n\'est plus valable.', $id));
            }
            $besoins[$id] = ['produit' => $produit, 'quantite' => $quantite];
        }

        $this->verifierStockCumule($panier, $besoins);

        return $composition;
    }

    /**
     * Vérifie que ce qui s'ajoute au panier, CUMULÉ avec ce qu'il contient déjà (cookies seuls, boxes,
     * box perso), ne dépasse pas le stock des cookies concernés. Seuls les cookies de l'ajout sont signalés.
     *
     * @param array<int, array{produit: Produit, quantite: int}> $nouveauxBesoins
     *
     * @throws \Exception
     */
    private function verifierStockCumule(?Panier $panier, array $nouveauxBesoins): void
    {
        $cumul = null !== $panier ? $this->stockCookies->besoinsDepuisPanier($panier->getLignesPanier()) : [];

        foreach ($nouveauxBesoins as $cle => $besoin) {
            $cumul[$cle] ??= ['produit' => $besoin['produit'], 'quantite' => 0];
            $cumul[$cle]['quantite'] += $besoin['quantite'];
        }

        $messages = $this->stockCookies->verifier(array_intersect_key($cumul, $nouveauxBesoins));
        if ([] !== $messages) {
            throw new \Exception($messages[0]);
        }
    }

    private function ajouterBoxPersoSession(Box $box, array $cookies, int $taille, float $prix): void
    {
        $session = $this->requestStack->getSession();
        $panier = $this->getPanierSession();

        $panier['boxes_perso'][] = [
            'box' => $box,
            'cookies' => $cookies,
            'taille' => $taille,
            'prix' => $prix,
        ];

        $panier['date_expiration'] = new \DateTime('+10 minutes');

        $session->set(self::SESSION_KEY, $panier);
    }

    private function ajouterBoxPersoBDD(User $user, Box $box, array $cookies, int $taille): void
    {
        $panier = $this->panierRepository->findByUser($user);

        if (!$panier) {
            $panier = new Panier();
            $panier->setUser($user);
            $this->entityManager->persist($panier);
        }

        $ligne = new LignePanier();
        $ligne->setPanier($panier);
        $ligne->setBox($box);
        $ligne->setQuantite(1);
        $ligne->setTailleBox($taille);

        foreach ($cookies as $id => $qte) {
            $produit = $this->entityManager->getRepository(Produit::class)->find($id);

            if (!$produit) {
                continue;
            }

            $compo = new CompositionPanierPersonnalisable();
            $compo->setLignePanier($ligne);
            $compo->setProduit($produit);
            $compo->setQuantite($qte);

            $ligne->addCompositionPanier($compo);
            $this->entityManager->persist($compo);
        }

        $this->entityManager->persist($ligne);
        $this->entityManager->flush();
    }

    // ======================================================
    // MODIFICATION DE QUANTITÉ (boutons « + » et « − »)
    // ======================================================

    private const VARIATION_MAX = 99;

    /**
     * Modifie la quantité d'une ligne du panier d'un client connecté. Le navigateur ne décide ni du
     * plafond ni du signe : une hausse est refusée si le stock des cookies concernés (cumulé avec tout le
     * panier) ne suffit pas, ou si la box a été désactivée.
     *
     * @return int nouvelle quantité (0 = ligne supprimée)
     *
     * @throws \InvalidArgumentException variation invalide
     * @throws \OutOfBoundsException     panier ou ligne introuvable
     * @throws \Exception                stock insuffisant ou box indisponible (message affichable)
     */
    public function modifierQuantiteLigne(User $user, int $ligneId, int $variation): int
    {
        $this->verifierVariation($variation);

        $panier = $this->panierRepository->findByUser($user);
        if (!$panier) {
            throw new \OutOfBoundsException('Panier introuvable');
        }

        foreach ($panier->getLignesPanier() as $ligne) {
            if ($ligne->getId() !== $ligneId) {
                continue;
            }

            $nouvelle = (int) $ligne->getQuantite() + $variation;

            if ($nouvelle <= 0) {
                $panier->removeLignePanier($ligne);
                $this->entityManager->remove($ligne);
                $this->entityManager->flush();

                return 0;
            }

            if ($variation > 0) {
                $this->verifierHausseDeLigne($panier, $ligne, $nouvelle);
            }

            $ligne->setQuantite($nouvelle);
            $this->entityManager->flush();

            return $nouvelle;
        }

        throw new \OutOfBoundsException('Article introuvable');
    }

    /**
     * Même contrôle pour le panier de SESSION d'un invité ($type : « Cookie » ou « Box… »).
     *
     * @return int nouvelle quantité (0 = ligne supprimée)
     */
    public function modifierQuantiteSession(int $id, string $type, int $variation): int
    {
        $this->verifierVariation($variation);

        $session = $this->requestStack->getSession();
        $panier = $this->getPanierSession();

        $cle = 'Cookie' === $type ? 'produits' : (str_starts_with($type, 'Box') ? 'boxes' : null);
        $objet = 'produits' === $cle ? 'produit' : 'box';

        foreach (null !== $cle ? ($panier[$cle] ?? []) : [] as $ligneCle => $item) {
            if ($item[$objet]->getId() !== $id) {
                continue;
            }

            $nouvelle = (int) $item['quantite'] + $variation;

            if ($nouvelle <= 0) {
                unset($panier[$cle][$ligneCle]);
            } else {
                if ($variation > 0) {
                    // Entités relues en base : celles de la session peuvent être périmées
                    if ('produits' === $cle) {
                        $produit = $this->entityManager->getRepository(Produit::class)->find($id);
                        $besoins = $produit ? [$id => ['produit' => $produit, 'quantite' => $nouvelle]] : [];
                    } else {
                        $box = $this->entityManager->getRepository(Box::class)->find($id);
                        if (!$box) {
                            throw new \OutOfBoundsException('Article introuvable');
                        }
                        $this->verifierBoxVendable($box);
                        $besoins = $this->besoinsDeLaBox($box, $nouvelle);
                    }
                    $messages = $this->stockCookies->verifier($besoins);
                    if ([] !== $messages) {
                        throw new \Exception($messages[0]);
                    }
                }
                $panier[$cle][$ligneCle]['quantite'] = $nouvelle;
            }

            $session->set(self::SESSION_KEY, $panier);

            return max(0, $nouvelle);
        }

        throw new \OutOfBoundsException('Article introuvable');
    }

    private function verifierVariation(int $variation): void
    {
        if (0 === $variation || abs($variation) > self::VARIATION_MAX) {
            throw new \InvalidArgumentException('Variation de quantité invalide.');
        }
    }

    /**
     * Teste la nouvelle quantité d'UNE ligne avec le reste du panier (sans la garder si le stock manque).
     *
     * @throws \Exception
     */
    private function verifierHausseDeLigne(Panier $panier, LignePanier $ligne, int $nouvelle): void
    {
        if (null !== $ligne->getBox() && !$ligne->getBox()->isActive()) {
            throw new \Exception('Cette box n\'est plus disponible.');
        }

        $ancienne = $ligne->getQuantite();
        $ligne->setQuantite($nouvelle);

        try {
            $cumul = $this->stockCookies->besoinsDepuisPanier($panier->getLignesPanier());
            $concernes = $this->stockCookies->besoinsDepuisPanier([$ligne]);
            $messages = $this->stockCookies->verifier(array_intersect_key($cumul, $concernes));
        } finally {
            $ligne->setQuantite($ancienne);
        }

        if ([] !== $messages) {
            throw new \Exception($messages[0]);
        }
    }

    /**
     * Fusionne le panier de session (invité) dans le panier en base du client qui vient de se connecter.
     * - panier existant : les articles s'y ajoutent (quantités additionnées pour un même produit / une même box) ;
     * - sinon : le panier est créé ;
     * - produits : jamais au-delà du stock disponible ;
     * - le panier de session est vidé à la fin.
     */
    /**
     * Commande sans compte : lignes du panier de SESSION, reconstituées en objets LignePanier NON enregistrés
     * (les mêmes que ceux d'un panier en base), pour passer par exactement les mêmes contrôles (prix, box, stock)
     * et le même calcul de montant que le client connecté. Produits et box sont RELUS en base : un objet resté
     * en session ne décide jamais d'un prix. Le délai d'expiration du panier est prolongé (le client est en train de payer).
     *
     * @return list<LignePanier>
     */
    public function lignesSession(): array
    {
        $panier = $this->getPanierSession();
        $depot = $this->entityManager;
        $lignes = [];

        foreach ($panier['produits'] ?? [] as $id => $item) {
            $produit = $depot->getRepository(Produit::class)->find($id);
            if (null !== $produit && (int) ($item['quantite'] ?? 0) > 0) {
                $lignes[] = (new LignePanier())->setProduit($produit)->setQuantite((int) $item['quantite']);
            }
        }
        foreach ($panier['boxes'] ?? [] as $id => $item) {
            $box = $depot->getRepository(Box::class)->find($id);
            if (null !== $box && (int) ($item['quantite'] ?? 0) > 0) {
                $lignes[] = (new LignePanier())->setBox($box)->setQuantite((int) $item['quantite']);
            }
        }
        foreach ($panier['boxes_perso'] ?? [] as $item) {
            $ligne = (new LignePanier())->setBox($item['box'])->setQuantite(1)->setTailleBox((int) $item['taille']);
            foreach ($item['cookies'] ?? [] as $id => $quantite) {
                $produit = $depot->getRepository(Produit::class)->find($id);
                if (null !== $produit && (int) $quantite > 0) {
                    $ligne->addCompositionPanier((new CompositionPanierPersonnalisable())->setProduit($produit)->setQuantite((int) $quantite));
                }
            }
            $lignes[] = $ligne;
        }

        if ([] !== $lignes) {
            $panier['date_expiration'] = new \DateTime('+30 minutes');
            $this->requestStack->getSession()->set(self::SESSION_KEY, $panier);
        }

        return $lignes;
    }

    public function migrerSessionVersBDD(User $user): void
    {
        $session = $this->requestStack->getSession();
        $panierSession = $session->get(self::SESSION_KEY);

        if (!$panierSession) {
            return;
        }

        $panier = $this->panierRepository->findByUser($user);

        if (!$panier) {
            $panier = new Panier();
            $panier->setUser($user);
            $this->entityManager->persist($panier);
            // Indispensable : sans flush, les ajouter*BDD() ci-dessous ne retrouveraient pas ce
            // panier (Doctrine n'enregistre pas tout seul avant une requête) et en créeraient un
            // second pour le même client -> erreur 1062 (un seul panier par utilisateur).
            $this->entityManager->flush();
        }

        // Produits simples : on respecte le stock en tenant compte de ce que le client a déjà en panier
        foreach ($panierSession['produits'] ?? [] as $id => $item) {
            $produit = $this->entityManager->getRepository(Produit::class)->find($id);
            if (!$produit || !$produit->isDisponible()) {
                continue;
            }

            $dejaEnPanier = 0;
            foreach ($panier->getLignesPanier() as $ligne) {
                if ($ligne->getProduit() === $produit) {
                    $dejaEnPanier += $ligne->getQuantite();
                }
            }

            $demandee = (int) $item['quantite'];
            $quantite = min($demandee, (int) $produit->getStock() - $dejaEnPanier);

            if ($quantite > 0) {
                $this->ajouterProduitBDD($user, $produit, $quantite);
            }

            if ($quantite < $demandee && $session instanceof FlashBagAwareSessionInterface) {
                $session->getFlashBag()->add('warning', $quantite > 0
                    ? sprintf('Stock limité : %s ramené à %d.', $produit->getName(), $dejaEnPanier + $quantite)
                    : sprintf('Stock limité : %s n\'a pas pu être ajouté à votre panier.', $produit->getName())
                );
            }
        }

        // Boxes simples (leur stock = celui de leurs cookies : contrôlé au paiement, point D)
        foreach ($panierSession['boxes'] ?? [] as $id => $item) {
            $box = $this->entityManager->getRepository(Box::class)->find($id);
            if ($box) {
                $this->ajouterBoxBDD($user, $box, $item['quantite']);
            }
        }

        // Boxes personnalisées : chaque composition est une ligne à part, on les ajoute telles quelles
        foreach ($panierSession['boxes_perso'] ?? [] as $item) {
            $box = $this->entityManager->getRepository(Box::class)->find($item['box']->getId());
            // Box dont le prix de cette taille n'est plus défini : on ne la reprend pas
            if (!$box || null === $box->getPrixPourTaille((int) $item['taille'])) {
                continue;
            }
            $this->ajouterBoxPersoBDD($user, $box, $item['cookies'], $item['taille']);
        }

        // Vider la session après migration
        $this->viderPanierSession();
    }

    /**
     * Supprime les paniers (en base) dont la date d'expiration est dépassée.
     * Passe par l'ORM (et non un DELETE direct) pour que les lignes et compositions partent avec.
     *
     * @return int nombre de paniers supprimés (ou, en simulation, qui le seraient)
     */
    public function nettoyerPaniersExpires(bool $simulation = false): int
    {
        $paniers = $this->panierRepository->findExpired();

        if (!$simulation) {
            foreach ($paniers as $panier) {
                $this->entityManager->remove($panier);
            }
            $this->entityManager->flush();
        }

        return count($paniers);
    }

    // ======================================================
    // UTILITAIRES
    // ======================================================

    private function viderPanierSession(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    private function viderPanierBDD(Panier $panier): void
    {
        foreach ($panier->getLignesPanier() as $ligne) {
            $this->entityManager->remove($ligne);
        }

        $this->entityManager->flush();
    }
}
