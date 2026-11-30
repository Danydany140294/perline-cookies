<?php

namespace App\Controller\Admin;

use App\Entity\Produit;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use Symfony\Component\Validator\Constraints\Image;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class ProduitCrudController extends AbstractCrudController
{
    use GenereVariantesImage;

    protected function dossierImages(): string
    {
        return 'produits';
    }

    public static function getEntityFqcn(): string
    {
        return Produit::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Cookie')
            ->setEntityLabelInPlural('Cookies')
            ->setSearchFields(['name', 'description']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Pas de suppression : un cookie vendu figure dans l'historique des commandes. On le DÉSACTIVE (interrupteur « Actif » de la liste
        // ou du formulaire) ; le journal garde la trace.
        return $actions->disable(Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->hideOnForm(),
            \EasyCorp\Bundle\EasyAdminBundle\Field\Field::new('miniature', 'Photo')->setTemplatePath('admin/champ/miniature.html.twig')->hideOnForm()->setSortable(false),
            TextField::new('name', 'Nom'),
            TextareaField::new('description', 'Description')->hideOnIndex(),
            FormField::addFieldset('Fiche détaillée (facultative : vide = « information à venir » sur le site)')->hideOnIndex(),
            TextareaField::new('ingredients', 'Ingrédients')->hideOnIndex()->setRequired(false)
                ->setHelp('Liste des ingrédients, telle qu\'elle figure sur l\'étiquette. Ne rien inventer : à laisser vide tant que la liste n\'est pas validée.'),
            IntegerField::new('poidsGrammes', 'Poids (g)')->hideOnIndex()->setRequired(false)
                ->setHelp('Poids d\'un cookie, en grammes (de 1 à 5 000).'),
            TextField::new('conservation', 'Conservation')->hideOnIndex()->setRequired(false)
                ->setHelp('Durée et mode de conservation, à faire valider par la pâtissière.'),
            TextareaField::new('conseils', 'Conseils de dégustation')->hideOnIndex()->setRequired(false),
            FormField::addFieldset('Mise en avant et disponibilité par dates (facultatif : vide = aucune limite)')->hideOnIndex(),
            DateField::new('nouveauteJusquAu', 'Nouveauté jusqu\'au')->hideOnIndex()->setRequired(false)
                ->setHelp('Le badge « Nouveauté » s\'affiche jusqu\'à cette date incluse. Vide = pas de nouveauté.'),
            BooleanField::new('editionLimitee', 'Édition limitée')->hideOnIndex()
                ->setHelp('Affiche le badge « Édition limitée ».'),
            DateField::new('disponibleDu', 'Disponible du')->hideOnIndex()->setRequired(false)
                ->setHelp('Produit saisonnier : visible et vendable à partir de cette date incluse. Vide = déjà disponible.'),
            DateField::new('disponibleJusquAu', 'Disponible jusqu\'au')->hideOnIndex()->setRequired(false)
                ->setHelp('…et jusqu\'à cette date incluse. Vide = sans fin. Hors de ces dates, le produit n\'est ni affiché ni vendable (heure de Paris).'),
            FormField::addFieldset('Prix et stock')->hideOnIndex(),
            // Prix saisis TTC, en euros (pas en centimes)
            MoneyField::new('prix', 'Prix TTC')->setCurrency('EUR')->setStoredAsCents(false),
            NumberField::new('tauxTva', 'Taux de TVA (%)')->setNumDecimals(2)->hideOnIndex()->setPermission('ROLE_ADMIN') // le gestionnaire ne voit ni ne modifie la TVA
                ->setHelp('5,5 % par défaut. À faire valider par votre comptable. Réservé à l\'administrateur.'),
            IntegerField::new('stock', 'Stock'),
            IntegerField::new('seuilAlerte', 'Seuil d\'alerte de stock')->hideOnIndex()->setRequired(false)
                ->setHelp('Facultatif : vide = seuil global (Paramètres de la boutique). Un e-mail est envoyé une seule fois quand le stock devient égal ou inférieur à ce seuil.'),
            ChoiceField::new('allergenes', 'Allergènes')
                ->setChoices(\App\Enum\Allergene::choix())->allowMultipleChoices()->renderExpanded()->hideOnIndex()->setRequired(false)
                ->setHelp('Obligatoire pour la vente de denrées alimentaires : cochez TOUS les allergènes présents (y compris traces volontaires). Rien de coché = « aucun des 14 allergènes ». Les boxes les reprennent automatiquement.'),
            BooleanField::new('misEnAvant', 'Mettre à la une')
                ->setHelp('Le cookie apparaît dans le carrousel « À la une » de la page des cookies. Décoché par défaut ; 6 cookies à la une au maximum sont conseillés.'),
            IntegerField::new('ordreMiseEnAvant', 'Ordre à la une')->hideOnIndex()->setRequired(false)
                ->setHelp('Facultatif, de 0 à 999 : plus petit = plus tôt dans le carrousel. Vide = après ceux qui ont un ordre, par ordre alphabétique.'),
            ImageField::new('image', 'Image')
                ->setBasePath('uploads/produits')
                ->setUploadDir('public/uploads/produits')
                ->setUploadedFileNamePattern('[randomhash].[extension]') // nom ALÉATOIRE : jamais le nom du fichier envoyé
                ->setFileConstraints(new Image(
                    maxSize: '2M',
                    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                    maxSizeMessage: 'L\'image est trop lourde ({{ size }} {{ suffix }}) : maximum {{ limit }} {{ suffix }}.',
                    mimeTypesMessage: 'Format d\'image non autorisé : JPEG, PNG ou WebP uniquement.',
                ))
                ->setFormTypeOption('allow_delete', false)
                ->setRequired($pageName === \EasyCorp\Bundle\EasyAdminBundle\Config\Crud::PAGE_NEW) // à la modification, on peut garder l'image actuelle
                ->setHelp('JPEG, PNG ou WebP, 2 Mo maximum. Le fichier est renommé automatiquement.')
                ->hideOnIndex(),
            TextField::new('messageDisponibilite', 'Disponibilité')->onlyOnIndex()->setTemplatePath('admin/champ/disponibilite.html.twig'),
            BooleanField::new('isActive', 'Actif')
                ->setHelp('Décoché : le cookie n\'apparaît plus sur le site et ne peut plus être commandé. Un cookie en rupture (stock à 0) est signalé automatiquement, sans toucher à ce réglage.'),
        ];
    }
}
