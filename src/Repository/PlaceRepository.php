<?php

namespace App\Repository;

use App\Entity\Place;
use App\Entity\Representation;
use App\Entity\Zone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Place>
 */
class PlaceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Place::class);
    }

    /**
     * Verrouille et retourne les places demandées dans une transaction Doctrine (SELECT ... FOR UPDATE).
     *
     * @param int[] $placeIds
     * @return Place[]
     */
    public function findAndLockByIds(array $placeIds): array
    {
        if ($placeIds === []) {
            return [];
        }

        // Tri des IDs pour prévenir les interblocages entre transactions concurrentes
        sort($placeIds);

        return $this->createQueryBuilder('p')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', $placeIds)
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();
    }

    /**
     * Retourne N places libres dans une zone donnée (utile pour une zone debout non numérotée).
     *
     * @return Place[]
     */
    public function findFreePlacesInZoneForRepresentation(
        Zone $zone,
        Representation $representation,
        int $limit
    ): array {
        return $this->createQueryBuilder('p')
            ->leftJoin(
                'App\Entity\Billet',
                'b',
                'WITH',
                'b.place = p AND b.representation = :rep AND b.verrouActif = true'
            )
            ->andWhere('p.zone = :zone')
            ->andWhere('b.id IS NULL')
            ->setParameter('zone', $zone)
            ->setParameter('rep', $representation)
            ->orderBy('p.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();
    }
}
