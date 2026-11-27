<?php

namespace App\Controller;

use App\Entity\FaqEntree;
use App\Repository\FaqEntreeRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page FAQ (lot 8) : uniquement les entrées publiées dans l'administration ; « La FAQ arrive bientôt » tant qu'il n'y en a aucune. */
class FaqController extends AbstractController
{
    #[Route('/faq', name: 'app_faq')]
    public function index(FaqEntreeRepository $depot): Response
    {
        return $this->render('faq/index.html.twig', [
            'rubriques' => $depot->publieesParRubrique(),
            'libelles' => FaqEntree::RUBRIQUES,
        ]);
    }
}
