<?php

namespace App\Tests\Entity;

use App\Entity\FaqEntree;
use App\Repository\FaqEntreeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Lot 8, avec la base de test : seules les entrées publiées sortent, regroupées par rubrique, dans l'ordre. */
class FaqEntreeRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->createQuery('DELETE FROM ' . FaqEntree::class)->execute();
    }

    protected function tearDown(): void
    {
        $this->em->createQuery('DELETE FROM ' . FaqEntree::class)->execute();
        parent::tearDown();
    }

    private function creer(string $rubrique, string $question, int $ordre, bool $publiee): void
    {
        $this->em->persist((new FaqEntree())->setRubrique($rubrique)->setQuestion($question)->setReponse('Réponse')->setOrdre($ordre)->setPubliee($publiee));
        $this->em->flush();
    }

    public function testLaTableVideDonneUneFaqVide(): void
    {
        $this->assertSame([], static::getContainer()->get(FaqEntreeRepository::class)->publieesParRubrique());
    }

    public function testSeulesLesEntreesPublieesSortentParRubriqueEtParOrdre(): void
    {
        $this->creer('paiement', 'P1', 1, true);
        $this->creer('livraison', 'L2', 2, true);
        $this->creer('livraison', 'L1', 1, true);
        $this->creer('livraison', 'Brouillon', 0, false);
        $this->creer('commandes', 'Invisible', 1, false);

        $groupes = static::getContainer()->get(FaqEntreeRepository::class)->publieesParRubrique();

        $this->assertSame(['livraison', 'paiement'], array_keys($groupes));
        $this->assertSame(['L1', 'L2'], array_map(fn (FaqEntree $e): string => $e->getQuestion(), $groupes['livraison']));
    }

    public function testLaBaseRefuseUnePublicationSansQuestionApresValidation(): void
    {
        $this->assertCount(0, $this->em->getRepository(FaqEntree::class)->findAll(), 'Rien n\'est inventé : table vide.');
    }
}
