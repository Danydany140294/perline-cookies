<?php

namespace App\Controller\Admin;

use App\Entity\LignePanier;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** Lignes des paniers des clients (réservées à l'administrateur : voir access_control dans config/packages/security.yaml). */
class LignePanierCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return LignePanier::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud->setEntityLabelInSingular('Ligne de panier')->setEntityLabelInPlural('Lignes de panier')->setDefaultSort(['id' => 'DESC']);
    }

    public function configureFields(string $pageName): iterable
    {
        // Formulaires : champs par défaut d'EasyAdmin (comportement inchangé) ; listes et fiches : photo, article, prix
        if (in_array($pageName, [Crud::PAGE_NEW, Crud::PAGE_EDIT], true)) {
            return parent::configureFields($pageName);
        }

        return [
            IdField::new('id'),
            Field::new('miniature', 'Photo')->setTemplatePath('admin/champ/miniature.html.twig')->setSortable(false),
            TextField::new('nomArticle', 'Article')->setSortable(false),
            AssociationField::new('panier', 'Panier'),
            IntegerField::new('quantite', 'Quantité'),
            MoneyField::new('prixUnitaire', 'Prix unitaire')->setCurrency('EUR')->setStoredAsCents(false)->setSortable(false),
            MoneyField::new('sousTotal', 'Sous-total')->setCurrency('EUR')->setStoredAsCents(false)->setSortable(false)->setCssClass('pa-prix'),
        ];
    }
}
