<?php

namespace App\Command;

use App\Service\ImagesResponsives;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:images:optimiser', description: 'Génère les variantes AVIF/WebP (plusieurs largeurs, jamais agrandies) des images d\'origine de public/asset/originales/')]
class OptimiserImagesCommand extends Command
{
    /**
     * Dossier source => [dossier de sortie (public), largeurs]. Les originaux sont rangés dans public/asset/originales/ (le site
     * n'affiche que les variantes légères générées à partir d'eux).
     */
    private const CIBLES = [
        'produits' => ['uploads/produits', ImagesResponsives::LARGEURS],
        'boxs' => ['uploads/boxs', ImagesResponsives::LARGEURS],
        'accueil' => ['asset/images', [640, 960, 1280, 1672]],
        'logo' => ['asset', [160, 320, 640]],
    ];

    public function __construct(private ImagesResponsives $images, #[Autowire('%kernel.project_dir%')] private string $racine)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('forcer', 'f', InputOption::VALUE_NONE, 'Régénère même les variantes déjà présentes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $total = 0;
        foreach (self::CIBLES as $dossier => [$sortie, $largeurs]) {
            foreach (glob($this->racine . '/public/asset/originales/' . $dossier . '/*.{png,jpg,jpeg,webp}', GLOB_BRACE) ?: [] as $source) {
                try {
                    $fichiers = $this->images->generer($source, $this->racine . '/public/' . $sortie, null, $largeurs, (bool) $input->getOption('forcer'));
                } catch (\Throwable $e) {
                    $io->warning(sprintf('%s : %s', basename($source), $e->getMessage()));
                    continue;
                }
                $total += count($fichiers);
                $io->writeln(sprintf('%-45s %2d fichier(s) écrit(s)', $dossier . '/' . basename($source), count($fichiers)));
            }
        }
        $io->success(sprintf('%d variante(s) générée(s).', $total));

        return Command::SUCCESS;
    }
}
