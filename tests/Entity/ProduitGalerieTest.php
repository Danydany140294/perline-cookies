<?php

namespace App\Tests\Entity;

use App\Entity\Produit;
use App\Entity\ProduitImage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** Lot 7 : photos multiples. Sans photo supplémentaire, la photo actuelle reste la seule photo ; la galerie n'existe qu'à partir de deux vraies photos. */
class ProduitGalerieTest extends TestCase
{
    private function produit(?string $image = 'pistache.png'): Produit
    {
        return (new Produit())->setName('Cookie Pistache')->setImage($image);
    }

    private function photo(Produit $p, string $fichier, int $ordre, bool $principale = false, string $alt = 'Alt'): ProduitImage
    {
        $photo = (new ProduitImage())->setProduit($p)->setFichier($fichier)->setOrdre($ordre)->setPrincipale($principale)->setTexteAlternatif($alt);
        $p->getImages()->add($photo);

        return $photo;
    }

    public function testSansPhotoSupplementaireLaPhotoActuelleResteLaSeule(): void
    {
        $p = $this->produit();

        $this->assertSame([['fichier' => 'pistache.png', 'alt' => 'Cookie Pistache', 'principale' => true]], $p->getGalerie());
        $this->assertSame('pistache.png', $p->getPhotoPrincipale());
        $this->assertFalse($p->aUneGalerie(), 'Une seule photo : pas de galerie.');
    }

    public function testSansAucuneImageLaGalerieEstVide(): void
    {
        $p = $this->produit(null);

        $this->assertSame([], $p->getGalerie());
        $this->assertNull($p->getPhotoPrincipale());
    }

    public function testUneSeulePhotoSupplementaireNeFaitPasUneGalerie(): void
    {
        $p = $this->produit();
        $this->photo($p, 'a.jpg', 1);

        $this->assertSame('a.jpg', $p->getPhotoPrincipale());
        $this->assertFalse($p->aUneGalerie());
    }

    public function testLaPrincipaleVientEnPremierPuisLOrdreSaisi(): void
    {
        $p = $this->produit();
        $this->photo($p, 'c.jpg', 3);
        $this->photo($p, 'b.jpg', 2);
        $this->photo($p, 'a.jpg', 1, true);

        $this->assertSame(['a.jpg', 'b.jpg', 'c.jpg'], array_column($p->getGalerie(), 'fichier'));
        $this->assertTrue($p->aUneGalerie());
        $this->assertSame('a.jpg', $p->getPhotoPrincipale());
    }

    public function testSansPrincipaleLaPremiereDansLOrdreEstUtilisee(): void
    {
        $p = $this->produit();
        $this->photo($p, 'z.jpg', 5);
        $this->photo($p, 'y.jpg', 2);

        $this->assertSame('y.jpg', $p->getPhotoPrincipale());
    }

    public function testLeTexteAlternatifEtLaPhotoSontObligatoires(): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $chemins = fn (ProduitImage $i): array => array_map(fn ($v): string => $v->getPropertyPath(), iterator_to_array($validateur->validate($i)));

        $vide = $chemins(new ProduitImage());
        $this->assertContains('texteAlternatif', $vide);
        $this->assertContains('fichier', $vide);
        $this->assertContains('produit', $vide);
        $this->assertSame([], $chemins((new ProduitImage())->setProduit($this->produit())->setFichier('a.jpg')->setTexteAlternatif('Cookie vu de dessus')));
        $this->assertContains('texteAlternatif', $chemins((new ProduitImage())->setProduit($this->produit())->setFichier('a.jpg')->setTexteAlternatif('   ')));
    }
}
