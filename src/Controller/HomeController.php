<?php

namespace App\Controller;

use App\Repository\EvenementRepository;
use App\Repository\RepresentationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        EvenementRepository $evenementRepository,
        RepresentationRepository $representationRepository,
    ): Response {
        return $this->render('home/index.html.twig', [
            'evenements' => $evenementRepository->findActifsAvecRepresentations(),
            'representations' => $representationRepository->findProchaines(),
        ]);
    }
}
