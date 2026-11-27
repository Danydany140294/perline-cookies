<?php

namespace App\Controller\Admin;

use App\Entity\ProduitImage;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Photos supplémentaires des cookies (lot 7). Une seule photo « principale » par cookie (cocher l'une décoche les autres).
 * Le fichier envoyé reçoit un nom aléatoire ; les variantes AVIF/WebP sont générées comme pour les autres images.
 * Supprimer une ligne retire la photo de la galerie ; le fichier reste sur le serveur.
 */
class ProduitImageCrudController extends AbstractCrudController
{
    use GenereVariantesImage {
        persistEntity as private persistEtVariantes;
        updateEntity as private updateEtVariantes;
    }

    public static function getEntityFqcn(): string
    {
        return ProduitImage::class;
    }

    protected function dossierImages(): string
    {
        return 'produits';
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Photo de cookie')
            ->setEntityLabelInPlural('Photos des cookies')
            ->setDefaultSort(['produit' => 'ASC', 'ordre' => 'ASC', 'id' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->hideOnForm(),
            AssociationField::new('produit', 'Cookie'),
            ImageField::new('fichier', 'Photo')
                ->setBasePath('asset/images/produits')
                ->setUploadDir('public/asset/images/produits')
                ->setUploadedFileNamePattern('[randomhash].[extension]')
                ->setFileConstraints(new Image(
                    maxSize: '4M',
                    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                    mimeTypesMessage: 'Format d\'image non autorisé : JPEG, PNG ou WebP uniquement.',
                ))
                ->setFormTypeOption('allow_delete', false)
                ->setRequired(Crud::PAGE_NEW === $pageName)
                ->setHelp('JPEG, PNG ou WebP, 4 Mo maximum, de préférence 3 000 px de côté (voir le guide de prise de vue). Nom renommé automatiquement.'),
            TextField::new('texteAlternatif', 'Texte alternatif')
                ->setHelp('Décrit la photo aux personnes qui ne la voient pas (obligatoire). Ex. : « Cookie Pistache Cannelle, vue trois-quarts sur fond crème ».'),
            IntegerField::new('ordre', 'Ordre')->setHelp('Plus le nombre est petit, plus la photo vient tôt dans la galerie.'),
            BooleanField::new('principale', 'Photo principale')->setHelp('Une seule par cookie : en cocher une décoche les autres. Sans photo principale, la première de la galerie est utilisée.'),
        ];
    }

    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->persistEtVariantes($entityManager, $entityInstance);
        $this->uneSeulePrincipale($entityManager, $entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->updateEtVariantes($entityManager, $entityInstance);
        $this->uneSeulePrincipale($entityManager, $entityInstance);
    }

    /** Si cette photo est « principale », les autres photos du même cookie ne le sont plus. */
    private function uneSeulePrincipale(EntityManagerInterface $em, object $entite): void
    {
        if (!$entite instanceof ProduitImage || !$entite->isPrincipale() || null === $entite->getProduit()) {
            return;
        }
        foreach ($entite->getProduit()->getImages() as $autre) {
            if ($autre !== $entite && $autre->isPrincipale()) {
                $autre->setPrincipale(false);
            }
        }
        $em->flush();
    }
}
