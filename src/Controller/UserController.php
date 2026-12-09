<?php

namespace App\Controller;

use App\Repository\PlanteUtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class UserController extends AbstractController
{
    #[Route('/profile', name: 'app_profile')]
    #[IsGranted('ROLE_USER')]
    public function index(
        PlanteUtilisateurRepository $repository
    ): Response {
        $plantes = $repository->findBy([
            'utilisateur' => $this->getUser(),
            'desactive_le' => null,
        ]);

        return $this->render('page/profile.html.twig', [
            'plantes' => $plantes
        ]);
    }
}
