<?php

namespace App\Controller;

use App\Entity\PlanteUtilisateur;
use App\Form\PlanteUtilisateurType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home_root')]
    public function root(): Response
    {
        return $this->redirectToRoute('app_home');
    }

    #[Route('/home', name: 'app_home')]
    public function index(
        HttpClientInterface $client,
        FormFactoryInterface $formFactory,
        #[Autowire(env: 'KEY')] string $token
    ): Response {
        $response = $client->request('GET', 'https://trefle.io/api/v1/species/search', [
            'query' => [
                'q' => 'Quercus',
                'limit' => 30,
                'token' => $token,
            ],
        ]);

        $data = $response->toArray();
        $plantes = $data['data'] ?? [];
        $addForms = [];

        foreach ($plantes as $plante) {
            $id = $plante['id'] ?? null;
            if (!\is_int($id) || $id < 1) {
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
        ]);
    }
}