<?php

namespace App\Controller\Admin;

use App\Entity\FaqEntree;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/** FAQ éditable (lot 8) : accessible au gestionnaire et à l'administrateur (/admin). Rien n'est publié tant que la case « Publiée » n'est pas cochée. */
class FaqEntreeCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return FaqEntree::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Question de la FAQ')
            ->setEntityLabelInPlural('FAQ')
            ->setDefaultSort(['rubrique' => 'ASC', 'ordre' => 'ASC', 'id' => 'ASC'])
            ->setSearchFields(['question', 'reponse']);
    }

    public function configureFields(string $pageName): iterable
    {
        return [
            IdField::new('id')->hideOnForm(),
            ChoiceField::new('rubrique', 'Rubrique')->setChoices(array_flip(FaqEntree::RUBRIQUES)),
            TextField::new('question', 'Question'),
            TextareaField::new('reponse', 'Réponse')->hideOnIndex()
                ->setHelp('Les sauts de ligne sont conservés. Gras : **mot**. Lien : [texte](https://…) ou [texte](/contact) pour une page du site. À faire valider par la pâtissière avant de publier.'),
            IntegerField::new('ordre', 'Ordre')->setHelp('Plus le nombre est petit, plus la question est haute dans sa rubrique.'),
            BooleanField::new('publiee', 'Publiée')->setHelp('Décochée : la question reste invisible sur le site.'),
            BooleanField::new('relueParLaPatissiere', 'Relue par la pâtissière')->setHelp('Simple repère pour vous : il ne bloque pas la publication.'),
            DateTimeField::new('dateModification', 'Modifiée le')->onlyOnIndex(),
        ];
    }
}
