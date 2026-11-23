<?php

namespace App\Tests\Service;

use App\Service\ImagesResponsives;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class ImagesResponsivesTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir() . '/images-test-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dossier);
    }

    private function source(int $largeur, int $hauteur, bool $png = true): string
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 100, 50));
        $fichier = $this->dossier . '/source.' . ($png ? 'png' : 'jpg');
        $png ? imagepng($image, $fichier) : imagejpeg($image, $fichier);

        return $fichier;
    }

    public function testJamaisAgrandirEtLaLargeurDOrigineEstUneVariante(): void
    {
        $service = new ImagesResponsives($this->dossier);
        $service->generer($this->source(1024, 768), $this->dossier . '/sortie', 'photo');
        $v = $service->variantes($this->dossier . '/sortie', 'photo');

        $this->assertSame([320, 480, 640, 960, 1024], array_keys($v['webp']));
        $this->assertSame([320, 480, 640, 960, 1024], array_keys($v['avif']));
        $this->assertArrayNotHasKey(1280, $v['webp'], 'Aucune variante plus large que la source');
    }

    public function testProportionsConservees(): void
    {
        $service = new ImagesResponsives($this->dossier);
        $service->generer($this->source(1000, 500), $this->dossier . '/sortie', 'p', [400]);

        $taille = getimagesize($this->dossier . '/sortie/p-400.webp');
        $this->assertSame([400, 200], [$taille[0], $taille[1]]);
    }

    public function testPetiteImageNEstPasAgrandie(): void
    {
        $service = new ImagesResponsives($this->dossier);
        $service->generer($this->source(100, 60), $this->dossier . '/sortie', 'mini');
        $v = $service->variantes($this->dossier . '/sortie', 'mini');

        $this->assertSame([100], array_keys($v['webp']));
        $this->assertSame([100, 60], array_slice(getimagesize($this->dossier . '/sortie/mini-100.webp'), 0, 2));
    }

    public function testExtensionTrompeuseEtRegenerationIdempotente(): void
    {
        // Un PNG enregistré sous une extension .jpg est lu d'après son contenu
        $png = $this->source(640, 640);
        copy($png, $this->dossier . '/faux.jpg');
        $service = new ImagesResponsives($this->dossier);

        $premiere = $service->generer($this->dossier . '/faux.jpg', $this->dossier . '/sortie');
        $seconde = $service->generer($this->dossier . '/faux.jpg', $this->dossier . '/sortie');

        $this->assertNotEmpty($premiere);
        $this->assertSame([], $seconde, 'Les variantes déjà présentes ne sont pas régénérées');
        $this->assertNotEmpty($service->variantes($this->dossier . '/sortie', 'faux')['webp']);
    }

    public function testImageIllisibleLeveUneException(): void
    {
        file_put_contents($this->dossier . '/texte.png', 'pas une image');

        $this->expectException(\RuntimeException::class);
        (new ImagesResponsives($this->dossier))->generer($this->dossier . '/texte.png', $this->dossier . '/sortie');
    }
}
