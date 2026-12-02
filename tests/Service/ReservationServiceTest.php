<?php

namespace App\Tests\Service;

use App\Entity\Billet;
use App\Entity\ConfigurationSalle;
use App\Entity\Evenement;
use App\Entity\Place;
use App\Entity\Representation;
use App\Entity\Salle;
use App\Entity\Tarif;
use App\Entity\TarifRepresentation;
use App\Entity\Utilisateur;
use App\Entity\Zone;
use App\Enum\CanalCommande;
use App\Enum\CategorieEvenement;
use App\Enum\ModePaiement;
use App\Enum\StatutBillet;
use App\Enum\StatutCommande;
use App\Enum\StatutPaiement;
use App\Enum\StatutRepresentation;
use App\Enum\TypePaiement;
use App\Exception\BilletterieException;
use App\Service\ReservationService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class ReservationServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ReservationService $reservationService;

    private Utilisateur $client;
    private Utilisateur $guichetier;
    private Representation $representation;
    private Zone $zoneAssise;
    private Zone $zoneFosse;
    /** @var Place[] */
    private array $placesAssises = [];
    private Tarif $tarifPlein;
    private Tarif $tarifGroupe;
    private Tarif $tarifInvitation;
    private TarifRepresentation $tarifRepAssisPlein;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->reservationService = $container->get(ReservationService::class);

        $this->viderBase();
        $this->preparerDonneesBase();
    }

    private function viderBase(): void
    {
        $conn = $this->em->getConnection();
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['paiement', 'billet', 'commande', 'tarif_representation', 'representation', 'evenement', 'tarif', 'place', 'zone', 'configuration_salle', 'salle', 'utilisateur'] as $table) {
            $conn->executeStatement("TRUNCATE TABLE {$table}");
        }
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function preparerDonneesBase(): void
    {
        $this->client = (new Utilisateur())
            ->setEmail('client.test@billetterie.local')
            ->setNom('Test')
            ->setPrenom('Client')
            ->setRoles(['ROLE_CLIENT'])
            ->setPassword('hashed');
        $this->em->persist($this->client);

        $this->guichetier = (new Utilisateur())
            ->setEmail('guichet.test@billetterie.local')
            ->setNom('Test')
            ->setPrenom('Guichetier')
            ->setRoles(['ROLE_GUICHETIER'])
            ->setPassword('hashed');
        $this->em->persist($this->guichetier);

        $salle = (new Salle())->setNom('Salle Test')->setAdresse('Agadir')->setCapaciteMax(10);
        $this->em->persist($salle);

        $config = (new ConfigurationSalle())
            ->setSalle($salle)
            ->setNom('Config Test')
            ->setCapaciteTotale(10)
            ->setEstDefaut(true);
        $this->em->persist($config);

        $this->zoneAssise = (new Zone())
            ->setConfiguration($config)
            ->setNom('Gradins')
            ->setCode('GRAD')
            ->setCapacite(6)
            ->setEstNumerotee(true);
        $this->em->persist($this->zoneAssise);

        for ($i = 1; $i <= 6; ++$i) {
            $place = (new Place())
                ->setZone($this->zoneAssise)
                ->setRangee('A')
                ->setNumero($i)
                ->setCode('GRAD-A0' . $i)
                ->setPosX($i)
                ->setPosY(1);
            $this->em->persist($place);
            $this->placesAssises[] = $place;
        }

        $this->zoneFosse = (new Zone())
            ->setConfiguration($config)
            ->setNom('Fosse')
            ->setCode('FOSSE')
            ->setCapacite(4)
            ->setEstNumerotee(false);
        $this->em->persist($this->zoneFosse);

        for ($i = 1; $i <= 4; ++$i) {
            $place = (new Place())
                ->setZone($this->zoneFosse)
                ->setNumero($i)
                ->setCode('FOSSE-00' . $i)
                ->setPosX($i)
                ->setPosY(2);
            $this->em->persist($place);
        }

        $this->tarifPlein = (new Tarif())
            ->setCode('PLEIN')
            ->setLibelle('Tarif Plein')
            ->setRolesAutorises(['ROLE_CLIENT', 'ROLE_GUICHETIER', 'ROLE_ADMIN'])
            ->setQuantiteMin(1);
        $this->em->persist($this->tarifPlein);

        $this->tarifGroupe = (new Tarif())
            ->setCode('GROUPE')
            ->setLibelle('Tarif Groupe')
            ->setRolesAutorises(['ROLE_CLIENT', 'ROLE_GUICHETIER', 'ROLE_ADMIN'])
            ->setQuantiteMin(5);
        $this->em->persist($this->tarifGroupe);

        $this->tarifInvitation = (new Tarif())
            ->setCode('INVITATION')
            ->setLibelle('Invitation')
            ->setRolesAutorises(['ROLE_GUICHETIER', 'ROLE_ADMIN'])
            ->setQuantiteMin(1);
        $this->em->persist($this->tarifInvitation);

        $evt = (new Evenement())
            ->setTitre('Concert Test')
            ->setDescription('Description test')
            ->setCategorie(CategorieEvenement::CONCERT)
            ->setDureeMinutes(90);
        $this->em->persist($evt);

        $this->representation = (new Representation())
            ->setEvenement($evt)
            ->setConfigurationSalle($config)
            ->setDateHeure(new \DateTimeImmutable('+3 days 20:00'))
            ->setStatut(StatutRepresentation::OUVERTE);
        $this->em->persist($this->representation);

        $this->tarifRepAssisPlein = (new TarifRepresentation())
            ->setRepresentation($this->representation)
            ->setZone($this->zoneAssise)
            ->setTarif($this->tarifPlein)
            ->setPrixCentimes(20000);
        $this->em->persist($this->tarifRepAssisPlein);

        foreach ([$this->tarifGroupe, $this->tarifInvitation] as $t) {
            $this->em->persist(
                (new TarifRepresentation())
                    ->setRepresentation($this->representation)
                    ->setZone($this->zoneAssise)
                    ->setTarif($t)
                    ->setPrixCentimes($t === $this->tarifInvitation ? 0 : 15000)
            );
        }

        foreach ([$this->tarifPlein, $this->tarifGroupe, $this->tarifInvitation] as $t) {
            $this->em->persist(
                (new TarifRepresentation())
                    ->setRepresentation($this->representation)
                    ->setZone($this->zoneFosse)
                    ->setTarif($t)
                    ->setPrixCentimes($t === $this->tarifInvitation ? 0 : ($t === $this->tarifGroupe ? 9000 : 12000))
            );
        }

        $this->em->flush();
    }

    public function testAntiDoubleVentePlaceNumerotee(): void
    {
        $placeId = $this->placesAssises[0]->getId();
        $cmd1 = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
        $this->reservationService->confirmerPaiement($cmd1, ModePaiement::CARTE);

        $this->expectException(BilletterieException::class);
        $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
    }

    public function testContrainteSqlUniqueEmpecheDoubleBilletActif(): void
    {
        $place = $this->placesAssises[1];
        $cmd1 = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $place->getId(), 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
        $this->assertSame(StatutCommande::EN_ATTENTE, $cmd1->getStatut());

        $doublon = (new Billet())
            ->setCommande($cmd1)
            ->setRepresentation($this->representation)
            ->setPlace($place)
            ->setTarif($this->tarifPlein)
            ->setPrixUnitaire(20000)
            ->setStatut(StatutBillet::VALIDE);
        $this->em->persist($doublon);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em->flush();
    }

    public function testZoneDeboutRefuseDepassementCapacite(): void
    {
        $cmd = $this->reservationService->reserverSelection(
            $this->representation,
            [],
            [['zone' => $this->zoneFosse, 'quantite' => 3, 'tarif' => $this->tarifPlein]],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
        $this->assertCount(3, $cmd->getBillets());

        $this->expectException(BilletterieException::class);
        $this->reservationService->reserverSelection(
            $this->representation,
            [],
            [['zone' => $this->zoneFosse, 'quantite' => 2, 'tarif' => $this->tarifPlein]],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
    }

    public function testExpirationReservationLibereLesPlaces(): void
    {
        $t0 = new \DateTimeImmutable('2026-12-02 10:00:00');
        $placeId = $this->placesAssises[2]->getId();

        $cmd1 = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles(),
            $t0
        );

        // À t0 + 10 min, la place est encore bloquée
        $bloque = false;
        try {
            $this->reservationService->reserverSelection(
                $this->representation,
                [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
                [],
                $this->client,
                null,
                CanalCommande::EN_LIGNE,
                $this->client->getRoles(),
                $t0->modify('+10 minutes')
            );
        } catch (BilletterieException) {
            $bloque = true;
        }
        $this->assertTrue($bloque, 'La place doit rester verrouillée avant les 15 minutes.');

        // À t0 + 16 min, la réservation expire automatiquement et un autre client peut réserver la place
        $cmd2 = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles(),
            $t0->modify('+16 minutes')
        );

        $this->em->refresh($cmd1);
        $this->assertSame(StatutCommande::EXPIREE, $cmd1->getStatut());
        $this->assertSame(StatutCommande::EN_ATTENTE, $cmd2->getStatut());
    }

    public function testEchecPaiementLibereImmediatementLaPlace(): void
    {
        $placeId = $this->placesAssises[3]->getId();
        $cmd1 = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );

        $echec = false;
        try {
            $this->reservationService->confirmerPaiement($cmd1, ModePaiement::CARTE, true);
        } catch (BilletterieException) {
            $echec = true;
        }
        $this->assertTrue($echec);
        $this->assertSame(StatutCommande::ANNULEE, $cmd1->getStatut());
        $this->assertSame(StatutPaiement::ECHEC, $cmd1->getPaiements()->first()->getStatut());

        // La place doit être immédiatement rachetable
        $cmd2 = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
        $this->assertCount(1, $cmd2->getBillets());
    }

    public function testAnnulationCommandePayeeRembourseEtLibereLaPlace(): void
    {
        $placeId = $this->placesAssises[4]->getId();
        $cmd = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
        $this->reservationService->confirmerPaiement($cmd, ModePaiement::CARTE);
        $this->reservationService->annulerCommande($cmd);

        $this->assertSame(StatutCommande::REMBOURSEE, $cmd->getStatut());
        $this->assertCount(2, $cmd->getPaiements());
        $remboursement = $cmd->getPaiements()->last();
        $this->assertSame(TypePaiement::REMBOURSEMENT, $remboursement->getType());
        $this->assertSame(20000, $remboursement->getMontant());
        $this->assertSame(StatutBillet::ANNULE, $cmd->getBillets()->first()->getStatut());
        $this->assertNull($cmd->getBillets()->first()->isVerrouActif());

        // La place est de nouveau disponible à la vente
        $cmd2 = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $placeId, 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
        $this->assertCount(1, $cmd2->getBillets());
    }

    public function testAnnulationRepresentationRembourseEtInvalideBillets(): void
    {
        $cmdPayee = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $this->placesAssises[0]->getId(), 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
        $this->reservationService->confirmerPaiement($cmdPayee, ModePaiement::CARTE);

        $cmdAttente = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $this->placesAssises[1]->getId(), 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );

        $impactees = $this->reservationService->annulerRepresentation($this->representation);

        $this->assertSame(2, $impactees);
        $this->assertSame(StatutRepresentation::ANNULEE, $this->representation->getStatut());
        $this->assertSame(StatutCommande::REMBOURSEE, $cmdPayee->getStatut());
        $this->assertSame(StatutCommande::EXPIREE, $cmdAttente->getStatut());
        $this->assertSame(StatutBillet::ANNULE, $cmdPayee->getBillets()->first()->getStatut());
    }

    public function testDroitsTarifEtImmutabilitePrix(): void
    {
        // Un client ne peut pas s'attribuer une invitation
        $refuse = false;
        try {
            $this->reservationService->reserverSelection(
                $this->representation,
                [['placeId' => $this->placesAssises[0]->getId(), 'tarif' => $this->tarifInvitation]],
                [],
                $this->client,
                null,
                CanalCommande::EN_LIGNE,
                $this->client->getRoles()
            );
        } catch (BilletterieException) {
            $refuse = true;
        }
        $this->assertTrue($refuse);

        // Un guichetier peut émettre une invitation
        $cmdInvit = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $this->placesAssises[0]->getId(), 'tarif' => $this->tarifInvitation]],
            [],
            null,
            $this->guichetier,
            CanalCommande::GUICHET,
            $this->guichetier->getRoles()
        );
        $this->assertSame(0, $cmdInvit->getMontantTotal());

        // Prix figé après modification du tarif
        $cmdPleine = $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $this->placesAssises[5]->getId(), 'tarif' => $this->tarifPlein]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
        $this->reservationService->confirmerPaiement($cmdPleine, ModePaiement::CARTE);

        $this->tarifRepAssisPlein->setPrixCentimes(35000);
        $this->em->flush();

        $this->assertSame(20000, $cmdPleine->getBillets()->first()->getPrixUnitaire());

        // Tarif groupe refusé en dessous de 5 billets
        $this->expectException(BilletterieException::class);
        $this->reservationService->reserverSelection(
            $this->representation,
            [['placeId' => $this->placesAssises[1]->getId(), 'tarif' => $this->tarifGroupe]],
            [],
            $this->client,
            null,
            CanalCommande::EN_LIGNE,
            $this->client->getRoles()
        );
    }
}
