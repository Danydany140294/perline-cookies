<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Form\RegistrationForm;
use App\Security\VerifieEmailChecker;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Sans base de données ; le parcours complet « créer son compte en payant » est dans tests/e2e/tests/31-compte-au-paiement.spec.js) :
 * inscription raccourcie (un seul champ de mot de passe, téléphone facultatif) et règle de reconnexion inchangée.
 */
class PaiementCompteTest extends KernelTestCase
{
    private function formulaire(): \Symfony\Component\Form\FormInterface
    {
        self::bootKernel();

        return static::getContainer()->get('form.factory')->create(RegistrationForm::class, new User(), ['csrf_protection' => false]);
    }

    public function testPlusDeConfirmationDeMotDePasse(): void
    {
        $form = $this->formulaire();

        $this->assertTrue($form->has('plainPassword'));
        $this->assertFalse($form->get('plainPassword')->has('second'), 'Plus de champ « Confirmer le mot de passe ».');
        $this->assertFalse($form->get('plainPassword')->has('first'));
    }

    public function testLeTelephoneEstFacultatifMaisSaLongueurResteControleeSiRenseigne(): void
    {
        $form = $this->formulaire();
        /** @var ValidatorInterface $validateur */
        $validateur = static::getContainer()->get('validator');
        $contraintes = $form->get('Telephone')->getConfig()->getOption('constraints');

        $this->assertFalse($form->get('Telephone')->isRequired());
        $this->assertCount(0, $validateur->validate(null, $contraintes), 'Téléphone vide (le formulaire transforme « » en null) : accepté.');
        $this->assertCount(0, $validateur->validate('0612345678', $contraintes));
        $this->assertGreaterThan(0, \count($validateur->validate('0612', $contraintes)), 'Trop court : refusé.');
    }

    public function testLesReglesDeMotDePasseNeChangentPas(): void
    {
        $form = $this->formulaire();
        $validateur = static::getContainer()->get('validator');
        $contraintes = $form->get('plainPassword')->getConfig()->getOption('constraints');

        $this->assertGreaterThan(0, \count($validateur->validate('court1A', $contraintes)), '8 caractères minimum');
        $this->assertGreaterThan(0, \count($validateur->validate('toutenminuscule1', $contraintes)), 'une majuscule exigée');
        $this->assertGreaterThan(0, \count($validateur->validate('SansChiffreIci', $contraintes)), 'un chiffre exigé');
        $this->assertCount(0, $validateur->validate('Perline-Test-2026', $contraintes));
    }

    public function testLaReconnexionResteRefuseeTantQueLEmailNEstPasConfirme(): void
    {
        $user = (new User())->setEmailVerifie(false);

        $this->expectException(CustomUserMessageAccountStatusException::class);
        (new VerifieEmailChecker(new \App\Service\IdentiteBoutique([])))->checkPreAuth($user);
    }

    public function testUnCompteConfirmePeutSeConnecter(): void
    {
        $this->expectNotToPerformAssertions();
        (new VerifieEmailChecker(new \App\Service\IdentiteBoutique([])))->checkPreAuth((new User())->setEmailVerifie(true));
    }
}
