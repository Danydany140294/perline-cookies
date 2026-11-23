<?php

namespace App\Controller\Admin;

use App\Entity\LignePanier;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class LignePanierCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return LignePanier::class;
    }

    /*
    public function configureCrud(\EasyCorp\Bundle\EasyAdminBundle\Config\Crud $crud): \EasyCorp\Bundle\EasyAdminBundle\Config\Crud
    {
        return $crud->setEntityLabelInSingular('Ligne de panier')->setEntityLabelInPlural('Lignes de panier')->setEntityPermission('ROLE_ADMIN'); // paniers des clients : réservés à l'administrateur
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id'),
            TextField::new('title'),
            TextEditorField::new('description'),
        ];
    }
    */
}
