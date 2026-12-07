<?php

namespace App\Command;

use App\Entity\JournalAdmin;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\JournalAdminService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée le compte administrateur du propriétaire sans passer par le site : utile en mode démo (inscription fermée) et sur
 * un serveur qui n'envoie pas encore d'e-mails. Le mot de passe est demandé deux fois sans être affiché ; l'adresse est
 * considérée comme confirmée. Pour donner le rôle à un compte qui existe déjà : app:promote-admin.
 */
#[AsCommand(name: 'app:creer-admin', description: 'Créer le compte administrateur (mot de passe demandé sans affichage)')]
final class CreerAdminCommand extends Command
{
    public function __construct(
        private UserRepository $utilisateurs,
        private EntityManagerInterface $em,
        private UserPasswordHasherInterface $hacheur,
        private JournalAdminService $journal,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = mb_strtolower(trim((string) $io->ask('Adresse e-mail')));
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $io->error('Adresse e-mail invalide.');

            return Command::FAILURE;
        }
        if ($this->utilisateurs->findOneBy(['email' => $email]) !== null) {
            $io->error('Un compte existe déjà avec cette adresse (pour lui donner le rôle : app:promote-admin).');

            return Command::FAILURE;
        }
        $prenom = trim((string) $io->ask('Prénom'));
        $nom = trim((string) $io->ask('Nom'));
        if ($prenom === '' || $nom === '') {
            $io->error('Le prénom et le nom sont obligatoires.');

            return Command::FAILURE;
        }

        $motDePasse = (string) $io->askHidden('Mot de passe (12 caractères au moins, avec une majuscule, une minuscule et un chiffre)');
        if (!self::motDePasseSolide($motDePasse)) {
            $io->error('Mot de passe trop faible : 12 caractères au moins, avec une majuscule, une minuscule et un chiffre.');

            return Command::FAILURE;
        }
        if ($motDePasse !== (string) $io->askHidden('Le même mot de passe, une seconde fois')) {
            $io->error('Les deux mots de passe sont différents.');

            return Command::FAILURE;
        }

        $admin = new User();
        $admin->setEmail($email)->setPrenom($prenom)->setNom($nom)->setRoles(['ROLE_ADMIN'])
            ->setEmailVerifie(true)->setDateInscription(new \DateTime());
        $admin->setPassword($this->hacheur->hashPassword($admin, $motDePasse));
        $this->em->persist($admin);
        $this->em->flush();
        $this->journal->journaliser('console', JournalAdmin::ACTION_ROLES, 'User', $admin->getId(), 'Compte administrateur ' . $email . ' créé en ligne de commande', ['Rôles' => []], ['Rôles' => $admin->getRoles()]);

        $io->success(sprintf('Compte administrateur %s créé : connectez-vous sur le site avec cette adresse.', $email));

        return Command::SUCCESS;
    }

    /** Règle seule, sans saisie : testée directement. */
    public static function motDePasseSolide(string $motDePasse): bool
    {
        return mb_strlen($motDePasse) >= 12
            && preg_match('/[a-z]/', $motDePasse) === 1
            && preg_match('/[A-Z]/', $motDePasse) === 1
            && preg_match('/\d/', $motDePasse) === 1;
    }
}