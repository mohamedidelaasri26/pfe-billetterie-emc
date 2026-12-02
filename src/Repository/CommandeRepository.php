<?php

namespace App\Repository;

use App\Entity\Commande;
use App\Entity\Representation;
use App\Entity\Utilisateur;
use App\Enum\StatutCommande;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commande>
 */
class CommandeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }

    /** @return Commande[] */
    public function findExpirees(\DateTimeImmutable $maintenant): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.billets', 'b')
            ->addSelect('b')
            ->andWhere('c.statut = :statut')
            ->andWhere('c.expiresAt IS NOT NULL')
            ->andWhere('c.expiresAt <= :now')
            ->setParameter('statut', StatutCommande::EN_ATTENTE)
            ->setParameter('now', $maintenant)
            ->getQuery()
            ->getResult();
    }

    /** @return Commande[] */
    public function findParClient(Utilisateur $client): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.billets', 'b')
            ->addSelect('b')
            ->andWhere('c.client = :client')
            ->setParameter('client', $client)
            ->orderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return Commande[] */
    public function findActivesPourRepresentation(Representation $representation): array
    {
        return $this->createQueryBuilder('c')
            ->innerJoin('c.billets', 'b')
            ->andWhere('b.representation = :rep')
            ->andWhere('c.statut IN (:statuts)')
            ->setParameter('rep', $representation)
            ->setParameter('statuts', [StatutCommande::EN_ATTENTE, StatutCommande::PAYEE])
            ->distinct()
            ->getQuery()
            ->getResult();
    }
}
