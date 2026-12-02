<?php

namespace App\Repository;

use App\Entity\Billet;
use App\Entity\Representation;
use App\Enum\StatutBillet;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Billet>
 */
class BilletRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Billet::class);
    }

    /**
     * Retourne les IDs des places actuellement verrouillées (réservées ou vendues) pour une représentation.
     *
     * @return array<int, StatutBillet> indexé par place_id
     */
    public function findStatutsPlacesOccupees(Representation $representation): array
    {
        $rows = $this->createQueryBuilder('b')
            ->select('IDENTITY(b.place) AS placeId, b.statut AS statut')
            ->andWhere('b.representation = :rep')
            ->andWhere('b.verrouActif = true')
            ->setParameter('rep', $representation)
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $statut = $row['statut'] instanceof StatutBillet
                ? $row['statut']
                : StatutBillet::from($row['statut']);
            $map[(int) $row['placeId']] = $statut;
        }

        return $map;
    }

    /**
     * Vérifie si l'une des places demandées est déjà occupée sur la représentation.
     *
     * @param int[] $placeIds
     * @return int[]
     */
    public function findPlaceIdsDejaOccupees(Representation $representation, array $placeIds): array
    {
        if ($placeIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('b')
            ->select('IDENTITY(b.place) AS placeId')
            ->andWhere('b.representation = :rep')
            ->andWhere('b.place IN (:places)')
            ->andWhere('b.verrouActif = true')
            ->setParameter('rep', $representation)
            ->setParameter('places', $placeIds)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map('intval', $rows);
    }

    public function countActifsParRepresentation(Representation $representation): int
    {
        return (int) $this->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->andWhere('b.representation = :rep')
            ->andWhere('b.verrouActif = true')
            ->setParameter('rep', $representation)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Statistiques de remplissage par zone pour une représentation.
     *
     * @return array<int, array{zoneId: int, zoneNom: string, code: string, capacite: int, occupes: int, vendus: int, reserves: int}>
     */
    public function getRemplissageParZone(Representation $representation): array
    {
        $conn = $this->getEntityManager()->getConnection();
        $sql = <<<'SQL'
            SELECT
                z.id AS zoneId,
                z.nom AS zoneNom,
                z.code AS code,
                z.capacite AS capacite,
                COUNT(b.id) AS occupes,
                SUM(CASE WHEN b.statut IN ('VALIDE', 'UTILISE') THEN 1 ELSE 0 END) AS vendus,
                SUM(CASE WHEN b.statut = 'RESERVE' THEN 1 ELSE 0 END) AS reserves
            FROM zone z
            LEFT JOIN place p ON p.zone_id = z.id
            LEFT JOIN billet b ON b.place_id = p.id AND b.representation_id = :repId AND b.verrou_actif = 1
            WHERE z.configuration_id = :configId
            GROUP BY z.id, z.nom, z.code, z.capacite
            ORDER BY z.id ASC
        SQL;

        $rows = $conn->fetchAllAssociative($sql, [
            'repId' => $representation->getId(),
            'configId' => $representation->getConfigurationSalle()?->getId(),
        ]);

        return array_map(static fn (array $r): array => [
            'zoneId' => (int) $r['zoneId'],
            'zoneNom' => $r['zoneNom'],
            'code' => $r['code'],
            'capacite' => (int) $r['capacite'],
            'occupes' => (int) $r['occupes'],
            'vendus' => (int) ($r['vendus'] ?? 0),
            'reserves' => (int) ($r['reserves'] ?? 0),
        ], $rows);
    }

    /**
     * Recettes encaissées (billets VALIDE ou UTILISE) agrégées par tarif.
     *
     * @return array<int, array{tarifCode: string, tarifLibelle: string, nbBillets: int, totalCentimes: int}>
     */
    public function getRecettesParTarif(): array
    {
        $rows = $this->createQueryBuilder('b')
            ->select('t.code AS tarifCode, t.libelle AS tarifLibelle, COUNT(b.id) AS nbBillets, COALESCE(SUM(b.prixUnitaire), 0) AS totalCentimes')
            ->join('b.tarif', 't')
            ->andWhere('b.statut IN (:statuts)')
            ->setParameter('statuts', [StatutBillet::VALIDE, StatutBillet::UTILISE])
            ->groupBy('t.id, t.code, t.libelle')
            ->orderBy('totalCentimes', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r): array => [
            'tarifCode' => $r['tarifCode'],
            'tarifLibelle' => $r['tarifLibelle'],
            'nbBillets' => (int) $r['nbBillets'],
            'totalCentimes' => (int) $r['totalCentimes'],
        ], $rows);
    }
}
