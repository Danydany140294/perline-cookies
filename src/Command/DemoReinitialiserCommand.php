<?php

namespace App\Command;

use App\Demo\PurgeDemo;
use App\Service\IdentiteBoutique;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Remet le site de démonstration à neuf : efface les données d'essai (catalogue, commandes, factures, comptes des
 * visiteurs...) puis réinstalle la démonstration et ses deux comptes. Lancée chaque nuit à 4 h par le service « taches »
 * (src/Exploitation/PlanningTaches.php).
 *
 * Refuse de s'exécuter si la variable d'environnement BOUTIQUE_MODE_DEMO ne vaut pas exactement 1, ou si la boutique est
 * passée en mode réel (page « Mise en service » de l'administration, gardé dans les Paramètres) : une vraie boutique n'est jamais effacée. Les comptes de l'équipe (administrateur et
 * gestionnaires réels) ne sont jamais touchés.
 */
#[AsCommand(name: 'app:demo:reinitialiser', description: 'Site de démonstration seulement : remet les données d\'essai à neuf (comptes de l\'équipe gardés)')]
class DemoReinitialiserCommand extends Command
{
    public function __construct(
        private PurgeDemo $purge,
        private IdentiteBoutique $boutique,
        private EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    /** BOUTIQUE_MODE_DEMO doit être écrite et valoir 1 : la valeur par défaut de la configuration ne suffit pas. */
    public static function variableDemoActive(): bool
    {
        $valeur = $_SERVER['BOUTIQUE_MODE_DEMO'] ?? $_ENV['BOUTIQUE_MODE_DEMO'] ?? getenv('BOUTIQUE_MODE_DEMO');

        return \is_string($valeur) && '1' === trim($valeur);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!self::variableDemoActive() || !$this->boutique->modeDemo()) {
            // Refus sans échec : la tâche de la nuit reste planifiée, elle ne doit pas envoyer une alerte chaque nuit
            $io->writeln('Refusé : boutique réelle (page « Mise en service ») ou BOUTIQUE_MODE_DEMO différente de 1 : rien à faire, une vraie boutique n\'est jamais réinitialisée.');

            return Command::SUCCESS;
        }

        $resume = $this->purge->purgerBase();
        $this->purge->purgerFichiers();
        $this->em->clear();
        $io->writeln(sprintf('Données d\'essai effacées : %d compte(s) effacé(s), %d compte(s) de l\'équipe gardé(s).', $resume['comptes'], $resume['equipe']));

        $installation = $this->getApplication()?->find('app:demo:installer');
        if (null === $installation) {
            $io->error('Commande app:demo:installer introuvable.');

            return Command::FAILURE;
        }

        return $installation->run(new ArrayInput([]), $output);
    }
}
