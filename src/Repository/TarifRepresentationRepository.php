<?php

namespace App\Repository;

use App\Entity\Representation;
use App\Entity\Tarif;
use App\Entity\TarifRepresentation;
use App\Entity\Zone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TarifRepresentation>
 */
class TarifRepresentationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TarifRepresentation::class);
    }

    public function findOneByTriple(Representation $representation, Zone $zone, Tarif $tarif): ?TarifRepresentation
    {
        return $this->findOneBy([
            'representation' => $representation,
            'zone' => $zone,
            'tarif' => $tarif,
        ]);
    }
}
