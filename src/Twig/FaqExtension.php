<?php

namespace App\Twig;

use App\Service\FaqTexte;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/** Filtre |faq_texte : réponse de FAQ en HTML sûr (gras et liens autorisés, tout le reste échappé). */
class FaqExtension extends AbstractExtension
{
    public function __construct(private FaqTexte $texte)
    {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('faq_texte', $this->texte->versHtml(...), ['is_safe' => ['html']])];
    }
}
