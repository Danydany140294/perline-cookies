<?php

namespace App\Command;

use App\Exploitation\RotationSauvegardes;
use App\Exploitation\Sauvegardes;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sauvegarde complète (base + fichiers envoyés + factures), chiffrée, copiée hors du serveur, avec rotation.
 * Lancée chaque nuit par les tâches planifiées ; en cas d'échec, la tâche échoue et une alerte part par e-mail.
 * À la main : docker compose exec taches php bin/console app:sauvegarde:creer
 */
#[AsCommand(name: 'app:sauvegarde:creer', description: 'Crée une sauvegarde complète datée (base, photos, factures) et l\'envoie hors du serveur')]
class SauvegardeCreerCommand extends Command
{
    public function __construct(
        private Sauvegardes $sauvegardes,
        private HttpClientInterface $http,
        #[Autowire('%env(default::SAUVEGARDE_CLE_PUBLIQUE)%')] private ?string $clePublique = null,
        #[Autowire('%env(default::SAUVEGARDE_DESTINATION)%')] private ?string $destination = null,
        #[Autowire('%env(default::SAUVEGARDE_JOURS)%')] private ?string $jours = null,
        #[Autowire('%env(default::SAUVEGARDE_SEMAINES)%')] private ?string $semaines = null,
        #[Autowire('%env(default::SURVEILLANCE_PING_SAUVEGARDE)%')] private ?string $ping = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('sans-envoi', null, InputOption::VALUE_NONE, 'Garde la sauvegarde sur ce serveur seulement (pas de copie hors du serveur)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
        $debut = microtime(true);
        $dossier = $this->sauvegardes->dossier();
        $fs = new Filesystem();

        try {
            $archive = $this->sauvegardes->creer($dossier . '/quotidiennes', $maintenant, $this->clePublique ?: null);
            $nom = basename($archive);
            $hebdomadaire = $maintenant->format('N') === '7'; // le dimanche, une copie est gardée plus longtemps
            if ($hebdomadaire) {
                $fs->copy($archive, $dossier . '/hebdomadaires/' . $nom);
            }
            $io->writeln(sprintf('Archive : %s (%s)%s', $nom, self::taille((int) filesize($archive)), $this->clePublique ? ', chiffrée' : ', NON chiffrée'));

            // Rotation locale
            $joursQuotidiens = max(1, (int) ($this->jours ?: 14));
            $joursHebdo = 7 * max(1, (int) ($this->semaines ?: 8));
            $supprimees = $this->rotationLocale($dossier . '/quotidiennes', $maintenant, $joursQuotidiens)
                + $this->rotationLocale($dossier . '/hebdomadaires', $maintenant, $joursHebdo);

            // Copie hors du serveur + rotation distante
            $distant = false;
            if (!$input->getOption('sans-envoi') && $this->destination) {
                $cible = rtrim($this->destination, '/');
                $this->rclone(['mkdir', $cible . '/quotidiennes']); // la rotation échoue sur un dossier qui n'existe pas encore
                $this->rclone(['mkdir', $cible . '/hebdomadaires']);
                $this->rclone(['copyto', $archive, $cible . '/quotidiennes/' . $nom]);
                if ($hebdomadaire) {
                    $this->rclone(['copyto', $archive, $cible . '/hebdomadaires/' . $nom]);
                }
                $this->rclone(['delete', '--min-age', $joursQuotidiens . 'd', '--include', Sauvegardes::PREFIXE . '*', $cible . '/quotidiennes']);
                $this->rclone(['delete', '--min-age', $joursHebdo . 'd', '--include', Sauvegardes::PREFIXE . '*', $cible . '/hebdomadaires']);
                $distant = true;
                $io->writeln('Copie hors du serveur : ' . $cible);
            } elseif (!$this->destination) {
                $io->warning('Aucune destination hors du serveur (SAUVEGARDE_DESTINATION) : la sauvegarde reste sur ce serveur.');
            }

            $this->ecrireEtat(['ok' => true, 'le' => $maintenant->format(\DATE_ATOM), 'archive' => $nom, 'octets' => filesize($archive), 'chiffree' => (bool) $this->clePublique, 'hors_serveur' => $distant, 'duree_secondes' => round(microtime(true) - $debut, 1)]);
            $this->pinger('');
            $io->success(sprintf('Sauvegarde terminée en %.1f s (%d ancienne(s) archive(s) supprimée(s) ici).', microtime(true) - $debut, $supprimees));

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->ecrireEtat(['ok' => false, 'le' => $maintenant->format(\DATE_ATOM), 'erreur' => $e->getMessage()]);
            $this->pinger('/fail');
            $io->error('Sauvegarde en échec : ' . $e->getMessage());

            return Command::FAILURE;
        }
    }

    private function rotationLocale(string $dossier, \DateTimeImmutable $maintenant, int $jours): int
    {
        if (!is_dir($dossier)) {
            return 0;
        }
        $aSupprimer = RotationSauvegardes::aSupprimer(array_values(array_diff(scandir($dossier) ?: [], ['.', '..'])), $maintenant, $jours);
        (new Filesystem())->remove(array_map(static fn (string $n): string => $dossier . '/' . $n, $aSupprimer));

        return count($aSupprimer);
    }

    /** @param list<string> $arguments */
    private function rclone(array $arguments): void
    {
        $process = new Process(array_merge(['rclone', '--retries', '3', '--low-level-retries', '5'], $arguments), null, null, null, 3600);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new \RuntimeException('copie hors du serveur en échec : ' . trim($process->getErrorOutput()));
        }
    }

    /** @param array<string, mixed> $etat */
    private function ecrireEtat(array $etat): void
    {
        $fichier = $this->sauvegardes->dossier() . '/derniere.json';
        $precedent = is_file($fichier) ? (array) json_decode((string) file_get_contents($fichier), true) : [];
        if ($etat['ok'] === false && isset($precedent['derniere_reussie'])) {
            $etat['derniere_reussie'] = $precedent['derniere_reussie'];
        } elseif ($etat['ok'] === true) {
            $etat['derniere_reussie'] = $etat['le'];
        }
        (new Filesystem())->dumpFile($fichier, (string) json_encode($etat, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE));
    }

    private function pinger(string $suffixe): void
    {
        if (!$this->ping) {
            return;
        }
        try {
            $this->http->request('GET', rtrim($this->ping, '/') . $suffixe, ['timeout' => 10])->getStatusCode();
        } catch (\Throwable) {
            // la surveillance extérieure est un plus : son absence ne fait pas échouer la sauvegarde
        }
    }

    private static function taille(int $octets): string
    {
        return $octets >= 1048576 ? sprintf('%.1f Mo', $octets / 1048576) : sprintf('%d Ko', (int) ceil($octets / 1024));
    }
}
