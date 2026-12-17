<?php

namespace App\Tests\Controller\Pages;

use App\Controller\HomeController;
use App\Entity\Produit;
use App\Repository\BoxRepository;
use App\Repository\ProduitRepository;
use App\Service\DelaisLivraison;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Accueil (mosaïque « bento » branchée sur les tuiles et les réglages de l'administration). */
class AccueilTest extends WebTestCase
{
    private function produit(string $nom, int $stock = 10): Produit
    {
        return (new Produit())->setName($nom)->setStock($stock)->setIsActive(true);
    }

    public function testCookiesALaUneDAbordPuisEnVentePuisEpuises(): void
    {
        $a = $this->produit('A');
        $b = $this->produit('B');
        $c = $this->produit('C', 0);
        $d = $this->produit('D');
        $e = $this->produit('E');
        // B est à la une : il passe devant ; C (épuisé) passe après les cookies en vente ; 3 cookies au plus, sans doublon
        $this->assertSame([$b, $a, $d], HomeController::cookiesAccueil([$b], [$a, $b, $c, $d, $e]));
        $this->assertSame([$a, $d, $c], HomeController::cookiesAccueil([], [$a, $c, $d]));
        $this->assertSame([], HomeController::cookiesAccueil([], []));
    }

    public function testPageDAccueil(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');
        $this->assertResponseIsSuccessful();

        // Un seul titre principal (la grande tuile), disposition lue dans les Paramètres
        $this->assertCount(1, $crawler->filter('h1'));
        $this->assertSelectorExists('.bento .tuile--titre h1');
        $this->assertContains($crawler->filter('body')->attr('data-heros'), ['a', 'b']);
        $this->assertStringContainsString('page-accueil', (string) $crawler->filter('body')->attr('class'));
        // Chaque tuile est un lien unique (lien étiré) : aucune tuile sans lien
        $crawler->filter('.bento .tuile')->each(function ($t): void {
            $this->assertGreaterThanOrEqual(1, $t->filter('a')->count());
        });
        // Rubriques
        foreach (['#cookies', '#histoire', '#faq'] as $id) {
            $this->assertSelectorExists($id);
        }
        // Page refaite : plus aucune feuille de l'ancien site (Tailwind, Font Awesome)
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringNotContainsString('tailwind.css', $html);
        $this->assertStringNotContainsString('fontawesome', $html);
        $this->assertStringContainsString('css/site/finitions.css', $html);
        // Vidéo jamais chargée d'office
        $this->assertSelectorExists('video[preload="none"][data-src]');
    }

    /**
     * Notre histoire, fabrication, FAQ : repères aux vraies valeurs (base et configuration, rendues par le serveur, jamais
     * écrites en dur), étapes, accordéon de la FAQ (4 questions, une ouverte à la fois), lien vers toutes les questions,
     * encart contact avec les horaires des Paramètres ; et aucune formule toute faite dans les textes.
     */
    public function testSectionsHistoireFabricationEtFaqAvecLesVraiesValeurs(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $c = static::getContainer();

        // valeurs attendues, lues à la source
        $nbSaveurs = \count($c->get(ProduitRepository::class)->findAffichables());
        $boxes = $c->get(BoxRepository::class);
        $nbBoxes = \count($boxes->findBy(['type' => 'fixe', 'isActive' => true])) + (null !== $boxes->findOneBy(['type' => 'personnalisable', 'isActive' => true]) ? 1 : 0);
        /** @var \ArrayAccess<string, mixed> $livraison */
        $livraison = $c->get('app.vue_livraison');
        /** @var \ArrayAccess<string, mixed> $boutique */
        $boutique = $c->get('app.vue_boutique');
        $preparation = (int) $livraison['delais']['preparation_jours_ouvres'];
        $jours = $c->get(DelaisLivraison::class)->joursExpeditionTexte('ou');
        // un repère dont la valeur est nulle (aucune box active, par exemple) n'est pas affiché
        $attendus = array_values(array_map('strval', array_filter([$nbSaveurs, $nbBoxes], static fn (int $n): bool => $n > 0)));
        $attendus[] = (string) $preparation;

        // repères : le chiffre affiché (sans JavaScript) est la vraie valeur, et le script compte jusqu'à elle
        $chiffres = $crawler->filter('#histoire .reperes .repere__chiffre');
        $this->assertSame($attendus, $chiffres->each(fn ($b) => $b->text()));
        $this->assertSame($attendus, $chiffres->each(fn ($b) => $b->attr('data-compteur')));
        // le nombre est aussi lu par les lecteurs d'écran (le chiffre animé leur est caché)
        $this->assertStringStartsWith($attendus[0].' ', $crawler->filter('#histoire .repere')->eq(0)->filter('span')->first()->text());
        $chiffres->each(fn ($b) => $this->assertSame('true', $b->attr('aria-hidden')));
        $mention = rtrim((string) $boutique['fiche']['mention_fabrication'], '.');
        $this->assertSame($mention, $crawler->filter('#histoire .repere--mot > span')->text());

        // fabrication : 4 étapes, la dernière avec les délais et jours d'expédition de la configuration ; vidéo avec affiche
        $etapes = $crawler->filter('#fabrication .cuisine__etapes li');
        $this->assertSame(['Pétrir', 'Cuire', 'Emballer', 'Expédier'], $etapes->each(fn ($li) => $li->filter('b')->text()));
        $this->assertStringContainsString('sous '.$preparation.' jour', $etapes->eq(3)->text());
        $this->assertStringContainsString('le '.$jours, $etapes->eq(3)->text());
        // photo de « Notre histoire » : la vraie photo (variantes AVIF/WebP générées depuis l'original)
        $photo = $crawler->filter('#histoire .recit__image');
        $this->assertStringContainsString('histoire-cookies-', (string) $photo->filter('img')->attr('src'));
        $this->assertCount(2, $photo->filter('source'));
        $this->assertFileExists(dirname(__DIR__, 3).'/public/asset/originales/accueil/histoire-cookies.jpg');
        // icônes dessinées : trait principal et détails au trait fin, sur les 4 étapes et l'encart contact
        $crawler->filter('#fabrication .cuisine__ic svg, #faq .encart-contact__ic svg')->each(fn ($svg) => $this->assertGreaterThan(0, $svg->filter('.fin')->count()));
        $affiche = (string) $crawler->filter('#fabrication video')->attr('poster');
        $this->assertFileExists(\dirname(__DIR__, 3).'/public'.parse_url($affiche, \PHP_URL_PATH));

        // FAQ : accordéon de 4 questions (même nom : une seule ouverte à la fois), lien, encart contact
        $questions = $crawler->filter('#faq .faq details');
        $this->assertCount(4, $questions);
        $questions->each(fn ($d) => $this->assertSame('faq-accueil', $d->attr('name')));
        $this->assertStringContainsString('sous '.$preparation.' jour', $questions->eq(0)->text());
        $this->assertSame('/faq', $crawler->filter('#faq .faq-accueil__lien a')->attr('href'));
        $this->assertSame('/contact', $crawler->filter('#faq .encart-contact a')->attr('href'));
        $horaires = (string) $boutique['horaires_service_client'];
        $this->assertStringContainsString(mb_strtolower(mb_substr($horaires, 0, 1)).mb_substr($horaires, 1), $crawler->filter('#faq .encart-contact__txt')->text());

        // textes simples : aucune formule toute faite, aucun tiret long
        $textes = $crawler->filter('#histoire, #fabrication, #faq')->each(fn ($s) => $s->text());
        foreach (['au cœur', 'sublim', "d'exception", 'voyage', "l'art de", '—', '!!', 'promesse', 'atelier'] as $formule) {
            $this->assertStringNotContainsStringIgnoringCase($formule, implode(' ', $textes), $formule);
        }
        // étapes variées : aucune ne commence par « On », et peu de « on » dans les trois sections
        $etapes->each(fn ($li) => $this->assertDoesNotMatchRegularExpression('/^On /', $li->filter('.cuisine__txt')->text()));
        $this->assertLessThanOrEqual(4, preg_match_all('/(?<!\p{L})on(?!\p{L})/iu', implode(' ', $textes)));
        $this->assertSame('En cuisine', $crawler->filter('#fabrication .eyebrow')->text());

        // slogan du pied de page, identique à la signature de Notre histoire
        $this->assertSame('On les fait comme on les aime.', $crawler->filter('.footer-tagline')->text());
        $this->assertSame('On les fait comme on les aime.', $crawler->filter('#histoire .signature')->text());
    }
}
