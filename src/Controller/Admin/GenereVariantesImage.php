<?php

namespace App\Controller\Admin;

use App\Service\ImagesResponsives;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Après l'envoi d'une image (cookie, box) : génération des variantes AVIF/WebP (plusieurs largeurs, jamais agrandies) pour que
 * le site serve une image légère. L'original envoyé reste en place (repli si la génération échoue).
 * La classe qui l'utilise déclare dossierImages() : « produits » ou « boxs ».
 */
trait GenereVariantesImage
{
    public function __construct(private ImagesResponsives $imagesResponsives)
    {
    }

    abstract protected function dossierImages(): string;

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        parent::persistEntity($entityManager, $entityInstance);
        $this->genererVariantes($entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        parent::updateEntity($entityManager, $entityInstance);
        $this->genererVariantes($entityInstance);
    }

    private function genererVariantes(object $entite): void
    {
        $image = method_exists($entite, 'getImage') ? $entite->getImage() : null;
        if (!is_string($image) || $image === '') {
            return;
        }
        $dossier = $this->imagesResponsives->racinePublique() . '/asset/images/' . $this->dossierImages();
        $fichier = $dossier . '/' . basename($image);
        if (is_file($fichier)) {
            try {
                $this->imagesResponsives->generer($fichier, $dossier, pathinfo($image, PATHINFO_FILENAME));
            } catch (\Throwable) {
                // image non décodable : l'original est servi tel quel
            }
        }
    }
}
