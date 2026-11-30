<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * 30 novembre : les anciennes pages /user (liste, création, fiche, modification, suppression), qui affichaient
 * l'empreinte des mots de passe, n'existent plus ; l'espace client (/user/mon-compte) reste en place.
 */
final class AnciennesPagesUserTest extends WebTestCase
{
    public function testLesAnciennesRoutesNExistentPlus(): void
    {
        self::bootKernel();
        $routes = static::getContainer()->get(RouterInterface::class)->getRouteCollection();
        foreach (['app_user_index', 'app_user_new', 'app_user_show', 'app_user_edit', 'app_user_delete'] as $nom) {
            self::assertNull($routes->get($nom), $nom . ' ne doit plus exister');
        }
        foreach (['app_user_dashboard', 'app_user_update_profil', 'app_user_update_avatar'] as $nom) {
            self::assertNotNull($routes->get($nom), $nom . ' doit rester');
        }
    }

    public function testAucunGabaritNiLienNeMeneAuxAnciennesPages(): void
    {
        $racine = dirname(__DIR__, 2);
        foreach (['index', 'new', 'show', 'edit', '_form', '_delete_form'] as $gabarit) {
            self::assertFileDoesNotExist($racine . '/templates/user/' . $gabarit . '.html.twig');
        }
        $iterateur = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine . '/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterateur as $fichier) {
            $contenu = (string) file_get_contents((string) $fichier);
            self::assertDoesNotMatchRegularExpression('/app_user_(index|new|show|edit|delete)\b/', $contenu, (string) $fichier);
        }
    }
}
