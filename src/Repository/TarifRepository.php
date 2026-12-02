<?php

namespace App\Repository;

use App\Entity\Tarif;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Tarif>
 */
class TarifRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tarif::class);
    }

    /** @return Tarif[] */
    public function findActifs(): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.actif = true')
            ->orderBy('t.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
