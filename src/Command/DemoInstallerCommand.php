<?php

namespace App\Command;

use App\Demo\BloqueurEmailsDemo;
use App\Demo\DonneesDemo;
use App\Entity\Adresse;
use App\Entity\Box;
use App\Entity\Commande;
use App\Entity\CommandeHistorique;
use App\Entity\CompositionBoxPersonnalisable;
use App\Entity\LigneCommande;
use App\Entity\Produit;
use App\Entity\User;
use App\Enum\CommandeStatut;
use App\Enum\ModeLivraison;
use App\Service\CalculTva;
use App\Service\ChangementStatutCommande;
use App\Service\CommandeService;
use App\Service\DelaisLivraison;
use App\Service\Facturation;
use App\Service\FraisLivraisonService;
use App\Service\IdentiteBoutique;
use App\Service\ImagesResponsives;
use App\Service\PaiementCommandeService;
use App\Service\RemboursementCommandeService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Recrée un site de démonstration complet sur une base VIDE (après les migrations) : 15 cookies avec leurs photos,
 * 6 boxes, 8 clients fictifs (@exemple.fr), 13 commandes à toutes les étapes, avec leurs factures (et un avoir).
 *
 * Les commandes passent par les MÊMES services que les vraies (paiement, stock, TVA, factures, historique) : seul
 * Stripe est simulé. Garde-fous : refus si la base contient déjà des données ou si le mode démonstration est coupé ;
 * aucun e-mail ne part ; aucun compte administrateur n'est créé (php bin/console app:promote-admin <e-mail>).
 */
#[AsCommand(name: 'app:demo:installer', description: 'Installe un site de démonstration complet, aux données clairement fictives, sur une base vide')]
class DemoInstallerCommand extends Command
{
    private const SOURCE = CommandeHistorique::SOURCE_SYSTEME;

    /** @var array<string, Produit> */
    private array $cookies = [];
    /** @var array<string, Box> */
    private array $boxes = [];

    public function __construct(
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hacheur,
        private CommandeService $commandes,
        private PaiementCommandeService $paiements,
        private Facturation $facturation,
        private ChangementStatutCommande $statuts,
        private RemboursementCommandeService $remboursements,
        private FraisLivraisonService $frais,
        private CalculTva $tva,
        private DelaisLivraison $delais,
        private ImagesResponsives $images,
        private IdentiteBoutique $boutique,
        private BloqueurEmailsDemo $bloqueur,
        #[Autowire('%kernel.project_dir%')] private string $racine,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('mot-de-passe-clients', null, InputOption::VALUE_REQUIRED, 'Mot de passe commun des clients fictifs (sinon : aléatoire, personne ne peut s\'y connecter)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Installation de la démonstration');

        if (!$this->boutique->modeDemo()) {
            $io->error('Le mode démonstration est coupé (BOUTIQUE_MODE_DEMO=0) : on n\'installe jamais de données fictives dans une vraie boutique.');

            return Command::FAILURE;
        }
        foreach ([Produit::class, Box::class, User::class, Commande::class] as $classe) {
            if ($this->em->getRepository($classe)->count([]) > 0) {
                $io->error('La base contient déjà des données : la démonstration ne s\'installe que sur une base vide (rien n\'a été modifié).');

                return Command::FAILURE;
            }
        }

        $motDePasse = (string) ($input->getOption('mot-de-passe-clients') ?: bin2hex(random_bytes(24)));
        $this->bloqueur->activer();
        try {
            $io->section('Photos');
            $photos = $this->installerPhotos();
            $io->writeln(sprintf('%d photo(s) et leurs versions légères', $photos));

            $io->section('Catalogue');
            $this->creerCatalogue();
            $io->writeln(sprintf('%d cookies, %d boxes', count($this->cookies), count($this->boxes)));

            $io->section('Clients et commandes');
            $clients = $this->creerClients($motDePasse);
            $resume = $this->creerCommandes($clients);
        } finally {
            $bloques = $this->bloqueur->desactiver();
        }

        $io->table(['Statut', 'Commandes'], array_map(null, array_keys($resume), array_values($resume)));
        $io->success(sprintf(
            "Démonstration installée : %d clients fictifs (@exemple.fr), %d commandes, %d e-mail(s) bloqué(s) (aucun n'est parti).\nAucun compte administrateur n'a été créé : inscrivez-vous sur le site, puis « php bin/console app:promote-admin <votre e-mail> ».",
            count($clients),
            array_sum($resume),
            $bloques
        ));

        return Command::SUCCESS;
    }

