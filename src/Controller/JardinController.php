<?php

namespace App\Controller;

use App\Entity\Plante;
use App\Entity\PlanteUtilisateur;
use App\Repository\PlanteUtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[IsGranted('ROLE_USER')]
final class JardinController extends AbstractController
{
    #[Route('/jardin', name: 'app_jardin')]
    public function index(
        PlanteUtilisateurRepository $repository
    ): Response {
        $plantes = $repository->findBy([
            'utilisateur' => $this->getUser()
        ]);

        return $this->render('page/profile.html.twig', [
            'plantes' => $plantes
        ]);
    }

    #[Route('/jardin/plante/{id}', name: 'app_detail_plante')]
    public function detailPlante(
        int $id,
        PlanteUtilisateurRepository $repository,
        HttpClientInterface $client,
        #[Autowire(env: 'KEY')] string $token
    ): Response {

        // Récupérer la plante du jardin
        $planteUtilisateur = $repository->find($id);

        if (!$planteUtilisateur ||
            $planteUtilisateur->getUtilisateur() !== $this->getUser()) {
            throw $this->createNotFoundException();
        }

        // Identifiant de la plante dans Trefle
        $idAPI = $planteUtilisateur->getPlante()->getIdAPI();

        $details = [];

        if ($idAPI !== null) {
            // Récupérer les informations complètes
            $response = $client->request(
                'GET',
                "https://trefle.io/api/v1/species/$idAPI",
                [
                    'query' => ['token' => $token]
                ]
            );

            $details = $response->toArray()['data'];
        }

        return $this->render('page/detailPlante.html.twig', [
            'planteUtilisateur' => $planteUtilisateur,
            'details' => $details
        ]);
    }


