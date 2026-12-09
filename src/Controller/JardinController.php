<?php

namespace App\Controller;

use App\Entity\Plante;
use App\Entity\PlanteUtilisateur;
use App\Entity\User;
use App\Form\PlanteUtilisateurType;
use App\Repository\PlanteUtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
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
            'utilisateur' => $this->getUser(),
            'desactive_le' => null,
        ]);

        return $this->render('page/profile.html.twig', [
            'plantes' => $plantes
        ]);
    }

    #[Route('/jardin/plante/{id}', name: 'app_detail_plante')]
    public function detailPlante(
        int $id,
        PlanteUtilisateurRepository $repository,
    ): Response {
        $planteUtilisateur = $repository->find($id);

        if (!$planteUtilisateur
            || $planteUtilisateur->getUtilisateur() !== $this->getUser()
            || $planteUtilisateur->getDesactiveLe() !== null) {
            throw $this->createNotFoundException();
        }

        return $this->redirectToRoute('app_detail_plante_jardin', [
            'id' => $planteUtilisateur->getId(),
        ]);
    }

    #[Route('/addplante/{id}', name: 'app_addplante', methods: ['POST'])]
    public function addPlante(
        int $id,
        Request $request,
        EntityManagerInterface $em,
        HttpClientInterface $client,
        FormFactoryInterface $formFactory,
        #[Autowire(env: 'KEY')] string $token
    ): Response {
        if ($id < 1) {
            throw new BadRequestHttpException('Identifiant de plante invalide.');
        }

        $formName = 'add_plante_' . $id;
        $planteUtilisateur = new PlanteUtilisateur();
        $form = $formFactory->createNamed(
            $formName,
            PlanteUtilisateurType::class,
            $planteUtilisateur,
            [
                'for_add' => true,
                'csrf_token_id' => $formName,
            ]
        );
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $detailsResponse = $client->request(
                'GET',
                "https://trefle.io/api/v1/species/$id",
                ['query' => ['token' => $token]]
            );
            if ($detailsResponse->getStatusCode() !== Response::HTTP_OK) {
                throw new HttpException(Response::HTTP_BAD_GATEWAY, 'Le service de plantes est indisponible.');
            }

            $details = $detailsResponse->toArray()['data'] ?? null;
            if (!\is_array($details)) {
                throw new HttpException(Response::HTTP_BAD_GATEWAY, 'Le service de plantes a renvoyé une réponse invalide.');
            }

            return $this->render(
                'page/detailTrefle.html.twig',
                [
                    'details' => $details,
                    'addForm' => $form->createView(),
                ],
                new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY)
            );
        }

        $photo = $form->get('photo')->getData();
        if (!$photo instanceof UploadedFile) {
            throw new BadRequestHttpException('Une photo valide est obligatoire.');
        }

        $plante = $em->getRepository(Plante::class)->findOneBy([
            'idAPI' => $id
        ]);

        if (!$plante) {
            $response = $client->request(
                'GET',
                "https://trefle.io/api/v1/species/$id",
                [
                    'query' => ['token' => $token]
                ]
            );

            if ($response->getStatusCode() !== Response::HTTP_OK) {
                throw new HttpException(Response::HTTP_BAD_GATEWAY, 'Le service de plantes est indisponible.');
            }

            $data = $response->toArray()['data'] ?? null;
            if (!is_array($data)
                || !is_string($data['scientific_name'] ?? null)
                || $data['scientific_name'] === '') {
                throw new HttpException(Response::HTTP_BAD_GATEWAY, 'Le service de plantes a renvoyé une réponse invalide.');
            }

            $plante = new Plante();

            $plante->setIdAPI($id);
            $commonName = $data['common_name'] ?? null;
            $plante->setNom(is_string($commonName) && $commonName !== '' ? $commonName : $data['scientific_name']);
            $plante->setEspece($data['scientific_name']);
            $plante->setDescription('Aucune description disponible');
            $plante->setBesoinsArrosage('Non renseigné');
            $plante->setBesoinsLumiere('Non renseigné');
            $imageUrl = $data['image_url'] ?? null;
            $plante->setUrlImage(is_string($imageUrl) ? $imageUrl : '');

            $em->persist($plante);
        }

        $nomPhoto = $this->storePhoto($photo);

        $utilisateur = $this->getUser();
        if (!$utilisateur instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $utilisateur->addPlanteUtilisateur($planteUtilisateur);
        $plante->addPlanteUtilisateur($planteUtilisateur);
        $planteUtilisateur->setSurnom(trim((string) $planteUtilisateur->getSurnom()));
        $planteUtilisateur->setPhotoPersonnelle($nomPhoto);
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

        $plante = $repository->find($id);

        if (!$plante
            || $plante->getUtilisateur() !== $this->getUser()
            || $plante->getDesactiveLe() !== null) {
            throw $this->createNotFoundException();
        }

        if (!$this->isCsrfTokenValid(
            'supprimer_plante_' . $id,
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException();
        }

        $photoPersonnelle = $plante->getPhotoPersonnelle();
        $em->remove($plante);
        $em->flush();
        $this->removeStoredPhoto($photoPersonnelle);

        return $this->redirectToRoute('app_jardin');
    }

    #[Route('/plante/{id}', name: 'app_detail_trefle', methods: ['GET'])]
    public function detailTrefle(
        int $id,
        HttpClientInterface $client,
        FormFactoryInterface $formFactory,
        #[Autowire(env: 'KEY')] string $token
    ): Response {
        if ($id < 1) {
            throw new BadRequestHttpException('Identifiant de plante invalide.');
        }

        $response = $client->request(
            'GET',
            "https://trefle.io/api/v1/species/$id",
            [
                'query' => ['token' => $token]
            ]
        );

        if ($response->getStatusCode() !== Response::HTTP_OK) {
            throw $this->createNotFoundException(
                'Plante introuvable sur Trefle.'
            );
        }

        $details = $response->toArray()['data'] ?? null;
        if (!is_array($details)) {
            throw new HttpException(Response::HTTP_BAD_GATEWAY, 'Le service de plantes a renvoyé une réponse invalide.');
        }

        $formName = 'add_plante_' . $id;
        $addForm = $formFactory->createNamed(
            $formName,
            PlanteUtilisateurType::class,
            new PlanteUtilisateur(),
            [
                'for_add' => true,
                'csrf_token_id' => $formName,
            ]
        );

        return $this->render('page/detailTrefle.html.twig', [
            'details' => $details,
            'addForm' => $addForm->createView(),
        ]);
    }
    #[Route('/jardin/planteJardin/{id}', name: 'app_detail_plante_jardin', methods: ['GET'])]
    public function detailPlanteJardin(
        PlanteUtilisateur $planteUtilisateur,
        FormFactoryInterface $formFactory,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_USER');

        if ($planteUtilisateur->getUtilisateur() !== $this->getUser()
            || $planteUtilisateur->getDesactiveLe() !== null) {
            throw $this->createAccessDeniedException();
        }

        $updateForm = $this->createUpdateForm($planteUtilisateur, $formFactory);

        return $this->render('page/detailPlanteJardin.html.twig', [
            'planteUtilisateur' => $planteUtilisateur,
            'updateForm' => $updateForm->createView(),
        ]);
    }

    #[Route('/jardin/plante/{id}/photo', name: 'app_photo_plante_jardin', methods: ['GET'])]
    public function photoPlanteJardin(PlanteUtilisateur $planteUtilisateur): Response
    {
        if ($planteUtilisateur->getUtilisateur() !== $this->getUser()
            || $planteUtilisateur->getDesactiveLe() !== null) {
            throw $this->createNotFoundException();
        }

        $photoPath = $this->resolvePhotoPath($planteUtilisateur->getPhotoPersonnelle());
        if ($photoPath === null) {
            throw $this->createNotFoundException('Photo introuvable.');
        }

        $response = $this->file($photoPath, null, ResponseHeaderBag::DISPOSITION_INLINE);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[Route('/jardin/update/planteJardin/{id}', name: 'app_update_plante_jardin', methods: ['POST'])]
    public function updatePlanteJardin(
        PlanteUtilisateur $planteUtilisateur,
        Request $request,
        EntityManagerInterface $em,
        FormFactoryInterface $formFactory
    ): Response {
        if ($planteUtilisateur->getUtilisateur() !== $this->getUser()
            || $planteUtilisateur->getDesactiveLe() !== null) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createUpdateForm($planteUtilisateur, $formFactory);
        $form->handleRequest($request);

        if ($form->isSubmitted()
            && ($planteUtilisateur->getFrequenceArrosage() === null) !== ($planteUtilisateur->getUniteArrosage() === null)) {
            $form->get('frequenceArrosage')->addError(new FormError('Indiquez à la fois une fréquence et son unité.'));
        }

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render(
                'page/detailPlanteJardin.html.twig',
                [
                    'planteUtilisateur' => $planteUtilisateur,
                    'updateForm' => $form->createView(),
                ],
                new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY)
            );
        }

        $planteUtilisateur->setSurnom(trim((string) $planteUtilisateur->getSurnom()));
        $notesPersonnelles = trim((string) $planteUtilisateur->getNotesPersonnelles());
        $planteUtilisateur->setNotesPersonnelles($notesPersonnelles === '' ? null : $notesPersonnelles);
        $photo = $form->get('photo')->getData();
        if ($photo !== null && !$photo instanceof UploadedFile) {
            throw new BadRequestHttpException('Le fichier envoyé n’est pas une photo valide.');
        }

        $anciennePhoto = $planteUtilisateur->getPhotoPersonnelle();
        if ($photo instanceof UploadedFile) {
            $planteUtilisateur->setPhotoPersonnelle($this->storePhoto($photo));
        }

        $em->flush();

        if ($photo instanceof UploadedFile) {
            $this->removeStoredPhoto($anciennePhoto);
        }

        $this->addFlash('success', 'Votre plante a bien été modifiée.');

        return $this->redirectToRoute('app_detail_plante_jardin', [
            'id' => $planteUtilisateur->getId()
        ]);
    }

    private function createUpdateForm(
        PlanteUtilisateur $planteUtilisateur,
        FormFactoryInterface $formFactory,
    ): FormInterface {
        return $formFactory->create(
            PlanteUtilisateurType::class,
            $planteUtilisateur,
            ['csrf_token_id' => 'update_plante_' . $planteUtilisateur->getId()]
        );
    }

    private function storePhoto(UploadedFile $photo): string
    {
        $directory = $this->getParameter('kernel.project_dir') . '/var/uploads/plantes';
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new \RuntimeException('Impossible de créer le répertoire privé des photos.');
        }

        $extension = match ($photo->getMimeType()) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw new BadRequestHttpException('Format de photo non autorisé.'),
        };
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $photo->move($directory, $filename);

        return $filename;
    }

    private function resolvePhotoPath(?string $photo): ?string
    {
        if ($photo === null) {
            return null;
        }

        $filename = basename($photo);
        if (!preg_match('/\A(?:[a-f0-9]{32}|[a-f0-9]{13})\.(?:jpg|jpeg|png|webp)\z/i', $filename)) {
            return null;
        }

        $privatePath = $this->getParameter('kernel.project_dir') . '/var/uploads/plantes/' . $filename;
        if (is_file($privatePath)) {
            return $privatePath;
        }

        if (str_starts_with($photo, '/uploads/plantes/')) {
            $legacyPath = $this->getParameter('kernel.project_dir') . '/public/uploads/plantes/' . $filename;
            if (is_file($legacyPath)) {
                return $legacyPath;
            }
        }

        return null;
    }

    private function removeStoredPhoto(?string $photo): void
    {
        if ($photo === null || !preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/i', $photo)) {
            return;
        }

        $path = $this->getParameter('kernel.project_dir') . '/var/uploads/plantes/' . $photo;
        if (is_file($path) && !unlink($path)) {
            throw new \RuntimeException('Impossible de supprimer l’ancienne photo privée.');
        }
    }

}
