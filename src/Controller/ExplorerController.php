<?php

namespace App\Controller;

use App\Entity\PlanteUtilisateur;
use App\Form\PlanteUtilisateurType;
use App\Service\TrefleClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ExplorerController extends AbstractController
{
    #[Route('/explorer', name: 'app_explorer', methods: ['GET'])]
    public function index(
        Request $request,
        TrefleClient $trefleClient,
        FormFactoryInterface $formFactory,
    ): Response {
        $query = trim((string) $request->query->get('q', ''));
        $plantes = '' === $query ? [] : $trefleClient->searchSpecies($query);
        $addForms = [];

        if ($this->isGranted('ROLE_USER')) {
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
        }

        return $this->render('page/explorer.html.twig', [
            'plantes' => $plantes,
            'addForms' => $addForms,
            'query' => $query,
        ]);
    }
}
