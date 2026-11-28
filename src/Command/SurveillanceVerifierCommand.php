<?php

namespace App\Command;

use App\Exploitation\AlerteExploitation;
use App\Exploitation\Sauvegardes;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Surveillance interne (toutes les 10 minutes, par les tâches planifiées) : envoie une alerte par e-mail si
 * la base ne répond plus, si le disque est presque plein, si la dernière sauvegarde est trop ancienne ou en échec,
 * si des e-mails aux clients sont bloqués (worker arrêté) ou définitivement en échec.
 * Ce qu'elle ne peut pas voir : la panne du serveur entier (voir la surveillance extérieure de /sante).
 */
#[AsCommand(name: 'app:surveillance:verifier', description: 'Vérifie la santé du site et envoie une alerte en cas de problème')]
class SurveillanceVerifierCommand extends Command
{
    public const DISQUE_ALERTE_POURCENT = 10;
    public const SAUVEGARDE_HEURES_MAX = 26;
    public const FILE_ATTENTE_MINUTES_MAX = 15;

    public function __construct(private Connection $connexion, private Sauvegardes $sauvegardes, private AlerteExploitation $alerte)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $problemes = [];

        try {
            $this->connexion->fetchOne('SELECT 1');
            $base = true;
        } catch (\Throwable $e) {
            $base = false;
            $problemes['La base de données ne répond plus'] = $e->getMessage();
        }

        $libre = @disk_free_space($this->sauvegardes->dossier()) ?: @disk_free_space('.');
        $total = @disk_total_space('.');
        if ($libre !== false && $total && 100 * $libre / $total < self::DISQUE_ALERTE_POURCENT) {
            $problemes['Le disque du serveur est presque plein'] = sprintf('%.1f Go libres sur %.1f Go. Supprimez d\'anciennes images Docker (docker image prune) ou agrandissez le disque.', $libre / 1e9, $total / 1e9);
        }

        $probleme = $this->etatSauvegarde();
        if ($probleme !== null) {
            $problemes['Sauvegarde : ' . $probleme[0]] = $probleme[1];
        }

        if ($base) {
            try {
                $bloques = (int) $this->connexion->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'default' AND delivered_at IS NULL AND available_at < ?", [(new \DateTimeImmutable(sprintf('-%d minutes', self::FILE_ATTENTE_MINUTES_MAX)))->format('Y-m-d H:i:s')]);
                if ($bloques > 0) {
                    $problemes['Des e-mails aux clients attendent depuis plus de 15 minutes'] = sprintf('%d e-mail(s) en attente : le worker est sans doute arrêté (docker compose ps ; docker compose restart worker).', $bloques);
                }
                $echecs = (int) $this->connexion->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'failed'");
                if ($echecs > 0) {
                    $problemes['Des e-mails aux clients sont en échec'] = sprintf('%d e-mail(s) en échec après plusieurs essais : php bin/console messenger:failed:show, puis messenger:failed:retry.', $echecs);
                }
            } catch (\Throwable) {
                // table des messages absente (ancienne version) : rien à surveiller
            }
        }

        foreach ($problemes as $sujet => $detail) {
            $this->alerte->envoyer($sujet, $detail);
            $io->warning($sujet . ' : ' . $detail);
        }
        if ($problemes === []) {
            $io->success('Tout va bien.');
        }

        return Command::SUCCESS; // les problèmes sont signalés par e-mail ; la tâche elle-même a réussi
    }

    /** @return array{0: string, 1: string}|null */
    private function etatSauvegarde(): ?array
    {
        $dossier = $this->sauvegardes->dossier();
        $fichier = $dossier . '/derniere.json';
        if (!is_file($fichier)) {
            // Aucune sauvegarde encore : normal juste après l'installation, anormal au-delà d'un jour
            $installe = is_dir($dossier) ? filemtime($dossier) : false;
            if ($installe !== false && time() - $installe > self::SAUVEGARDE_HEURES_MAX * 3600) {
                return ['aucune sauvegarde n\'a jamais réussi', 'Lancez bin/sauvegarder et lisez le message d\'erreur.'];
            }

            return null;
        }
        $etat = (array) json_decode((string) file_get_contents($fichier), true);
        $reussie = isset($etat['derniere_reussie']) ? strtotime((string) $etat['derniere_reussie']) : false;
        if ($reussie === false || time() - $reussie > self::SAUVEGARDE_HEURES_MAX * 3600) {
            return ['la dernière sauvegarde réussie date de plus d\'un jour', ($etat['ok'] ?? true) === false ? 'Dernière erreur : ' . ($etat['erreur'] ?? '?') : 'La tâche de nuit ne s\'est pas lancée : docker compose ps (le service « taches » doit tourner).'];
        }
        if (($etat['ok'] ?? true) === false) {
            return ['la dernière tentative a échoué', (string) ($etat['erreur'] ?? '?')];
        }

        return null;
    }
}
