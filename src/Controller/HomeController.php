<?php

namespace App\Controller;

use App\Entity\PlanteUtilisateur;
use App\Form\PlanteUtilisateurType;
use App\Repository\PlanteRepository;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home_root')]
    public function root(): Response
    {
        return $this->redirectToRoute('app_home');
    }

    #[Route('/home', name: 'app_home')]
    public function index(
        Request $request,
        PlanteRepository $planteRepository,
        FormFactoryInterface $formFactory,
    ): Response {
        $query = trim((string) $request->query->get('q', ''));
        $plantes = $planteRepository->searchCatalog($query);
        $addForms = [];

        foreach ($plantes as $plante) {
            $id = $plante->getIdAPI();
            if (!$this->isGranted('ROLE_USER') || null === $id || $id < 1) {
                continue;
            }

            $formName = 'add_plante_' . $id;
            $addForms[$id] = $formFactory->createNamed(
                $formName,
                PlanteUtilisateurType::class,
                new PlanteUtilisateur(),
                [
                    'for_add' => true,
                    'csrf_token_id' => $formName,
                ]
            )->createView();
        }

        return $this->render('page/home.html.twig', [
            'plantes' => $plantes,
            'addForms' => $addForms,
            'query' => $query,
        ]);
    }
}