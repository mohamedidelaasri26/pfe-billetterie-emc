<?php

namespace App\Repository;

use App\Entity\Representation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Representation>
 */
class RepresentationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Representation::class);
    }

    /** @return Representation[] */
    public function findProchaines(): array
    {
        return $this->createQueryBuilder('r')
            ->join('r.evenement', 'e')
            ->addSelect('e')
            ->andWhere('e.actif = true')
            ->orderBy('r.dateHeure', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
