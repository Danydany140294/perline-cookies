<?php

namespace App\Tests\Command;

use App\Command\MigrerUploadsCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

class MigrerUploadsCommandTest extends TestCase
{
    private string $racine;

    protected function setUp(): void
    {
        $this->racine = sys_get_temp_dir() . '/migrer-uploads-' . bin2hex(random_bytes(4));
        $fs = new Filesystem();
        $fs->dumpFile($this->racine . '/public/asset/images/produits/cookie.png', 'a');
        $fs->dumpFile($this->racine . '/public/asset/images/accueil/' . str_repeat('ab', 20) . '.png', 'b');
        $fs->dumpFile($this->racine . '/public/asset/images/accueil/decor-du-site.png', 'c');
        $fs->dumpFile($this->racine . '/public/asset/images/home/avatar_12.jpg', 'd');
        $fs->dumpFile($this->racine . '/public/asset/images/home/img1.jpg', 'e');
        $fs->dumpFile($this->racine . '/public/asset/images/boxs/box.png', 'nouvelle');
        $fs->dumpFile($this->racine . '/public/uploads/boxs/box.png', 'deja-la');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->racine);
    }

    private function lancer(array $options = []): string
    {
        $tester = new CommandTester(new MigrerUploadsCommand($this->racine));
        $tester->execute($options);
        $this->assertSame(0, $tester->getStatusCode());

        return $tester->getDisplay();
    }

    public function testSansExecuterRienNeBouge(): void
    {
        $this->assertStringContainsString('3 fichier(s) à déplacer', $this->lancer());
        $this->assertFileExists($this->racine . '/public/asset/images/produits/cookie.png');
        $this->assertFileDoesNotExist($this->racine . '/public/uploads/produits/cookie.png');
    }

    public function testDeplaceSeulementLesFichiersEnvoyesSansRienEcraser(): void
    {
        $this->assertStringContainsString('3 fichier(s) déplacé(s), 1 déjà présent(s)', $this->lancer(['--executer' => true]));
        $p = $this->racine . '/public/';
        $this->assertFileExists($p . 'uploads/produits/cookie.png');
        $this->assertFileExists($p . 'uploads/accueil/' . str_repeat('ab', 20) . '.png');
        $this->assertFileExists($p . 'uploads/avatars/avatar_12.jpg');
        $this->assertFileExists($p . 'asset/images/accueil/decor-du-site.png', 'une image du site ne bouge pas');
        $this->assertFileExists($p . 'asset/images/home/img1.jpg', 'une image du site ne bouge pas');
        $this->assertStringEqualsFile($p . 'uploads/boxs/box.png', 'deja-la', 'rien n\'est écrasé');
        $this->assertFileExists($p . 'asset/images/boxs/box.png', 'le doublon reste à sa place');
    }
}