    private function installerPhotos(): int
    {
        $fs = new Filesystem();
        $total = 0;
        $sources = array_merge(
            array_map(static fn (array $c): array => ['produits', $c[0]], DonneesDemo::COOKIES),
            array_map(static fn (array $b): array => ['boxs', $b[0]], DonneesDemo::BOXES),
            [['boxs', DonneesDemo::BOX_PERSONNALISABLE[1]]],
        );
        foreach ($sources as [$dossier, $fichier]) {
            $source = $this->racine . '/public/asset/originales/' . $dossier . '/' . $fichier;
            $sortie = $this->racine . '/public/uploads/' . $dossier;
            $fs->copy($source, $sortie . '/' . $fichier); // l'original, pour l'administration
            $this->images->generer($source, $sortie);
            ++$total;
        }

        return $total;
    }

    private function creerCatalogue(): void
    {
        foreach (DonneesDemo::COOKIES as $nom => [$image, $prix, $stock, $allergenes, $poids, $description, $ingredients]) {
            $ordreUne = array_search($nom, DonneesDemo::A_LA_UNE, true);
            $cookie = (new Produit())
                ->setName($nom)->setDescription($description)->setPrix($prix)->setStock($stock)->setImage($image)
                ->setAllergenes($allergenes)->setTauxTva(5.5)->setPoidsGrammes($poids)
                ->setIngredients($ingredients)
                ->setConservation('À déguster dans les 5 jours, dans une boîte hermétique, à l\'abri de la chaleur. ' . DonneesDemo::MENTION)
                ->setMisEnAvant($ordreUne !== false)->setOrdreMiseEnAvant($ordreUne !== false ? $ordreUne + 1 : null);
            $this->em->persist($cookie);
            $this->cookies[$nom] = $cookie;
        }

        foreach (DonneesDemo::BOXES as $nom => [$image, $prix, $description, $recette]) {
            $box = (new Box())->setNom($nom)->setDescription($description)->setPrix($prix)->setImage($image)->setType('fixe')->setTauxTva(5.5);
            foreach ($recette as $cookie => $quantite) {
                $box->ajouterCookie($this->cookies[$cookie], $quantite);
            }
            $this->em->persist($box);
            $this->boxes[$nom] = $box;
        }

        [$nom, $image, $prix, $description] = DonneesDemo::BOX_PERSONNALISABLE;
        $perso = (new Box())->setNom($nom)->setDescription($description)->setImage($image)->setType('personnalisable')->setTauxTva(5.5)
            ->setPrix(min($prix))->setPrix6($prix[6])->setPrix12($prix[12])->setPrix24($prix[24]);
        $this->em->persist($perso);
        $this->boxes[$nom] = $perso;

        $this->em->flush();
    }

    /** @return list<User> */
    private function creerClients(string $motDePasse): array
    {
        $clients = [];
        foreach (DonneesDemo::CLIENTS as $i => [$prenom, $nom, $ville, $codePostal]) {
            $email = sprintf('%s.%s@exemple.fr', self::sansAccent($prenom), self::sansAccent($nom));
            $telephone = sprintf('0639980%03d', $i + 1); // plage réservée à la fiction
            $client = (new User())->setEmail($email)->setPrenom($prenom)->setNom($nom)->setTelephone($telephone)
                ->setRoles(['ROLE_USER'])->setEmailVerifie(true)
                ->setDateInscription(new \DateTime(sprintf('-%d days', 40 + 3 * $i)));
            $client->setPassword($this->hacheur->hashPassword($client, $motDePasse));
            $adresse = (new Adresse())->setNom('Domicile')->setRue(sprintf('%d rue de l\'Exemple', 3 + 7 * $i))
                ->setCodePostal($codePostal)->setVille($ville)->setPays('France')->setTelephone($telephone)->setParDefaut(true);
            $client->addAdresse($adresse);
            $this->em->persist($client);
            $this->em->persist($adresse);
            $clients[] = $client;
        }
        $this->em->flush();

        return $clients;
    }

