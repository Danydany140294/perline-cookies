<?php

// Mise en forme du code PHP (règles @Symfony). Vérifier : vendor/bin/php-cs-fixer check --diff ; corriger : vendor/bin/php-cs-fixer fix
$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/config', __DIR__ . '/migrations', __DIR__ . '/public'])
    ->exclude(['e2e'])
    ->notPath([
        'bundles.php',
        'reference.php',
    ])
;

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
    ])
    ->setFinder($finder)
    // Fin de ligne du système : CRLF dans une copie Windows (core.autocrlf), LF dans la CI ; le dépôt garde LF
    ->setLineEnding(PHP_EOL)
    ->setCacheFile(__DIR__ . '/var/.php-cs-fixer.cache')
;
