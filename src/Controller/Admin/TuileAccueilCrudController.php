<?php

namespace App\Controller\Admin;

use App\Entity\TuileAccueil;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Tuiles de l'accueil (lot 9) : photo ou courte vidéo, point central, texte, lien, ordre. Tout est facultatif : un champ vide = la valeur
 * par défaut du rôle. Une seule ligne par rôle. Les fichiers reçoivent un nom aléatoire ; les variantes AVIF/WebP des images sont générées.
 */
class TuileAccueilCrudController extends AbstractCrudController
{
    use GenereVariantesImage;

    public static function getEntityFqcn(): string
    {
        return TuileAccueil::class;
    }

    protected function dossierImages(): string
    {
        return 'accueil';
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Tuile de l\'accueil')->setEntityLabelInPlural('Accueil : tuiles')->setDefaultSort(['ordre' => 'ASC', 'id' => 'ASC']);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->hideOnForm(),
            ChoiceField::new('role', 'Tuile')->setChoices(array_flip(TuileAccueil::ROLES))->setHelp('Une seule personnalisation par tuile. La grande tuile « titre » ne peut pas être masquée.'),
            IntegerField::new('ordre', 'Ordre')->setHelp('Plus le nombre est petit, plus la tuile vient tôt (sur mobile et pour les tuiles de même taille).'),
            BooleanField::new('active', 'Affichée'),
            FormField::addFieldset('Texte et lien (facultatifs : vide = texte par défaut)')->hideOnIndex(),
            TextField::new('titre', 'Titre')->hideOnIndex()->setRequired(false),
            TextField::new('texte', 'Texte court')->hideOnIndex()->setRequired(false),
            TextField::new('libelleBouton', 'Texte du bouton')->hideOnIndex()->setRequired(false),
            ChoiceField::new('lien', 'Page visée')->setChoices(array_flip(TuileAccueil::LIENS))->hideOnIndex()->setRequired(false),
            AssociationField::new('produit', 'Cookie (tuile « vedette » seulement)')->hideOnIndex()->setRequired(false)
                ->setHelp('Vide = le premier cookie disponible en stock. Un cookie en rupture est remplacé automatiquement.'),
            FormField::addFieldset('Photo ou vidéo (facultatives)')->hideOnIndex(),
            ImageField::new('image', 'Photo')->setBasePath('asset/images/accueil')->setUploadDir('public/asset/images/accueil')
                ->setUploadedFileNamePattern('[randomhash].[extension]')
                ->setFileConstraints(new Image(maxSize: '4M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'], mimeTypesMessage: 'Format d\'image non autorisé : JPEG, PNG ou WebP uniquement.'))
                ->setFormTypeOption('allow_delete', true)->setRequired(false)
                ->setHelp('JPEG, PNG ou WebP, 4 Mo maximum. Sert aussi d\'image fixe en attendant la vidéo.'),
            TextField::new('imageAlt', 'Texte alternatif de la photo')->hideOnIndex()->setRequired(false)->setHelp('Obligatoire dès qu\'une photo est envoyée.'),
            ImageField::new('video', 'Vidéo')->setBasePath('asset/images/accueil')->setUploadDir('public/asset/images/accueil')
                ->setUploadedFileNamePattern('[randomhash].[extension]')
                ->setFileConstraints(new File(maxSize: '1M', mimeTypes: ['video/mp4', 'video/webm'], mimeTypesMessage: 'Format de vidéo non autorisé : MP4 ou WebM.', maxSizeMessage: 'La vidéo ne doit pas dépasser 1 Mo.'))
                ->setFormTypeOption('allow_delete', true)->setRequired(false)->hideOnIndex()
                ->setHelp('Courte boucle muette, MP4 ou WebM, moins de 1 Mo. Lue automatiquement seulement après le chargement de la page ; jamais si les animations sont réduites.'),
            FormField::addFieldset('Point central de la photo (le produit n\'est jamais coupé)')->hideOnIndex(),
            IntegerField::new('pointX', 'Point central, horizontal (%)')->hideOnIndex()->setHelp('0 = gauche, 50 = centre, 100 = droite.'),
            IntegerField::new('pointY', 'Point central, vertical (%)')->hideOnIndex()->setHelp('0 = haut, 50 = centre, 100 = bas.'),
        ];
    }
}
