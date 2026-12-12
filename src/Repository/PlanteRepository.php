<?php

namespace App\Repository;

use App\Entity\Plante;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Plante>
 */
class PlanteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Plante::class);
    }

    /**
     * @return list<Plante>
     */
    public function searchCatalog(string $query, int $limit = 60): array
    {
        $queryBuilder = $this->createQueryBuilder('plante')
            ->andWhere('plante.idAPI IS NOT NULL')
            ->orderBy('plante.nom', 'ASC')
            ->setMaxResults($limit);

        if ('' !== $query) {
            $queryBuilder
                ->andWhere('LOWER(plante.nom) LIKE LOWER(:query) OR LOWER(plante.espece) LIKE LOWER(:query)')
                ->setParameter('query', '%' . $query . '%');
        }

        return $queryBuilder->getQuery()->getResult();
    }
}
