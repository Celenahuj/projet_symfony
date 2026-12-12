<?php

namespace App\Service;

use App\Entity\Plante;
use App\Repository\PlanteRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class PlanteCatalog
{
    public function __construct(
        private PlanteRepository $planteRepository,
        private TrefleClient $trefleClient,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function findOrImportFromTrefle(int $id): Plante
    {
        if ($id < 1) {
            throw new BadRequestHttpException('Identifiant de plante invalide.');
        }

        $plante = $this->planteRepository->findOneBy(['idAPI' => $id]);
        if ($plante instanceof Plante) {
            return $plante;
        }

        $data = $this->trefleClient->getSpecies($id);
        $scientificName = $data['scientific_name'] ?? null;
        if (!\is_string($scientificName) || '' === $scientificName) {
            throw new HttpException(502, 'Le service de plantes a renvoyé une réponse invalide.');
        }

        $commonName = $data['common_name'] ?? null;
        $imageUrl = $data['image_url'] ?? null;

        $plante = new Plante();
        $plante->setIdAPI($id);
        $plante->setNom(\is_string($commonName) && '' !== $commonName ? $commonName : $scientificName);
        $plante->setEspece($scientificName);
        $plante->setDescription('Aucune description disponible');
        $plante->setBesoinsArrosage('Non renseigné');
        $plante->setBesoinsLumiere('Non renseigné');
        $plante->setUrlImage(\is_string($imageUrl) ? $imageUrl : '');

        $this->entityManager->persist($plante);

        return $plante;
    }
}
