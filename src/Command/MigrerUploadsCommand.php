<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Déplace les fichiers envoyés depuis l'administration de leur ancien emplacement (mélangé aux fichiers du code,
 * public/asset/images/...) vers public/uploads/, le seul dossier à sauvegarder. Rien n'est écrasé : un fichier déjà
 * présent à l'arrivée est laissé tel quel. Sans --executer, la commande affiche seulement ce qu'elle ferait.
 */
#[AsCommand(name: 'app:uploads:migrer', description: 'Range les fichiers envoyés (photos, avatars) dans public/uploads/ (ancien emplacement : public/asset/images/)')]
class MigrerUploadsCommand extends Command
{
    /**
     * Ancien dossier => [nouveau dossier, motif des fichiers concernés]. Dans « accueil » et « home », seuls les fichiers
     * envoyés sont déplacés (nom aléatoire de 40 caractères, ou préfixe avatar_) : les images du site restent en place.
     */
    public const CORRESPONDANCES = [
        'asset/images/produits' => ['uploads/produits', '/.*/'],
        'asset/images/boxs' => ['uploads/boxs', '/.*/'],
        'asset/images/accueil' => ['uploads/accueil', '/^[0-9a-f]{40}/'],
        'asset/images/home' => ['uploads/avatars', '/^avatar_/'],
    ];

    public function __construct(#[Autowire('%kernel.project_dir%')] private string $racine)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('executer', null, InputOption::VALUE_NONE, 'Déplace réellement les fichiers (sinon : simple aperçu)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $executer = (bool) $input->getOption('executer');
        $fs = new Filesystem();
        $deplaces = $ignores = 0;

        foreach (self::CORRESPONDANCES as $ancien => [$nouveau, $motif]) {
            $source = $this->racine . '/public/' . $ancien;
            if (!is_dir($source)) {
                continue;
            }
            foreach (scandir($source) ?: [] as $nom) {
                $fichier = $source . '/' . $nom;
                if (!is_file($fichier) || !preg_match($motif, $nom)) {
                    continue;
                }
                $cible = $this->racine . '/public/' . $nouveau . '/' . $nom;
                if (is_file($cible)) {
                    ++$ignores;
                    continue;
                }
                ++$deplaces;
                $io->writeln(sprintf('%s/%s -> %s/', $ancien, $nom, $nouveau), OutputInterface::VERBOSITY_VERBOSE);
                if ($executer) {
                    $fs->mkdir(dirname($cible));
                    $fs->rename($fichier, $cible);
                }
            }
        }

        $message = sprintf('%d fichier(s) %s, %d déjà présent(s) à l\'arrivée (laissés en place).', $deplaces, $executer ? 'déplacé(s)' : 'à déplacer', $ignores);
        $executer ? $io->success($message) : $io->note($message . ' Relancez avec --executer pour les déplacer.');

        return Command::SUCCESS;
    }
}
