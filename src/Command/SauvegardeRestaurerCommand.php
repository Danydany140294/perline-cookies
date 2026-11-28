<?php

namespace App\Command;

use App\Exploitation\Sauvegardes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Restaure une archive de app:sauvegarde:creer : base, fichiers envoyés, factures ; puis met le schéma à jour
 * (migrations) et compare le résultat à la fiche de contrôle. Tout ce qui est en place est REMPLACÉ.
 * Sur un serveur, passer par bin/restaurer (qui démarre aussi les conteneurs).
 */
#[AsCommand(name: 'app:sauvegarde:restaurer', description: 'Restaure une sauvegarde (base, photos, factures) et vérifie le résultat')]
class SauvegardeRestaurerCommand extends Command
{
    public function __construct(private Sauvegardes $sauvegardes, #[Autowire('%kernel.project_dir%')] private string $racine)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('archive', InputArgument::REQUIRED, 'Chemin de l\'archive (perline-....tar.gz ou .tar.gz.age)')
            ->addOption('cle', null, InputOption::VALUE_REQUIRED, 'Fichier de la clé privée (archive chiffrée)')
            ->addOption('remplacer', null, InputOption::VALUE_NONE, 'Confirme le remplacement d\'une base qui contient déjà des données');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $debut = microtime(true);
        $archive = (string) $input->getArgument('archive');
        if (!is_file($archive)) {
            $io->error('Archive introuvable : ' . $archive);

            return Command::FAILURE;
        }

        $actuels = $this->sauvegardes->nombres();
        if (max($actuels) > 0 && !$input->getOption('remplacer')) {
            $io->error(sprintf('La base contient déjà des données (%d commandes, %d comptes) : relancez avec --remplacer pour TOUT remplacer par la sauvegarde.', max(0, $actuels['commande']), max(0, $actuels['user'])));

            return Command::FAILURE;
        }

        try {
            $manifeste = $this->sauvegardes->restaurer($archive, $input->getOption('cle'), static fn (string $etape) => $io->writeln('• ' . $etape));
        } catch (\Throwable $e) {
            $io->error('Restauration impossible : ' . $e->getMessage());

            return Command::FAILURE;
        }

        $io->writeln('• Mise à jour du schéma (migrations)');
        $migrations = new Process(['php', 'bin/console', 'doctrine:migrations:migrate', '--no-interaction', '--allow-no-migration'], $this->racine, null, null, 1800);
        $migrations->run();
        if (!$migrations->isSuccessful()) {
            $io->error('Migrations en échec : ' . trim($migrations->getErrorOutput() ?: $migrations->getOutput()));

            return Command::FAILURE;
        }

        // Contrôle : les nombres et les fichiers retrouvés doivent être ceux de la sauvegarde
        $lignes = [];
        $ecarts = 0;
        $apres = $this->sauvegardes->nombres();
        foreach ((array) ($manifeste['nombres'] ?? []) as $table => $attendu) {
            $ok = (int) $attendu === $apres[$table];
            $ecarts += $ok ? 0 : 1;
            $lignes[] = [$table, $attendu, $apres[$table], $ok ? 'OK' : 'ÉCART'];
        }
        $fichiers = ['uploads' => $this->sauvegardes->compter($this->sauvegardes->dossierUploads()), 'factures' => $this->sauvegardes->compter($this->sauvegardes->dossierFactures())];
        foreach ((array) ($manifeste['fichiers'] ?? []) as $dossier => $attendu) {
            $ok = (int) ($attendu['nombre'] ?? -1) === $fichiers[$dossier]['nombre'];
            $ecarts += $ok ? 0 : 1;
            $lignes[] = [$dossier . ' (fichiers)', $attendu['nombre'] ?? '?', $fichiers[$dossier]['nombre'], $ok ? 'OK' : 'ÉCART'];
        }
        if ($lignes !== []) {
            $io->table(['Contrôle', 'Dans la sauvegarde', 'Restauré', ''], $lignes);
        } else {
            $io->warning('Archive sans fiche de contrôle (ancienne version) : vérifiez le site à la main.');
        }
        if ($ecarts > 0) {
            $io->error(sprintf('%d écart(s) entre la sauvegarde et le résultat.', $ecarts));

            return Command::FAILURE;
        }

        $io->success(sprintf('Sauvegarde du %s restaurée en %.1f s.', $manifeste['cree_le'] ?? '?', microtime(true) - $debut));

        return Command::SUCCESS;
    }
}
