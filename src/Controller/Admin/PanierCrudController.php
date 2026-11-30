<?php

namespace App\Controller\Admin;

use App\Entity\Panier;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;

/** Paniers des clients (réservés à l'administrateur : voir access_control dans config/packages/security.yaml). */
class PanierCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Panier::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Panier')->setEntityLabelInPlural('Paniers actifs')->setDefaultSort(['id' => 'DESC']);
    }

    public function configureFields(string $pageName): iterable
    {
        // Formulaires : champs par défaut d'EasyAdmin (comportement inchangé) ; listes et fiches : miniatures, articles et total
        if (in_array($pageName, [Crud::PAGE_NEW, Crud::PAGE_EDIT], true)) {
            return parent::configureFields($pageName);
        }

        return [
            IdField::new('id'),
            Field::new('miniature', 'Articles')->setTemplatePath('admin/champ/miniature.html.twig')->setSortable(false),
            AssociationField::new('user', 'Client'),
            IntegerField::new('nombreArticles', 'Nombre d\'articles')->setSortable(false),
            MoneyField::new('total', 'Total')->setCurrency('EUR')->setStoredAsCents(false)->setSortable(false)->setCssClass('pa-prix'),
            DateTimeField::new('dateCreation', 'Créé le'),
            DateTimeField::new('dateExpiration', 'Expire le'),
        ];
    }
}