    #[Route('/addplante/{id}', name: 'app_addplante', methods: ['POST'])]
    public function addPlante(
        int $id,
        Request $request,
        EntityManagerInterface $em,
        HttpClientInterface $client,
        #[Autowire(env: 'KEY')] string $token
    ): Response {

        // Vérifier le formulaire
        if (!$this->isCsrfTokenValid(
            'add_plante_' . $id,
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException();
        }

        // Récupérer le surnom
        $surnom = $request->request->get('surnom');

        // Récupérer la photo
        $photo = $request->files->get('photo');

        // Chercher la plante dans MySQL
        $plante = $em->getRepository(Plante::class)->findOneBy([
            'idAPI' => $id
        ]);

        if (!$plante) {

            // Récupérer depuis Trefle
            $response = $client->request(
                'GET',
                "https://trefle.io/api/v1/species/$id",
                [
                    'query' => ['token' => $token]
                ]
            );

            $data = $response->toArray()['data'];

            $plante = new Plante();

            $plante->setIdAPI($id);
            $plante->setNom(
                $data['common_name'] ?: $data['scientific_name']
            );
            $plante->setEspece($data['scientific_name']);
            $plante->setDescription('Aucune description disponible');
            $plante->setBesoinsArrosage('Non renseigné');
            $plante->setBesoinsLumiere('Non renseigné');
            $plante->setUrlImage($data['image_url'] ?? '');

            $em->persist($plante);
        }

        // Enregistrer la photo
        if (!$photo || !$photo->isValid()) {
            throw new \InvalidArgumentException('Photo manquante.');
        }

        $types = ['image/jpeg', 'image/png', 'image/webp'];

        if (!in_array($photo->getMimeType(), $types, true)
            || $photo->getSize() > 5 * 1024 * 1024) {
            throw new \InvalidArgumentException('Photo invalide.');
        }

        $nomPhoto = uniqid() . '.' . $photo->guessExtension();

        $photo->move(
            $this->getParameter('kernel.project_dir') . '/public/uploads/plantes',
            $nomPhoto
        );

        // Ajouter au jardin
        $planteUtilisateur = new PlanteUtilisateur();

        $planteUtilisateur->setUtilisateur($this->getUser());
        $planteUtilisateur->setPlante($plante);
        $planteUtilisateur->setSurnom(trim((string) $surnom));
        $planteUtilisateur->setPhotoPersonnelle(
            '/uploads/plantes/' . $nomPhoto
        );
        $planteUtilisateur->setDateAjout(new \DateTime());

        $em->persist($planteUtilisateur);
        $em->flush();

        return $this->redirectToRoute('app_jardin');
    }

    #[Route('/delete_plante/{id}', name: 'app_supprimer_plante', methods: ['POST'])]
    public function deletePlante(
        int $id,
        Request $request,
        PlanteUtilisateurRepository $repository,
        EntityManagerInterface $em
    ): Response {

        // Récupérer la plante du jardin
        $plante = $repository->find($id);

        // Vérifier que la plante appartient à l'utilisateur
        if (!$plante || $plante->getUtilisateur() !== $this->getUser()) {
            throw $this->createNotFoundException();
        }

        // Vérifier le token CSRF
        if (!$this->isCsrfTokenValid(
            'supprimer_plante_' . $id,
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException();
        }

        // Supprimer la plante du jardin
        $em->remove($plante);
        $em->flush();

        return $this->redirectToRoute('app_jardin');
    }

    #[Route('/plante/{id}', name: 'app_detail_trefle', methods: ['GET'])]
    public function detailTrefle(
        int $id,
        HttpClientInterface $client,
        #[Autowire(env: 'KEY')] string $token
    ): Response {
        $response = $client->request(
            'GET',
            "https://trefle.io/api/v1/species/$id",
            [
                'query' => ['token' => $token]
            ]
        );

        if ($response->getStatusCode() !== 200) {
            throw $this->createNotFoundException(
                'Plante introuvable sur Trefle.'
            );
        }

        $details = $response->toArray()['data'];

        return $this->render('page/detailTrefle.html.twig', [
            'details' => $details
        ]);
    }

    #[Route('/jardin/planteJardin/{id}', name: 'app_detail_plante_jardin', methods: ['GET'])]
    public function detailPlanteJardin(
        PlanteUtilisateur $planteUtilisateur
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if ($planteUtilisateur->getUtilisateur() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('page/detailPlanteJardin.html.twig', [
            'planteUtilisateur' => $planteUtilisateur,
        ]);
    }

    #[Route('/jardin/update/planteJardin/{id}', name: 'app_update_plante_jardin', methods: ['POST'])]
public function updatePlanteJardin(
    PlanteUtilisateur $planteUtilisateur,
    Request $request,
    EntityManagerInterface $em
): Response {

    // Vérifier que la plante appartient à l'utilisateur
    if ($planteUtilisateur->getUtilisateur() !== $this->getUser()) {
        throw $this->createAccessDeniedException();
    }

    // Vérifier le token CSRF
    if (!$this->isCsrfTokenValid(
        'update_plante_' . $planteUtilisateur->getId(),
        $request->request->get('_token')
    )) {
        throw $this->createAccessDeniedException();
    }

    // Récupérer les informations du formulaire
    $surnom = $request->request->get('surnom');
    $notesPersonnelles = $request->request->get('notesPersonnelles');
    $photo = $request->files->get('photo');
    $arrosage = $request->request->get('frequenceArrosage');
    $exposition = $request->request->get('exposition');
    $dateDernierArrosage = $request->request->get('dateDernierArrosage');
    $uniteArrosage = $request->request->get('uniteArrosage');

    // Modifier les informations personnelles
    $planteUtilisateur->setSurnom(trim((string) $surnom));
    $planteUtilisateur->setNotesPersonnelles(
        trim((string) $notesPersonnelles)
    );
    $planteUtilisateur->setFrequenceArrosage($arrosage);
    $planteUtilisateur->setExposition(trim((string) $exposition));
    $planteUtilisateur->setDateDernierArrosage(
        $dateDernierArrosage ? new \DateTimeImmutable($dateDernierArrosage) : null
    );
    $planteUtilisateur->setUniteArrosage(trim((string) $uniteArrosage));

    // Modifier la photo uniquement si une nouvelle est fournie
    if ($photo !== null) {

        $types = ['image/jpeg', 'image/png', 'image/webp'];

        if (
            !$photo->isValid()
            || !in_array($photo->getMimeType(), $types, true)
            || $photo->getSize() > 5 * 1024 * 1024
        ) {
            throw new \InvalidArgumentException('Photo invalide.');
        }

        $nomPhoto = uniqid() . '.' . $photo->guessExtension();

        $photo->move(
            $this->getParameter('kernel.project_dir') . '/public/uploads/plantes',
            $nomPhoto
        );

        $planteUtilisateur->setPhotoPersonnelle(
            '/uploads/plantes/' . $nomPhoto
        );
    }

    // Enregistrer les modifications
    $em->flush();

    $this->addFlash('success', 'Votre plante a bien été modifiée.');

    return $this->redirectToRoute('app_detail_plante_jardin', [
        'id' => $planteUtilisateur->getId()
    ]);
}

}