    /**
     * @param list<User> $clients
     *
     * @return array<string, int> nombre de commandes par statut final
     */
    private function creerCommandes(array $clients): array
    {
        $resume = [];
        foreach (DonneesDemo::COMMANDES as $n => [$indexClient, $ilYa, $mode, $statutFinal, $lignes]) {
            $client = $clients[$indexClient];
            $date = (new \DateTimeImmutable('today 10:00', new \DateTimeZone('Europe/Paris')))->modify(sprintf('-%d days +%d minutes', $ilYa, 37 * $n));
            $commande = $this->commandeEnAttente($client, ModeLivraison::from($mode), $date, $lignes);
            $session = sprintf('cs_demo_%03d', $n + 1);
            $commande->setStripeSessionId($session);
            $this->em->flush();

            $final = CommandeStatut::from($statutFinal);
            if ($final === CommandeStatut::ANNULEE) { // jamais payée : le client a quitté le paiement
                $this->statuts->appliquer($commande, CommandeStatut::ANNULEE, self::SOURCE, null, 'Paiement abandonné (démonstration)');
            } else {
                $this->payer($commande, $session, sprintf('pi_demo_%03d', $n + 1));
                $this->avancer($commande, $final, $date, $n);
            }
            $this->em->flush();
            $resume[$final->getLibelle()] = ($resume[$final->getLibelle()] ?? 0) + 1;
        }

        return $resume;
    }

    /** @param list<array{0: string, 1: string|int, 2: int|array<string, int>}> $lignes */
    private function commandeEnAttente(User $client, ModeLivraison $mode, \DateTimeImmutable $date, array $lignes): Commande
    {
        $commande = $this->commandes->creerCommande($client);
        $commande->setDateCommande(\DateTime::createFromImmutable($date));
        $commande->setModeLivraison($mode);
        if ($mode === ModeLivraison::LIVRAISON) {
            $adresse = $client->getAdresses()->first();
            $commande->figerAdresse($adresse, $client->getNomComplet(), $adresse->getTelephone());
            $estimation = $this->delais->estimer($date);
            $commande->setLivraisonEstimee($estimation['debut'], $estimation['fin']);
        }

        foreach ($lignes as [$type, $quoi, $detail]) {
            $ligne = new LigneCommande();
            if ($type === 'cookie') {
                $produit = $this->cookies[$quoi];
                $ligne->setProduit($produit)->setQuantite($detail)->setPrixUnitaire($produit->getPrix())->setTauxTva($produit->getTauxTva());
            } elseif ($type === 'box') {
                $box = $this->boxes[$quoi];
                $ligne->setBox($box)->setQuantite($detail)->setPrixUnitaire($box->getPrix())->setTauxTva($box->getTauxTva());
                foreach ($box->getCompositions() as $composition) {
                    $ligne->addCompositionBox((new CompositionBoxPersonnalisable())->setProduit($composition->getProduit())->setQuantite($composition->getQuantite()));
                }
            } else { // box personnalisable : $quoi = taille, $detail = composition choisie
                $box = $this->boxes[DonneesDemo::BOX_PERSONNALISABLE[0]];
                $ligne->setBox($box)->setQuantite(1)->setPrixUnitaire((float) $box->getPrixPourTaille((int) $quoi))->setTauxTva($box->getTauxTva());
                foreach ($detail as $cookie => $quantite) {
                    $ligne->addCompositionBox((new CompositionBoxPersonnalisable())->setProduit($this->cookies[$cookie])->setQuantite($quantite));
                }
            }
            $commande->addLigneCommande($ligne);
        }

        // Mêmes calculs que le paiement réel : frais de livraison, total, TVA figée
        $sousTotal = 0;
        foreach ($commande->getLignesCommande() as $ligne) {
            $sousTotal += (int) round($ligne->getPrixUnitaire() * 100) * $ligne->getQuantite();
        }
        $frais = $this->frais->calculer($sousTotal, $mode === ModeLivraison::RETRAIT ? FraisLivraisonService::MODE_RETRAIT : FraisLivraisonService::MODE_LIVRAISON);
        $commande->setTotalTTC(($sousTotal + $frais) / 100)->setFraisLivraison($frais / 100);
        $tva = $this->tva->calculer(array_map(
            static fn (LigneCommande $l): array => ['ttc' => (int) round($l->getPrixUnitaire() * 100) * $l->getQuantite(), 'taux' => $l->getTauxTva() ?? 5.5],
            $commande->getLignesCommande()->toArray()
        ), $frais);
        $commande->figerTva($tva['ht'] / 100, $tva['tva'] / 100, array_map(
            static fn (array $d): array => ['taux' => $d['taux'], 'ht' => $d['ht'] / 100, 'tva' => $d['tva'] / 100, 'ttc' => $d['ttc'] / 100],
            $tva['detail']
        ));
        $this->em->persist($commande);

        return $commande;
    }

