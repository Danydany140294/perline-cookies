<?php

namespace App\Tests\Portabilite;

use App\Exploitation\RotationSauvegardes;
use PHPUnit\Framework\TestCase;

class RotationSauvegardesTest extends TestCase
{
    public function testSupprimeSeulementLesArchivesTropAnciennes(): void
    {
        $maintenant = new \DateTimeImmutable('2026-11-28 03:30', new \DateTimeZone('Europe/Paris'));
        $noms = [
            'perline-2026-11-28-0330.tar.gz.age',
            'perline-2026-11-15-0330.tar.gz.age', // 13 jours : gardée
            'perline-2026-11-13-0330.tar.gz.age', // 15 jours : supprimée
            'perline-2026-10-01-0330.tar.gz',     // très ancienne, non chiffrée : supprimée
            'notes.txt',                          // autre fichier : jamais touché
        ];

        $this->assertSame(['perline-2026-11-13-0330.tar.gz.age', 'perline-2026-10-01-0330.tar.gz'], RotationSauvegardes::aSupprimer($noms, $maintenant, 14));
    }

    public function testNeSupprimeJamaisLaPlusRecente(): void
    {
        $maintenant = new \DateTimeImmutable('2026-11-28');
        $this->assertSame([], RotationSauvegardes::aSupprimer(['perline-2025-01-01-0330.tar.gz'], $maintenant, 14));
    }
}
