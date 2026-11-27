<?php

namespace App\Service;

/**
 * Met en forme une réponse de FAQ de façon sûre. Tout le texte est d'abord échappé (aucune balise saisie n'est jamais
 * interprétée), puis seules deux marques sont reconnues : **gras** et [texte](lien). Un lien n'est accepté que s'il est
 * en https ou interne (commence par un seul « / ») ; sinon il reste affiché tel quel, sans lien. Les sauts de ligne sont conservés.
 */
final class FaqTexte
{
    public function versHtml(string $texte): string
    {
        $html = htmlspecialchars($texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = preg_replace_callback(
            '/\[([^\[\]]+)\]\(([^()\s]+)\)/u',
            function (array $m): string {
                $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');

                return self::lienAutorise($url)
                    ? '<a href="'.$m[2].'" rel="noopener noreferrer">'.$m[1].'</a>'
                    : $m[0];
            },
            $html,
        ) ?? $html;

        $html = preg_replace('/\*\*([^*]+)\*\*/u', '<strong>$1</strong>', $html) ?? $html;

        return nl2br($html, false);
    }

    private static function lienAutorise(string $url): bool
    {
        if (str_contains($url, '*') || str_contains($url, chr(92)) || preg_match('/[\x00-\x1F\x7F<>"\']/', $url)) {
            return false;
        }

        return 1 === preg_match('#^https://[^/\s]+#i', $url) || 1 === preg_match('#^/(?!/)#', $url);
    }
}
