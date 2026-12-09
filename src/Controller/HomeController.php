<?php

namespace App\Controller;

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

        return $this->render('page/home.html.twig', [
            'plantes' => $data['data'] ?? [],
        ]);
    }
}