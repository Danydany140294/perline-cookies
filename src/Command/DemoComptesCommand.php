<?php

namespace App\Command;

use App\Demo\InstallationComptesDemo;
use App\Service\IdentiteBoutique;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Crée ou remet à jour les deux comptes de démonstration (client et administrateur « démo ») sur une base déjà remplie,
 * sans toucher au reste (catalogue, commandes, autres comptes). Mode démonstration seulement ; identifiants lus dans
 * .env.local (DEMO_CLIENT_EMAIL, DEMO_CLIENT_MDP, DEMO_ADMIN_EMAIL, DEMO_ADMIN_MDP). Les mots de passe ne sont jamais affichés.
 */
#[AsCommand(name: 'app:demo:comptes', description: 'Mode démo : crée ou remet à jour les deux comptes de démonstration, sans toucher au reste de la base')]
class DemoComptesCommand extends Command
{
    public function __construct(private InstallationComptesDemo $installation, private IdentiteBoutique $boutique)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$this->boutique->modeDemo()) {
            $io->error('Refusé : la boutique est en mode réel (BOUTIQUE_MODE_DEMO=0 ou page « Mise en service ») : aucun compte de démonstration sur une vraie boutique.');

            return Command::FAILURE;
        }
        $resultat = $this->installation->installer();
        if ([] === $resultat['crees'] && [] === $resultat['misAJour'] && [] === $resultat['refuses']) {
            $io->error('Aucun compte de démonstration configuré : renseignez DEMO_CLIENT_EMAIL, DEMO_CLIENT_MDP, DEMO_ADMIN_EMAIL et DEMO_ADMIN_MDP dans .env.local.');

            return Command::FAILURE;
        }
        foreach ($resultat['crees'] as $email) {
            $io->writeln("Créé : $email");
        }
        foreach ($resultat['misAJour'] as $email) {
            $io->writeln("Mot de passe remis à jour : $email");
        }
        if ([] !== $resultat['refuses']) {
            $io->error('Non modifié (ce compte existe et n\'est pas un compte de démonstration) : '.implode(', ', $resultat['refuses']).'. Choisissez une autre adresse dans .env.local.');

            return Command::FAILURE;
        }
        $io->success('Comptes de démonstration prêts.');

        return Command::SUCCESS;
    }
}
