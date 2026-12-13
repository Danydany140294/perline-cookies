<?php

namespace App\Form;

use App\Service\ZoneLivraison;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Commande sans compte : coordonnées (e-mail obligatoire et vérifié), mode de réception, adresse (livraison seulement),
 * acceptation des CGV et confirmation des allergènes. Les mêmes règles que pour un client connecté sont revérifiées
 * côté serveur par le contrôleur (mode proposé, zone desservie, stock, prix).
 */
class CommandeInviteType extends AbstractType
{
    public function __construct(private ZoneLivraison $zone)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Seuls les modes proposés par la boutique (configuration) sont affichés et acceptés
        $libelles = ['livraison' => 'Livraison à domicile', 'retrait' => 'Retrait sur place'];
        $modes = [];
        foreach ($options['modes'] as $mode) {
            if (isset($libelles[$mode])) {
                $modes[$libelles[$mode]] = $mode;
            }
        }

        $builder
            ->add('email', EmailType::class, [
                'label' => 'Adresse e-mail',
                'attr' => ['autocomplete' => 'email', 'inputmode' => 'email'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Indiquez votre adresse e-mail : la confirmation et le lien de suivi y seront envoyés.'),
                    new Assert\Email(message: 'Cette adresse e-mail n\'est pas valide.', mode: Assert\Email::VALIDATION_MODE_HTML5),
                    new Assert\Length(max: 180),
                ],
            ])
            ->add('prenom', TextType::class, [
                'label' => 'Prénom',
                'attr' => ['autocomplete' => 'given-name'],
                'constraints' => [new Assert\NotBlank(message: 'Indiquez votre prénom.'), new Assert\Length(max: 70)],
            ])
            ->add('nom', TextType::class, [
                'label' => 'Nom',
                'attr' => ['autocomplete' => 'family-name'],
                'constraints' => [new Assert\NotBlank(message: 'Indiquez votre nom.'), new Assert\Length(max: 70)],
            ])
            ->add('telephone', TelType::class, [
                'label' => 'Téléphone (facultatif, pour le transporteur)',
                'required' => false,
                'attr' => ['autocomplete' => 'tel', 'inputmode' => 'tel'],
                'constraints' => [new Assert\Regex(pattern: '/^\+?[0-9 .()-]{6,20}$/', message: 'Numéro de téléphone invalide.')],
            ])
            ->add('mode', ChoiceType::class, [
                'label' => 'Mode de réception',
                'choices' => $modes,
                'expanded' => true,
                'data' => $options['mode_defaut'],
                'constraints' => [new Assert\NotBlank(message: 'Choisissez la livraison ou le retrait.'), new Assert\Choice(choices: array_values($modes), message: 'Ce mode de réception n\'est pas proposé.')],
            ])
            ->add('rue', TextType::class, ['label' => 'Adresse', 'required' => false, 'attr' => ['autocomplete' => 'address-line1'], 'constraints' => [new Assert\Length(max: 255)]])
            ->add('complement', TextType::class, ['label' => 'Complément (facultatif)', 'required' => false, 'attr' => ['autocomplete' => 'address-line2'], 'constraints' => [new Assert\Length(max: 255)]])
            ->add('codePostal', TextType::class, ['label' => 'Code postal', 'required' => false, 'attr' => ['autocomplete' => 'postal-code', 'inputmode' => 'numeric'], 'constraints' => [new Assert\Length(max: 10)]])
            ->add('ville', TextType::class, ['label' => 'Ville', 'required' => false, 'attr' => ['autocomplete' => 'address-level2'], 'constraints' => [new Assert\Length(max: 100)]])
            ->add('cgv', CheckboxType::class, [
                'label' => 'J\'ai lu et j\'accepte les conditions générales de vente et la politique de confidentialité.',
                'mapped' => false,
                'constraints' => [new Assert\IsTrue(message: 'Acceptez les conditions générales de vente pour commander.')],
            ])
            ->add('allergenes', CheckboxType::class, [
                'label' => 'J\'ai vérifié les allergènes de mes articles.',
                'mapped' => false,
                'constraints' => [new Assert\IsTrue(message: 'Cochez la case « J\'ai vérifié les allergènes de mes articles » pour payer.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'modes' => [],
            'mode_defaut' => null,
            'csrf_token_id' => 'commande_invite',
            'constraints' => [new Assert\Callback($this->adresseSiLivraison(...))],
        ]);
        $resolver->setAllowedTypes('modes', 'array');
    }

    /** Livraison : adresse complète, au bon format et dans la zone desservie. Retrait : aucune adresse demandée. */
    public function adresseSiLivraison(mixed $donnees, ExecutionContextInterface $contexte): void
    {
        if (!is_array($donnees) || ($donnees['mode'] ?? null) !== 'livraison') {
            return;
        }
        foreach (['rue' => 'Indiquez l\'adresse de livraison.', 'codePostal' => 'Indiquez le code postal.', 'ville' => 'Indiquez la ville.'] as $champ => $message) {
            if (trim((string) ($donnees[$champ] ?? '')) === '') {
                $contexte->buildViolation($message)->atPath('[' . $champ . ']')->addViolation();
            }
        }
        $codePostal = trim((string) ($donnees['codePostal'] ?? ''));
        if ($codePostal === '') {
            return;
        }
        if (!preg_match('/^[0-9]{5}$/', $codePostal)) {
            $contexte->buildViolation('Le code postal doit contenir 5 chiffres.')->atPath('[codePostal]')->addViolation();
        } elseif (($raison = $this->zone->messageNonDesservie($codePostal, 'France')) !== null) {
            $contexte->buildViolation($raison)->atPath('[codePostal]')->addViolation();
        }
    }
}
