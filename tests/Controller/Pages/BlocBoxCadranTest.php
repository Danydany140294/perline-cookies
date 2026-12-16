<?php

namespace App\Tests\Controller\Pages;

use App\Entity\Box;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * Bloc « Envie d'un assortiment ? » de l'accueil (cadran « Couronne ») : les trois tailles avec les prix de la configuration
 * (prix6, prix12, prix24, jamais écrits en dur), au centre et dans la liste, et des liens qui ouvrent le composeur sur la
 * bonne taille ; deux anneaux décoratifs ; une seule source pour la taille présentée (data-etat).
 */
class BlocBoxCadranTest extends KernelTestCase
{
    private function rendre(?Box $box): Crawler
    {
        self::bootKernel();
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        return new Crawler($twig->render('component/_bloc_box_cadran.html.twig', ['box_personnalisable' => $box, 'saveurs' => []]));
    }

    private function box(?float $p6, ?float $p12, ?float $p24): Box
    {
        return (new Box())->setNom('Box à composer')->setType('personnalisable')->setPrix6($p6)->setPrix12($p12)->setPrix24($p24);
    }

    public function testLeBlocAfficheLesTroisTaillesAvecLesPrixDeLaConfigurationEtLesBonsLiens(): void
    {
        // prix volontairement inhabituels : ils ne peuvent venir que de la configuration
        $bloc = $this->rendre($this->box(11.5, 21.25, 33.9))->filter('#box');
        $this->assertCount(1, $bloc);

        $attendus = [6 => "11,50\u{a0}€", 12 => "21,25\u{a0}€", 24 => "33,90\u{a0}€"]; // espace insécable avant €
        $liens = $bloc->filter('.cadran__tailles a');
        $this->assertCount(3, $liens);
        foreach (array_keys($attendus) as $n => $taille) {
            $lien = $liens->eq($n);
            $this->assertSame('/box?taille='.$taille.'#composer', $lien->attr('href'));
            $this->assertSame((string) $taille, $lien->attr('data-taille'));
            $this->assertSame((string) $taille, $lien->filter('b')->text());
            $this->assertSame($attendus[$taille], $lien->filter('.cadran__prix')->text());
            // au centre du cadran : la taille et son prix
            $centre = $bloc->filter('.cadran__info[data-taille="'.$taille.'"]');
            $this->assertCount(1, $centre);
            $this->assertSame((string) $taille, $centre->filter('b')->text());
            $this->assertSame($attendus[$taille], $centre->filter('span')->text());
        }
        $this->assertStringContainsString('dès 11,50', $bloc->filter('.cadran__texte')->text());
        $this->assertSame('/box?taille=12#composer', $bloc->filter('.cadran__action a')->attr('href'));
        // bouton pause caché tant que le script ne l'a pas activé (sans JavaScript : cadran immobile)
        $this->assertNotNull($bloc->filter('[data-cadran-pause]')->attr('hidden'));
    }

    public function testUneSeuleSourcePourLaTaillePresenteeEtDeuxAnneauxDecoratifs(): void
    {
        $bloc = $this->rendre($this->box(12.99, 19.99, 29.99))->filter('#box');
        // sans JavaScript : la box de 12 est présentée (centre et liste en découlent en CSS)
        $this->assertSame('12', $bloc->attr('data-etat'));
        // deux anneaux décoratifs, sans lien avec les tailles : 7 et 10 cookies (ordinateur), 6 et 8 (mobile)
        $this->assertCount(2, $bloc->filter('.cadran__orbite'));
        foreach (['int' => [7, 6], 'ext' => [10, 8]] as $anneau => [$ordi, $mobile]) {
            $this->assertCount($ordi, $bloc->filter('.cadran__orbite--'.$anneau.' .cadran__anneau--o > span'));
            $this->assertCount($mobile, $bloc->filter('.cadran__orbite--'.$anneau.' .cadran__anneau--m > span'));
        }
    }

    public function testUneTailleSansPrixNEstNiAfficheeNiProposee(): void
    {
        $bloc = $this->rendre($this->box(12.99, 19.99, null))->filter('#box');
        $this->assertSame(['/box?taille=6#composer', '/box?taille=12#composer'], $bloc->filter('.cadran__tailles a')->extract(['href']));
        $this->assertCount(0, $bloc->filter('.cadran__info[data-taille="24"]'));

        // sans box de 12, c'est la première taille disponible qui est présentée
        $bloc = $this->rendre($this->box(null, null, 29.99))->filter('#box');
        $this->assertSame('24', $bloc->attr('data-etat'));
        $this->assertSame('/box?taille=24#composer', $bloc->filter('.cadran__action a')->attr('href'));
    }

    public function testSansBoxPersonnalisableLeBlocNEstPasAffiche(): void
    {
        $this->assertCount(0, $this->rendre(null)->filter('#box'));
        $this->assertCount(0, $this->rendre($this->box(null, null, null))->filter('#box'));
    }
}
