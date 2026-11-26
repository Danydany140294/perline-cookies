<?php

namespace App\Tests\EventListener;

use App\Entity\FaqEntree;
use App\Entity\JournalAdmin;
use App\Entity\Produit;
use App\Entity\ProduitImage;
use App\Entity\TuileAccueil;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** Avec la base de test : créations, modifications et suppressions des questions, tuiles et photos faites dans l'administration. */
class JournalContenusBaseTest extends KernelTestCase
{
    private const AUTEUR = 'journal-test@exemple.invalid';
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        $this->em = $c->get(EntityManagerInterface::class);
        $this->nettoyer();
        $c->get('request_stack')->push(Request::create('/admin/faq-entree'));
        $admin = (new User())->setEmail(self::AUTEUR)->setRoles(['ROLE_ADMIN'])->setPassword('x')->setNom('A')->setPrenom('B');
        $c->get('security.token_storage')->setToken(new UsernamePasswordToken($admin, 'main', $admin->getRoles()));
    }

    protected function tearDown(): void
    {
        $this->nettoyer();
        parent::tearDown();
    }

    private function nettoyer(): void
    {
        $cnx = $this->em->getConnection();
        $cnx->executeStatement('DELETE FROM journal_admin WHERE auteur = ?', [self::AUTEUR]);
        $cnx->executeStatement("DELETE FROM faq_entree WHERE question LIKE 'J-%'");
        $cnx->executeStatement('DELETE FROM tuile_accueil');
        $cnx->executeStatement("DELETE FROM produit_image WHERE texte_alternatif LIKE 'J-%'");
        $cnx->executeStatement("DELETE FROM produit WHERE name LIKE 'J-%'");
    }

    /** @return list<JournalAdmin> */
    private function lignes(string $entite): array
    {
        return $this->em->getRepository(JournalAdmin::class)->findBy(['auteur' => self::AUTEUR, 'entite' => $entite], ['id' => 'ASC']);
    }

    private function verifierCycle(object $objet, string $entite, callable $modifier): void
    {
        $this->em->persist($objet);
        $this->em->flush();
        $id = $objet->getId();
        $modifier($objet);
        $this->em->flush();
        $this->em->remove($objet);
        $this->em->flush();

        $lignes = $this->lignes($entite);
        $this->assertSame([JournalAdmin::ACTION_CREATION, JournalAdmin::ACTION_MODIFICATION, JournalAdmin::ACTION_SUPPRESSION], array_map(static fn (JournalAdmin $l): string => $l->getAction(), $lignes), $entite);
        foreach ($lignes as $ligne) {
            $this->assertSame($id, $ligne->getEntiteId());
        }
        $this->assertNotEmpty($lignes[0]->getApres());
        $this->assertNotEmpty($lignes[2]->getAvant());
    }

    public function testUneQuestionDeFaq(): void
    {
        $q = (new FaqEntree())->setRubrique('autre')->setQuestion('J-question')->setReponse('Réponse');

        $this->verifierCycle($q, 'FaqEntree', static fn (FaqEntree $e) => $e->setReponse('Nouvelle réponse'));
        $this->assertStringContainsString('J-question', $this->lignes('FaqEntree')[0]->getLibelle());
    }

    public function testUneTuileDeLAccueil(): void
    {
        $t = (new TuileAccueil())->setRole('artisan')->setTitre('Avant');

        $this->verifierCycle($t, 'TuileAccueil', static fn (TuileAccueil $e) => $e->setTitre('Après'));
    }

    public function testUnePhotoDeCookie(): void
    {
        $p = (new Produit())->setName('J-cookie')->setPrix(3.5)->setDescription('Essai')->setStock(1)->setImage('essai.png')->setIsActive(true);
        $this->em->persist($p);
        $this->em->flush();
        $photo = (new ProduitImage())->setProduit($p)->setFichier('essai.jpg')->setTexteAlternatif('J-photo');

        $this->verifierCycle($photo, 'ProduitImage', static fn (ProduitImage $e) => $e->setOrdre(5));
    }

    public function testRienNEstJournaliseHorsAdministration(): void
    {
        static::getContainer()->get('request_stack')->pop();
        static::getContainer()->get('request_stack')->push(Request::create('/faq'));
        $this->em->persist((new FaqEntree())->setRubrique('autre')->setQuestion('J-hors-admin')->setReponse('R'));
        $this->em->flush();

        $this->assertSame([], $this->lignes('FaqEntree'));
    }
}