    private function payer(Commande $commande, string $session, string $paiement): void
    {
        [$resultat] = $this->paiements->finaliser((int) $commande->getId(), $session, 'paid', 'eur', (int) round($commande->getTotalTTC() * 100), self::SOURCE, $paiement);
        if ($resultat !== PaiementCommandeService::PAYEE) {
            throw new \RuntimeException(sprintf('Commande de démonstration %s : paiement simulé refusé (%s).', $commande->getNumeroCommande(), $resultat));
        }
        $this->facturation->emettreFacture($commande);
    }

    private function avancer(Commande $commande, CommandeStatut $final, \DateTimeImmutable $date, int $n): void
    {
        $retrait = $commande->getModeLivraison() === ModeLivraison::RETRAIT;
        $chemin = match ($final) {
            CommandeStatut::PAYEE => [],
            CommandeStatut::CONFIRMEE => [CommandeStatut::CONFIRMEE],
            CommandeStatut::EN_PREPARATION => [CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION],
            CommandeStatut::EXPEDIEE => [CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION, CommandeStatut::EXPEDIEE],
            CommandeStatut::LIVREE, CommandeStatut::REMBOURSEE => [CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION, CommandeStatut::EXPEDIEE, CommandeStatut::LIVREE],
            CommandeStatut::PRETE_A_RETIRER => [CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION, CommandeStatut::PRETE_A_RETIRER],
            CommandeStatut::RETIREE => [CommandeStatut::CONFIRMEE, CommandeStatut::EN_PREPARATION, CommandeStatut::PRETE_A_RETIRER, CommandeStatut::RETIREE],
            default => throw new \LogicException('Statut de démonstration non prévu : ' . $final->value),
        };
        if ($retrait && in_array(CommandeStatut::EXPEDIEE, $chemin, true)) {
            throw new \LogicException('Une commande en retrait n\'est jamais expédiée.');
        }

        foreach ($chemin as $statut) {
            if ($statut === CommandeStatut::EXPEDIEE) {
                $commande->setTransporteur('Colissimo');
                $commande->setNumeroSuivi(sprintf('DEMO%09d', 100 + $n));
                $commande->setDateExpedition(\DateTime::createFromImmutable($date->modify('+1 day')));
            }
            if ($statut === CommandeStatut::LIVREE) {
                $commande->setDateLivraison(\DateTime::createFromImmutable($date->modify('+3 days')));
            }
            $this->statuts->appliquer($commande, $statut, self::SOURCE);
            $this->em->flush();
        }

        if ($final === CommandeStatut::REMBOURSEE) {
            $this->remboursements->enregistrer((string) $commande->getStripePaymentIntentId(), (int) round($commande->getTotalTTC() * 100), true, self::SOURCE);
            $this->facturation->emettreAvoir($commande);
        }
    }

    private static function sansAccent(string $texte): string
    {
        return strtolower((string) preg_replace('/[^a-z]/i', '', (string) iconv('UTF-8', 'ASCII//TRANSLIT', $texte)));
    }
}
