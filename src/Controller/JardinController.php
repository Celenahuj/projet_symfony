<?php

namespace App\Controller;

use App\Entity\PlanteUtilisateur;
use App\Entity\User;
use App\Form\PlanteUtilisateurType;
use App\Repository\PlanteUtilisateurRepository;
use App\Service\PlanteCatalog;
use App\Service\PlantPhotoStorage;
use App\Service\TrefleClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class JardinController extends AbstractController
{
    #[IsGranted('ROLE_USER')]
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

    #[IsGranted('ROLE_USER')]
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

    #[IsGranted('ROLE_USER')]
    #[Route('/addplante/{id}', name: 'app_addplante', methods: ['POST'])]
    public function addPlante(
        int $id,
        Request $request,
        EntityManagerInterface $em,
        TrefleClient $trefleClient,
        PlanteCatalog $planteCatalog,
        PlantPhotoStorage $photoStorage,
        FormFactoryInterface $formFactory,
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
            $details = $trefleClient->getSpecies($id);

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

        $plante = $planteCatalog->findOrImportFromTrefle($id);

        $nomPhoto = $photoStorage->store($photo);

        $utilisateur = $this->getUser();
        if (!$utilisateur instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $utilisateur->addPlanteUtilisateur($planteUtilisateur);
        $planteUtilisateur->setPlante($plante);
        $planteUtilisateur->setSurnom(trim((string) $planteUtilisateur->getSurnom()));
        $planteUtilisateur->setPhotoPersonnelle($nomPhoto);
        $planteUtilisateur->setDateAjout(new \DateTime());

        $em->persist($planteUtilisateur);
        $em->flush();

        return $this->redirectToRoute('app_jardin');
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/delete_plante/{id}', name: 'app_supprimer_plante', methods: ['POST'])]
    public function deletePlante(
        int $id,
        Request $request,
        PlanteUtilisateurRepository $repository,
        EntityManagerInterface $em,
        PlantPhotoStorage $photoStorage,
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
        $photoStorage->remove($photoPersonnelle);

        return $this->redirectToRoute('app_jardin');
    }

    #[Route('/plante/{id}', name: 'app_detail_trefle', methods: ['GET'])]
    public function detailTrefle(
        int $id,
        TrefleClient $trefleClient,
        FormFactoryInterface $formFactory,
    ): Response {
        if ($id < 1) {
            throw new BadRequestHttpException('Identifiant de plante invalide.');
        }

        $details = $trefleClient->getSpecies($id);

        $addForm = null;
        if ($this->isGranted('ROLE_USER')) {
            $formName = 'add_plante_' . $id;
            $addForm = $formFactory->createNamed(
                $formName,
                PlanteUtilisateurType::class,
                new PlanteUtilisateur(),
                [
                    'for_add' => true,
                    'csrf_token_id' => $formName,
                ]
            )->createView();
        }

        return $this->render('page/detailTrefle.html.twig', [
            'details' => $details,
            'addForm' => $addForm,
        ]);
    }
    #[IsGranted('ROLE_USER')]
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

    #[IsGranted('ROLE_USER')]
    #[Route('/jardin/plante/{id}/photo', name: 'app_photo_plante_jardin', methods: ['GET'])]
    public function photoPlanteJardin(PlanteUtilisateur $planteUtilisateur, PlantPhotoStorage $photoStorage): Response
    {
        if ($planteUtilisateur->getUtilisateur() !== $this->getUser()
            || $planteUtilisateur->getDesactiveLe() !== null) {
            throw $this->createNotFoundException();
        }

        $photoPath = $photoStorage->resolve($planteUtilisateur->getPhotoPersonnelle());
        if ($photoPath === null) {
            throw $this->createNotFoundException('Photo introuvable.');
        }

        $response = $this->file($photoPath, null, ResponseHeaderBag::DISPOSITION_INLINE);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    #[IsGranted('ROLE_USER')]
    #[Route('/jardin/update/planteJardin/{id}', name: 'app_update_plante_jardin', methods: ['POST'])]
    public function updatePlanteJardin(
        PlanteUtilisateur $planteUtilisateur,
        Request $request,
        EntityManagerInterface $em,
        FormFactoryInterface $formFactory,
        PlantPhotoStorage $photoStorage,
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
            $planteUtilisateur->setPhotoPersonnelle($photoStorage->store($photo));
        }

        $em->flush();

        if ($photo instanceof UploadedFile) {
            $photoStorage->remove($anciennePhoto);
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

}
