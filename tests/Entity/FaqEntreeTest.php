<?php

namespace App\Tests\Entity;

use App\Entity\FaqEntree;
use App\Repository\FaqEntreeRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** Lot 8 : FAQ éditable. Une entrée est invisible tant qu'elle n'est pas publiée ; rien n'est inventé. */
class FaqEntreeTest extends TestCase
{
    private function entree(string $rubrique, string $question, int $ordre = 0): FaqEntree
    {
        return (new FaqEntree())->setRubrique($rubrique)->setQuestion($question)->setReponse('Réponse')->setOrdre($ordre);
    }

    public function testUneNouvelleEntreeNEstPasPubliee(): void
    {
        $e = new FaqEntree();

        $this->assertFalse($e->isPubliee());
        $this->assertFalse($e->isRelueParLaPatissiere());
        $this->assertSame('autre', $e->getRubrique());
    }

    public function testQuestionEtReponseSontObligatoiresEtBornees(): void
    {
        $validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        $chemins = fn (FaqEntree $e): array => array_map(fn ($v): string => $v->getPropertyPath(), iterator_to_array($validateur->validate($e)));

        $this->assertContains('question', $chemins(new FaqEntree()));
        $this->assertContains('reponse', $chemins(new FaqEntree()));
        $this->assertContains('question', $chemins($this->entree('autre', str_repeat('q', 256))));
        $this->assertContains('rubrique', $chemins($this->entree('inconnue', 'Une question ?')));
        $this->assertSame([], $chemins($this->entree('livraison', 'Combien de temps ?')));
    }

    public function testLesRubriquesSontRegroupeesDansLOrdreDuSiteEtParOrdre(): void
    {
        $groupes = FaqEntreeRepository::grouper([
            $this->entree('paiement', 'P1', 2),
            $this->entree('livraison', 'L2', 5),
            $this->entree('livraison', 'L1', 1),
            $this->entree('allergenes', 'A1'),
        ]);

        $this->assertSame(['livraison', 'allergenes', 'paiement'], array_keys($groupes), 'Ordre des rubriques : celui de FaqEntree::RUBRIQUES, les rubriques vides disparaissent.');
        $this->assertCount(2, $groupes['livraison']);
    }

    public function testLibelleDeRubrique(): void
    {
        $this->assertSame('Allergènes', $this->entree('allergenes', 'Q')->getLibelleRubrique());
        $this->assertSame('Autre', $this->entree('inconnue', 'Q')->getLibelleRubrique());
    }
}
