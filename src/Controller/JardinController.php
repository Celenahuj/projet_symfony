<?php

namespace App\Controller;

use App\Entity\Plante;
use App\Entity\PlanteUtilisateur;
use App\Entity\User;
use App\Repository\PlanteUtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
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
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Validator\ValidatorInterface;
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
    ): Response {
        $planteUtilisateur = $repository->find($id);

        if (!$planteUtilisateur || $planteUtilisateur->getUtilisateur() !== $this->getUser()) {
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
        ValidatorInterface $validator,
        #[Autowire(env: 'KEY')] string $token
    ): Response {
        if (!$this->isCsrfTokenValid(
            'add_plante_' . $id,
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException();
        }

        if ($id < 1) {
            throw new BadRequestHttpException('Identifiant de plante invalide.');
        }

        $surnom = $request->request->get('surnom');
        if (!is_string($surnom) || trim($surnom) === '' || strlen(trim($surnom)) > 255) {
            throw new BadRequestHttpException('Le surnom doit contenir entre 1 et 255 caractères.');
        }

        $photo = $this->validatePhoto($request->files->get('photo'), $validator);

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

        $planteUtilisateur = new PlanteUtilisateur();

        $utilisateur = $this->getUser();
        if (!$utilisateur instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $utilisateur->addPlanteUtilisateur($planteUtilisateur);
        $plante->addPlanteUtilisateur($planteUtilisateur);
        $planteUtilisateur->setSurnom(trim((string) $surnom));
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

        if (!$plante || $plante->getUtilisateur() !== $this->getUser()) {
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

    #[Route('/jardin/plante/{id}/photo', name: 'app_photo_plante_jardin', methods: ['GET'])]
    public function photoPlanteJardin(PlanteUtilisateur $planteUtilisateur): Response
    {
        if ($planteUtilisateur->getUtilisateur() !== $this->getUser()) {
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
        ValidatorInterface $validator
    ): Response {
        if ($planteUtilisateur->getUtilisateur() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid(
            'update_plante_' . $planteUtilisateur->getId(),
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException();
        }

        $surnom = $request->request->get('surnom');
        $notesPersonnelles = $request->request->get('notesPersonnelles');
        $arrosage = $request->request->get('frequenceArrosage');
        $uniteArrosage = $request->request->get('uniteArrosage');
        $exposition = $request->request->get('exposition');
        $dateDernierArrosage = $request->request->get('dateDernierArrosage');

        if (!is_string($surnom) || trim($surnom) === '' || strlen(trim($surnom)) > 255) {
            throw new BadRequestHttpException('Le surnom doit contenir entre 1 et 255 caractères.');
        }
        if (!is_string($notesPersonnelles) || strlen($notesPersonnelles) > 10000) {
            throw new BadRequestHttpException('Les notes sont invalides ou trop longues.');
        }

        $frequence = null;
        if ($arrosage !== null && $arrosage !== '') {
            if (!is_string($arrosage) || !ctype_digit($arrosage)) {
                throw new BadRequestHttpException('La fréquence d’arrosage doit être un nombre entier.');
            }

            $frequence = (int) $arrosage;
            if ($frequence < 1 || $frequence > 365) {
                throw new BadRequestHttpException('La fréquence d’arrosage doit être comprise entre 1 et 365.');
            }
        }

        $unitesAutorisees = ['heure', 'jour', 'semaine', 'mois'];
        if (!is_string($uniteArrosage)) {
            throw new BadRequestHttpException('L’unité d’arrosage est invalide.');
        }
        $uniteArrosage = $uniteArrosage === '' ? null : $uniteArrosage;
        if (($frequence === null) !== ($uniteArrosage === null)
            || ($uniteArrosage !== null && !in_array($uniteArrosage, $unitesAutorisees, true))) {
            throw new BadRequestHttpException('La fréquence et son unité doivent être renseignées ensemble.');
        }

        $expositionsAutorisees = ['Plein soleil', 'Lumière indirecte', 'Mi-ombre', 'Ombre'];
        if (!is_string($exposition)) {
            throw new BadRequestHttpException('L’exposition est invalide.');
        }
        $exposition = $exposition === '' ? null : $exposition;
        if ($exposition !== null && !in_array($exposition, $expositionsAutorisees, true)) {
            throw new BadRequestHttpException('L’exposition choisie est invalide.');
        }

        $dateArrosage = null;
        if ($dateDernierArrosage !== null && $dateDernierArrosage !== '') {
            if (!is_string($dateDernierArrosage)) {
                throw new BadRequestHttpException('La date du dernier arrosage est invalide.');
            }

            $dateArrosage = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateDernierArrosage);
            $dateErrors = \DateTimeImmutable::getLastErrors();
            if ($dateArrosage === false
                || (is_array($dateErrors) && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
                || $dateArrosage > new \DateTimeImmutable('today')) {
                throw new BadRequestHttpException('La date du dernier arrosage est invalide.');
            }
        }

        $photo = $request->files->get('photo');
        $photo = $photo === null ? null : $this->validatePhoto($photo, $validator);

        $anciennePhoto = $planteUtilisateur->getPhotoPersonnelle();
        if ($photo !== null) {
            $planteUtilisateur->setPhotoPersonnelle($this->storePhoto($photo));
        }
        $planteUtilisateur->setSurnom(trim($surnom));
        $planteUtilisateur->setNotesPersonnelles(trim($notesPersonnelles) ?: null);
        $planteUtilisateur->setFrequenceArrosage($frequence);
        $planteUtilisateur->setUniteArrosage($uniteArrosage);
        $planteUtilisateur->setExposition($exposition);
        $planteUtilisateur->setDateDernierArrosage($dateArrosage);

        $em->flush();

        if ($photo !== null) {
            $this->removeStoredPhoto($anciennePhoto);
        }

        $this->addFlash('success', 'Votre plante a bien été modifiée.');

        return $this->redirectToRoute('app_detail_plante_jardin', [
            'id' => $planteUtilisateur->getId()
        ]);
    }

    private function validatePhoto(mixed $photo, ValidatorInterface $validator): UploadedFile
    {
        if (!$photo instanceof UploadedFile || !$photo->isValid()) {
            throw new BadRequestHttpException('Une photo valide est obligatoire.');
        }

        $violations = $validator->validate($photo, new Image(
            maxSize: '5M',
            mimeTypes: ['image/jpeg', 'image/png', 'image/webp']
        ));
        if (count($violations) > 0) {
            throw new BadRequestHttpException($violations[0]->getMessage());
        }

        return $photo;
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
