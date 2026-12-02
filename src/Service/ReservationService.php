<?php

namespace App\Service;

use App\Entity\Billet;
use App\Entity\Commande;
use App\Entity\Paiement;
use App\Entity\Place;
use App\Entity\Representation;
use App\Entity\Tarif;
use App\Entity\Utilisateur;
use App\Entity\Zone;
use App\Enum\CanalCommande;
use App\Enum\ModePaiement;
use App\Enum\StatutBillet;
use App\Enum\StatutCommande;
use App\Enum\StatutPaiement;
use App\Enum\StatutRepresentation;
use App\Enum\TypePaiement;
use App\Exception\BilletterieException;
use App\Repository\BilletRepository;
use App\Repository\CommandeRepository;
use App\Repository\PlaceRepository;
use App\Repository\TarifRepresentationRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class ReservationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PlaceRepository $placeRepository,
        private readonly BilletRepository $billetRepository,
        private readonly CommandeRepository $commandeRepository,
        private readonly TarifRepresentationRepository $tarifRepresentationRepository,
        private readonly LoggerInterface $logger,
        private readonly ?GoogleSheetsSyncService $googleSheetsSync = null,
        #[Autowire('%env(int:RESERVATION_TTL_MINUTES)%')]
        private readonly int $reservationTtlMinutes = 15,
    ) {
    }

    /**
     * Libère toutes les commandes EN_ATTENTE dont la date d'expiration est dépassée.
     */
    public function expirerReservationsObsoletes(?\DateTimeImmutable $maintenant = null): int
    {
        $now = $maintenant ?? new \DateTimeImmutable();
        $expirees = $this->commandeRepository->findExpirees($now);

        if ($expirees === []) {
            return 0;
        }

        foreach ($expirees as $commande) {
            $commande->setStatut(StatutCommande::EXPIREE);
            $commande->setAnnuleeAt($now);
            foreach ($commande->getBillets() as $billet) {
                $billet->setStatut(StatutBillet::ANNULE);
            }
        }

        $this->em->flush();
        $this->logger->info('Réservations expirées libérées.', ['count' => count($expirees)]);

        return count($expirees);
    }

    /**
     * Réserve des places numérotées et/ou des quantités en zone debout de façon atomique.
     *
     * @param array<int, array{placeId: int, tarif: Tarif}> $placesSelectionnees
     * @param array<int, array{zone: Zone, quantite: int, tarif: Tarif}> $zonesDebout
     * @param list<string> $rolesAcheteur
     */
    public function reserverSelection(
        Representation $representation,
        array $placesSelectionnees,
        array $zonesDebout,
        ?Utilisateur $client,
        ?Utilisateur $vendeur,
        CanalCommande $canal,
        array $rolesAcheteur,
        ?\DateTimeImmutable $maintenant = null,
    ): Commande {
        $now = $maintenant ?? new \DateTimeImmutable();

        // Nettoyage préalable pour remettre en vente les paniers expirés
        $this->expirerReservationsObsoletes($now);

        if (!$representation->estOuverteALaVente()) {
            throw new BilletterieException('Cette représentation n\'est pas ouverte à la vente.');
        }

        if ($placesSelectionnees === [] && $zonesDebout === []) {
            throw new BilletterieException('Veuillez sélectionner au moins une place.');
        }

        $this->validerDroitsEtQuantitesTarifs($placesSelectionnees, $zonesDebout, $rolesAcheteur);

        // Transaction DBAL explicite : permet de rollback une validation métier sans fermer l'EntityManager
        $conn = $this->em->getConnection();
        $conn->beginTransaction();

        try {
            $commande = (new Commande())
                ->setClient($client)
                ->setVendeur($vendeur)
                ->setCanal($canal)
                ->setStatut(StatutCommande::EN_ATTENTE)
                ->setCreatedAt($now)
                ->setExpiresAt($now->modify(sprintf('+%d minutes', $this->reservationTtlMinutes)));

            $montantTotal = 0;

            // 1. Traitement des places numérotées avec verrou pessimiste (SELECT ... FOR UPDATE)
            if ($placesSelectionnees !== []) {
                $placeIds = array_map(static fn (array $item): int => (int) $item['placeId'], $placesSelectionnees);
                if (count($placeIds) !== count(array_unique($placeIds))) {
                    throw new BilletterieException('Doublon détecté dans la sélection des places.');
                }

                $lockedPlaces = $this->placeRepository->findAndLockByIds($placeIds);
                $placesParId = [];
                foreach ($lockedPlaces as $place) {
                    $placesParId[$place->getId()] = $place;
                }

                if (count($placesParId) !== count($placeIds)) {
                    throw new BilletterieException('Une ou plusieurs places demandées sont introuvables.');
                }

                $dejaOccupees = $this->billetRepository->findPlaceIdsDejaOccupees($representation, $placeIds);
                if ($dejaOccupees !== []) {
                    throw new BilletterieException('Une ou plusieurs places sélectionnées ne sont plus disponibles.');
                }

                foreach ($placesSelectionnees as $selection) {
                    $place = $placesParId[(int) $selection['placeId']];
                    if ($place->getZone()?->getConfiguration()?->getId() !== $representation->getConfigurationSalle()?->getId()) {
                        throw new BilletterieException('Place invalide pour la configuration de cette représentation.');
                    }
                    $prix = $this->resoudrePrix($representation, $place->getZone(), $selection['tarif']);
                    $montantTotal += $prix;
                    $commande->addBillet($this->creerBilletReserve($representation, $place, $selection['tarif'], $prix));
                }
            }

            // 2. Traitement des zones debout (fosse) avec allocation atomique sous verrou
            foreach ($zonesDebout as $item) {
                $zone = $item['zone'];
                $quantite = (int) $item['quantite'];
                $tarif = $item['tarif'];

                if ($quantite <= 0) {
                    continue;
                }
                if ($zone->getConfiguration()?->getId() !== $representation->getConfigurationSalle()?->getId()) {
                    throw new BilletterieException('Zone invalide pour cette représentation.');
                }

                $placesLibres = $this->placeRepository->findFreePlacesInZoneForRepresentation($zone, $representation, $quantite);
                if (count($placesLibres) < $quantite) {
                    throw new BilletterieException(sprintf(
                        'Il ne reste que %d place(s) disponible(s) en %s.',
                        count($placesLibres),
                        $zone->getNom()
                    ));
                }

                $prix = $this->resoudrePrix($representation, $zone, $tarif);
                foreach ($placesLibres as $place) {
                    $montantTotal += $prix;
                    $commande->addBillet($this->creerBilletReserve($representation, $place, $tarif, $prix));
                }
            }

            if ($commande->getBillets()->isEmpty()) {
                throw new BilletterieException('Aucune place valide sélectionnée.');
            }

            $commande->setMontantTotal($montantTotal);
            $this->em->persist($commande);
            $this->em->flush();
            $conn->commit();

            return $commande;
        } catch (UniqueConstraintViolationException $e) {
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }
            throw new BilletterieException('Conflit de réservation simultané : une place vient d\'être prise.', 0, $e);
        } catch (\Throwable $e) {
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Valide le paiement (ou gère un échec en libérant immédiatement les places).
     */
    public function confirmerPaiement(
        Commande $commande,
        ModePaiement $mode,
        bool $simulerEchec = false,
        ?\DateTimeImmutable $maintenant = null,
    ): Commande {
        $now = $maintenant ?? new \DateTimeImmutable();
        $conn = $this->em->getConnection();
        $conn->beginTransaction();

        try {
            if ($commande->getStatut() !== StatutCommande::EN_ATTENTE) {
                throw new BilletterieException('Cette commande ne peut plus être payée.');
            }

            if ($commande->estExpiree($now)) {
                $commande->setStatut(StatutCommande::EXPIREE);
                $commande->setAnnuleeAt($now);
                foreach ($commande->getBillets() as $billet) {
                    $billet->setStatut(StatutBillet::ANNULE);
                }
                $this->em->flush();
                $conn->commit();

                throw new BilletterieException('Le délai de réservation a expiré : les places ont été libérées.');
            }

            if ($simulerEchec) {
                $commande->addPaiement(
                    (new Paiement())
                        ->setType(TypePaiement::PAIEMENT)
                        ->setMode($mode)
                        ->setMontant($commande->getMontantTotal())
                        ->setStatut(StatutPaiement::ECHEC)
                );
                $commande->setStatut(StatutCommande::ANNULEE);
                $commande->setAnnuleeAt($now);
                foreach ($commande->getBillets() as $billet) {
                    $billet->setStatut(StatutBillet::ANNULE);
                }
                $this->em->flush();
                $conn->commit();

                throw new BilletterieException('Le paiement a échoué : vos places ont été remises en vente.');
            }

            $commande->addPaiement(
                (new Paiement())
                    ->setType(TypePaiement::PAIEMENT)
                    ->setMode($mode)
                    ->setMontant($commande->getMontantTotal())
                    ->setStatut(StatutPaiement::SUCCES)
            );
            $commande->setStatut(StatutCommande::PAYEE);
            $commande->setPayeeAt($now);

            $representation = null;
            foreach ($commande->getBillets() as $billet) {
                $billet->setStatut(StatutBillet::VALIDE);
                $representation ??= $billet->getRepresentation();
            }

            $this->em->flush();
            $conn->commit();

            if ($representation !== null) {
                $this->mettreAJourCompletudeRepresentation($representation);
            }

            $this->googleSheetsSync?->synchroniserCommande($commande);

            return $commande;
        } catch (\Throwable $e) {
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Annule une commande (et déclenche le remboursement si elle était déjà payée).
     */
    public function annulerCommande(Commande $commande, ?\DateTimeImmutable $maintenant = null): Commande
    {
        $now = $maintenant ?? new \DateTimeImmutable();
        $conn = $this->em->getConnection();
        $conn->beginTransaction();

        try {
            if (!in_array($commande->getStatut(), [StatutCommande::EN_ATTENTE, StatutCommande::PAYEE], true)) {
                throw new BilletterieException('Cette commande est déjà annulée, expirée ou remboursée.');
            }

            $etaitPayee = $commande->getStatut() === StatutCommande::PAYEE;
            if ($etaitPayee) {
                $modeInitial = ModePaiement::CARTE;
                $premierPaiement = $commande->getPaiements()->first();
                if ($premierPaiement instanceof Paiement) {
                    $modeInitial = $premierPaiement->getMode();
                }

                $commande->addPaiement(
                    (new Paiement())
                        ->setType(TypePaiement::REMBOURSEMENT)
                        ->setMode($modeInitial)
                        ->setMontant($commande->getMontantTotal())
                        ->setStatut(StatutPaiement::SUCCES)
                );
                $commande->setStatut(StatutCommande::REMBOURSEE);
            } else {
                $commande->setStatut(StatutCommande::ANNULEE);
            }

            $commande->setAnnuleeAt($now);

            $representation = null;
            foreach ($commande->getBillets() as $billet) {
                $billet->setStatut(StatutBillet::ANNULE);
                $representation ??= $billet->getRepresentation();
            }

            if ($representation !== null && $representation->getStatut() === StatutRepresentation::COMPLET) {
                $representation->setStatut(StatutRepresentation::OUVERTE);
            }

            $this->em->flush();
            $conn->commit();

            if ($etaitPayee) {
                $this->googleSheetsSync?->synchroniserCommande($commande);
            }

            return $commande;
        } catch (\Throwable $e) {
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Annule une représentation entière : invalide les billets et rembourse toutes les commandes payées.
     */
    public function annulerRepresentation(Representation $representation, ?\DateTimeImmutable $maintenant = null): int
    {
        $now = $maintenant ?? new \DateTimeImmutable();
        $conn = $this->em->getConnection();
        $conn->beginTransaction();

        try {
            $representation->setStatut(StatutRepresentation::ANNULEE);
            $commandesActives = $this->commandeRepository->findActivesPourRepresentation($representation);

            foreach ($commandesActives as $commande) {
                if ($commande->getStatut() === StatutCommande::PAYEE) {
                    $modeInitial = ModePaiement::CARTE;
                    $premierPaiement = $commande->getPaiements()->first();
                    if ($premierPaiement instanceof Paiement) {
                        $modeInitial = $premierPaiement->getMode();
                    }

                    $commande->addPaiement(
                        (new Paiement())
                            ->setType(TypePaiement::REMBOURSEMENT)
                            ->setMode($modeInitial)
                            ->setMontant($commande->getMontantTotal())
                            ->setStatut(StatutPaiement::SUCCES)
                    );
                    $commande->setStatut(StatutCommande::REMBOURSEE);
                } else {
                    $commande->setStatut(StatutCommande::EXPIREE);
                }
                $commande->setAnnuleeAt($now);

                foreach ($commande->getBillets() as $billet) {
                    if ($billet->getRepresentation()?->getId() === $representation->getId()) {
                        $billet->setStatut(StatutBillet::ANNULE);
                    }
                }
            }

            $this->em->flush();
            $conn->commit();

            foreach ($commandesActives as $commande) {
                if ($commande->getStatut() === StatutCommande::REMBOURSEE) {
                    $this->googleSheetsSync?->synchroniserCommande($commande);
                }
            }

            return count($commandesActives);
        } catch (\Throwable $e) {
            if ($conn->isTransactionActive()) {
                $conn->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<int, array{placeId: int, tarif: Tarif}> $placesSelectionnees
     * @param array<int, array{zone: Zone, quantite: int, tarif: Tarif}> $zonesDebout
     * @param list<string> $rolesAcheteur
     */
    private function validerDroitsEtQuantitesTarifs(array $placesSelectionnees, array $zonesDebout, array $rolesAcheteur): void
    {
        $compteurParTarifId = [];
        $tarifsVus = [];

        foreach ($placesSelectionnees as $selection) {
            /** @var Tarif $tarif */
            $tarif = $selection['tarif'];
            $tarifsVus[$tarif->getId()] = $tarif;
            $compteurParTarifId[$tarif->getId()] = ($compteurParTarifId[$tarif->getId()] ?? 0) + 1;
        }

        foreach ($zonesDebout as $item) {
            /** @var Tarif $tarif */
            $tarif = $item['tarif'];
            $qte = (int) $item['quantite'];
            if ($qte <= 0) {
                continue;
            }
            $tarifsVus[$tarif->getId()] = $tarif;
            $compteurParTarifId[$tarif->getId()] = ($compteurParTarifId[$tarif->getId()] ?? 0) + $qte;
        }

        foreach ($tarifsVus as $tarifId => $tarif) {
            if (!$tarif->isActif()) {
                throw new BilletterieException(sprintf('Le tarif "%s" n\'est plus actif.', $tarif->getLibelle()));
            }
            if (!$tarif->estAutorisePourRoles($rolesAcheteur)) {
                throw new BilletterieException(sprintf('Vous n\'êtes pas autorisé à appliquer le tarif "%s".', $tarif->getLibelle()));
            }
            if (($compteurParTarifId[$tarifId] ?? 0) < $tarif->getQuantiteMin()) {
                throw new BilletterieException(sprintf(
                    'Le tarif "%s" exige au minimum %d billet(s) sur la commande.',
                    $tarif->getLibelle(),
                    $tarif->getQuantiteMin()
                ));
            }
        }
    }

    private function resoudrePrix(Representation $representation, Zone $zone, Tarif $tarif): int
    {
        $tr = $this->tarifRepresentationRepository->findOneByTriple($representation, $zone, $tarif);
        if ($tr === null) {
            throw new BilletterieException(sprintf(
                'Aucun prix configuré pour la zone "%s" et le tarif "%s".',
                $zone->getNom(),
                $tarif->getLibelle()
            ));
        }

        return $tr->getPrixCentimes();
    }

    private function creerBilletReserve(Representation $representation, Place $place, Tarif $tarif, int $prixCentimes): Billet
    {
        return (new Billet())
            ->setRepresentation($representation)
            ->setPlace($place)
            ->setTarif($tarif)
            ->setPrixUnitaire($prixCentimes)
            ->setStatut(StatutBillet::RESERVE);
    }

    private function mettreAJourCompletudeRepresentation(Representation $representation): void
    {
        $capacite = $representation->getConfigurationSalle()?->getCapaciteTotale() ?? 0;
        if ($capacite <= 0) {
            return;
        }
        $occupes = $this->billetRepository->countActifsParRepresentation($representation);
        if ($occupes >= $capacite && $representation->getStatut() === StatutRepresentation::OUVERTE) {
            $representation->setStatut(StatutRepresentation::COMPLET);
            $this->em->flush();
        }
    }
}
