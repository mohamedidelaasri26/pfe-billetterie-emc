<?php

namespace App\Repository;

use App\Entity\Evenement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Evenement>
 */
class EvenementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Evenement::class);
    }

    /** @return Evenement[] */
    public function findActifsAvecRepresentations(): array
    {
        return $this->createQueryBuilder('e')
            ->leftJoin('e.representations', 'r')
            ->addSelect('r')
            ->andWhere('e.actif = true')
            ->orderBy('r.dateHeure', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
