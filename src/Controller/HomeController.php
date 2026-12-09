<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class HomeController extends AbstractController
{
    #[Route('/home', name: 'app_home')]
    public function index(HttpClientInterface $client): Response
    {
        $response = $client->request('GET', 'https://trefle.io/api/v1/species/search', [
            'query' => [
                'q' => 'Quercus',
                'limit' => 20,
                'token' => $_ENV['KEY'],
            ],
        ]);

        $data = $response->toArray();

        return $this->render('page/home.html.twig', [
            'plantes' => $data['data'] ?? [],
        ]);
    }
}