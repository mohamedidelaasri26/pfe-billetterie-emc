<?php

namespace App\DataFixtures;

use App\Entity\Billet;
use App\Entity\Commande;
use App\Entity\ConfigurationSalle;
use App\Entity\Evenement;
use App\Entity\Paiement;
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
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        // 1. Utilisateurs de démonstration
        $admin = $this->createUser($manager, 'admin@billetterie.local', 'Admin123!', 'Idelaasri', 'Mohamed', ['ROLE_ADMIN']);
        $guichet = $this->createUser($manager, 'guichet@billetterie.local', 'Guichet123!', 'Berrada', 'Karim', ['ROLE_GUICHETIER']);
        $client1 = $this->createUser($manager, 'client@billetterie.local', 'Client123!', 'El Amrani', 'Sara', ['ROLE_CLIENT']);
        $client2 = $this->createUser($manager, 'client2@billetterie.local', 'Client123!', 'Benali', 'Youssef', ['ROLE_CLIENT']);

        // 2. Salle de 400 places et ses 2 configurations
        $salle = (new Salle())
            ->setNom('Salle EMC Souss Massa')
            ->setAdresse('Technopark Souss Massa, Agadir')
            ->setCapaciteMax(400);
        $manager->persist($salle);

        // Configuration 1 : Théâtre / Assis numéroté (60 + 200 + 140 = 400 places)
        $configAssis = (new ConfigurationSalle())
            ->setSalle($salle)
            ->setNom('Configuration Théâtre (400 places assises)')
            ->setCapaciteTotale(400)
            ->setEstDefaut(true);
        $manager->persist($configAssis);

        $zoneCarreOr = $this->createZoneNumerotee($manager, $configAssis, 'Carré Or', 'CARRE_OR', '#f59e0b', ['A', 'B', 'C'], 20, 1);
        $zoneOrchestre = $this->createZoneNumerotee($manager, $configAssis, 'Orchestre', 'ORCHESTRE', '#3b82f6', ['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M'], 20, 4);
        $zoneBalcon = $this->createZoneNumerotee($manager, $configAssis, 'Balcon', 'BALCON', '#10b981', ['N', 'O', 'P', 'Q', 'R', 'S', 'T'], 20, 14);

        // Configuration 2 : Concert Fosse Debout + Gradins (160 + 240 = 400 places)
        $configConcert = (new ConfigurationSalle())
            ->setSalle($salle)
            ->setNom('Configuration Concert (Fosse 160 + Gradins 240)')
            ->setCapaciteTotale(400)
            ->setEstDefaut(false);
        $manager->persist($configConcert);

        $zoneFosse = $this->createZoneDebout($manager, $configConcert, 'Fosse Debout', 'FOSSE', '#ef4444', 160);
        $zoneGradins = $this->createZoneNumerotee($manager, $configConcert, 'Gradins Assis', 'GRADIN', '#6366f1', ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L'], 20, 9);

        // 3. Tarifs
        $tarifPlein = (new Tarif())
            ->setCode('PLEIN')
            ->setLibelle('Tarif Plein')
            ->setDescription('Tarif standard tout public')
            ->setRolesAutorises(['ROLE_CLIENT', 'ROLE_GUICHETIER', 'ROLE_ADMIN'])
            ->setQuantiteMin(1);
        $manager->persist($tarifPlein);

        $tarifReduit = (new Tarif())
            ->setCode('REDUIT')
            ->setLibelle('Tarif Réduit')
            ->setDescription('Étudiants, seniors et demandeurs d\'emploi (justificatif requis)')
            ->setRolesAutorises(['ROLE_CLIENT', 'ROLE_GUICHETIER', 'ROLE_ADMIN'])
            ->setQuantiteMin(1);
        $manager->persist($tarifReduit);

        $tarifGroupe = (new Tarif())
            ->setCode('GROUPE')
            ->setLibelle('Tarif Groupe (5+)')
            ->setDescription('À partir de 5 billets achetés sur la même commande')
            ->setRolesAutorises(['ROLE_CLIENT', 'ROLE_GUICHETIER', 'ROLE_ADMIN'])
            ->setQuantiteMin(5);
        $manager->persist($tarifGroupe);

        $tarifInvitation = (new Tarif())
            ->setCode('INVITATION')
            ->setLibelle('Invitation')
            ->setDescription('Exonéré — réservé au guichet et à l\'administration')
            ->setRolesAutorises(['ROLE_GUICHETIER', 'ROLE_ADMIN'])
            ->setQuantiteMin(1);
        $manager->persist($tarifInvitation);

        $tarifs = [$tarifPlein, $tarifReduit, $tarifGroupe, $tarifInvitation];

        // 4. Événements et Représentations
        $evtConcert = (new Evenement())
            ->setTitre('Soirée Gnaoua & Jazz Fusion')
            ->setDescription('Un voyage musical unique réunissant maâlems gnaouas et quartet de jazz contemporain.')
            ->setCategorie(CategorieEvenement::CONCERT)
            ->setDureeMinutes(120);
        $manager->persist($evtConcert);

        $repConcert1 = $this->createRepresentation($manager, $evtConcert, $configConcert, new \DateTimeImmutable('+5 days 20:30'), StatutRepresentation::OUVERTE);
        $repConcert2 = $this->createRepresentation($manager, $evtConcert, $configConcert, new \DateTimeImmutable('+12 days 20:30'), StatutRepresentation::OUVERTE);

        $evtTheatre = (new Evenement())
            ->setTitre('Le Malade Imaginaire — Troupe Nationale')
            ->setDescription('Mise en scène moderne de la célèbre comédie-ballet de Molière en trois actes.')
            ->setCategorie(CategorieEvenement::THEATRE)
            ->setDureeMinutes(105);
        $manager->persist($evtTheatre);

        $repTheatre = $this->createRepresentation($manager, $evtTheatre, $configAssis, new \DateTimeImmutable('+8 days 19:30'), StatutRepresentation::OUVERTE);

        $evtConf = (new Evenement())
            ->setTitre('Conférence IA & Ingénierie Logicielle 2026')
            ->setDescription('Table ronde et keynotes autour des architectures résilientes et des agents de code.')
            ->setCategorie(CategorieEvenement::CONFERENCE)
            ->setDureeMinutes(150);
        $manager->persist($evtConf);

        $repConf = $this->createRepresentation($manager, $evtConf, $configAssis, new \DateTimeImmutable('+15 days 18:00'), StatutRepresentation::OUVERTE);

        // 5. Grilles tarifaires par représentation et par zone (en centimes MAD)
        $this->attachTarifs($manager, $repConcert1, $zoneFosse, $tarifs, ['PLEIN' => 15000, 'REDUIT' => 11000, 'GROUPE' => 12000, 'INVITATION' => 0]);
        $this->attachTarifs($manager, $repConcert1, $zoneGradins, $tarifs, ['PLEIN' => 22000, 'REDUIT' => 17000, 'GROUPE' => 18000, 'INVITATION' => 0]);

        $this->attachTarifs($manager, $repConcert2, $zoneFosse, $tarifs, ['PLEIN' => 15000, 'REDUIT' => 11000, 'GROUPE' => 12000, 'INVITATION' => 0]);
        $this->attachTarifs($manager, $repConcert2, $zoneGradins, $tarifs, ['PLEIN' => 22000, 'REDUIT' => 17000, 'GROUPE' => 18000, 'INVITATION' => 0]);

        foreach ([$repTheatre, $repConf] as $repAssis) {
            $baseOr = $repAssis === $repTheatre ? 28000 : 20000;
            $baseOrch = $repAssis === $repTheatre ? 18000 : 12000;
            $baseBalc = $repAssis === $repTheatre ? 12000 : 8000;

            $this->attachTarifs($manager, $repAssis, $zoneCarreOr, $tarifs, [
                'PLEIN' => $baseOr,
                'REDUIT' => (int) ($baseOr * 0.75),
                'GROUPE' => (int) ($baseOr * 0.8),
                'INVITATION' => 0,
            ]);
            $this->attachTarifs($manager, $repAssis, $zoneOrchestre, $tarifs, [
                'PLEIN' => $baseOrch,
                'REDUIT' => (int) ($baseOrch * 0.75),
                'GROUPE' => (int) ($baseOrch * 0.8),
                'INVITATION' => 0,
            ]);
            $this->attachTarifs($manager, $repAssis, $zoneBalcon, $tarifs, [
                'PLEIN' => $baseBalc,
                'REDUIT' => (int) ($baseBalc * 0.75),
                'GROUPE' => (int) ($baseBalc * 0.8),
                'INVITATION' => 0,
            ]);
        }

        // 6. Ventes réalistes de démonstration
        // Vente 1 : Sara achète 3 places en Carré Or pour Le Malade Imaginaire
        $placesTheatreOr = $zoneCarreOr->getPlaces()->slice(0, 3);
        $this->createCommandePayee($manager, $repTheatre, $placesTheatreOr, $tarifPlein, 28000, $client1, null, CanalCommande::EN_LIGNE, ModePaiement::CARTE);

        // Vente 2 : Guichetier vend 5 billets tarif Groupe en Orchestre pour Le Malade Imaginaire
        $placesTheatreGroupe = $zoneOrchestre->getPlaces()->slice(0, 5);
        $this->createCommandePayee($manager, $repTheatre, $placesTheatreGroupe, $tarifGroupe, 14400, $client2, $guichet, CanalCommande::GUICHET, ModePaiement::ESPECES);

        // Vente 3 : Invitation émise par l'admin pour la Conférence (2 places Carré Or)
        $placesConfInvit = $zoneCarreOr->getPlaces()->slice(0, 2);
        $this->createCommandePayee($manager, $repConf, $placesConfInvit, $tarifInvitation, 0, null, $admin, CanalCommande::GUICHET, ModePaiement::SIMULATION);

        // Vente 4 : Concert 1 — 8 billets en Fosse (tarif plein & réduit) + 4 places en Gradins
        $placesFosse1 = $zoneFosse->getPlaces()->slice(0, 6);
        $this->createCommandePayee($manager, $repConcert1, $placesFosse1, $tarifPlein, 15000, $client1, null, CanalCommande::EN_LIGNE, ModePaiement::CARTE);

        $placesFosse2 = $zoneFosse->getPlaces()->slice(6, 2);
        $this->createCommandePayee($manager, $repConcert1, $placesFosse2, $tarifReduit, 11000, $client2, null, CanalCommande::EN_LIGNE, ModePaiement::CARTE);

        $placesGradins = $zoneGradins->getPlaces()->slice(0, 4);
        $this->createCommandePayee($manager, $repConcert1, $placesGradins, $tarifPlein, 22000, null, $guichet, CanalCommande::GUICHET, ModePaiement::ESPECES);

        // Vente 5 : Commande temporaire en attente (expire dans 12 minutes)
        $placesAttente = $zoneOrchestre->getPlaces()->slice(10, 2);
        $cmdAttente = (new Commande())
            ->setClient($client1)
            ->setCanal(CanalCommande::EN_LIGNE)
            ->setStatut(StatutCommande::EN_ATTENTE)
            ->setMontantTotal(36000)
            ->setExpiresAt(new \DateTimeImmutable('+12 minutes'));
        foreach ($placesAttente as $place) {
            $billet = (new Billet())
                ->setRepresentation($repTheatre)
                ->setPlace($place)
                ->setTarif($tarifPlein)
                ->setPrixUnitaire(18000)
                ->setStatut(StatutBillet::RESERVE);
            $cmdAttente->addBillet($billet);
        }
        $manager->persist($cmdAttente);

        // Vente 6 : Commande payée puis remboursée (places libérées verrouActif = null)
        $placesRemb = $zoneBalcon->getPlaces()->slice(0, 2);
        $cmdRemb = (new Commande())
            ->setClient($client2)
            ->setCanal(CanalCommande::EN_LIGNE)
            ->setStatut(StatutCommande::REMBOURSEE)
            ->setMontantTotal(24000)
            ->setPayeeAt(new \DateTimeImmutable('-2 days'))
            ->setAnnuleeAt(new \DateTimeImmutable('-1 day'));
        foreach ($placesRemb as $place) {
            $billet = (new Billet())
                ->setRepresentation($repTheatre)
                ->setPlace($place)
                ->setTarif($tarifPlein)
                ->setPrixUnitaire(12000)
                ->setStatut(StatutBillet::ANNULE);
            $cmdRemb->addBillet($billet);
        }
        $cmdRemb->addPaiement((new Paiement())->setType(TypePaiement::PAIEMENT)->setMode(ModePaiement::CARTE)->setMontant(24000)->setStatut(StatutPaiement::SUCCES));
        $cmdRemb->addPaiement((new Paiement())->setType(TypePaiement::REMBOURSEMENT)->setMode(ModePaiement::CARTE)->setMontant(24000)->setStatut(StatutPaiement::SUCCES));
        $manager->persist($cmdRemb);

        $manager->flush();
    }

    /** @param list<string> $roles */
    private function createUser(ObjectManager $manager, string $email, string $plainPassword, string $nom, string $prenom, array $roles): Utilisateur
    {
        $user = (new Utilisateur())
            ->setEmail($email)
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setRoles($roles);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $manager->persist($user);

        return $user;
    }

    /** @param string[] $rangees */
    private function createZoneNumerotee(
        ObjectManager $manager,
        ConfigurationSalle $config,
        string $nom,
        string $code,
        string $couleur,
        array $rangees,
        int $placesParRangee,
        int $startY
    ): Zone {
        $zone = (new Zone())
            ->setConfiguration($config)
            ->setNom($nom)
            ->setCode($code)
            ->setCouleurPlan($couleur)
            ->setEstNumerotee(true)
            ->setCapacite(count($rangees) * $placesParRangee);
        $config->addZone($zone);
        $manager->persist($zone);

        foreach ($rangees as $idx => $rangee) {
            for ($num = 1; $num <= $placesParRangee; ++$num) {
                $place = (new Place())
                    ->setZone($zone)
                    ->setRangee($rangee)
                    ->setNumero($num)
                    ->setCode(sprintf('%s-%s%02d', $code, $rangee, $num))
                    ->setPosX($num)
                    ->setPosY($startY + $idx);
                $zone->addPlace($place);
                $manager->persist($place);
            }
        }

        return $zone;
    }

    private function createZoneDebout(
        ObjectManager $manager,
        ConfigurationSalle $config,
        string $nom,
        string $code,
        string $couleur,
        int $capacite
    ): Zone {
        $zone = (new Zone())
            ->setConfiguration($config)
            ->setNom($nom)
            ->setCode($code)
            ->setCouleurPlan($couleur)
            ->setEstNumerotee(false)
            ->setCapacite($capacite);
        $config->addZone($zone);
        $manager->persist($zone);

        for ($i = 1; $i <= $capacite; ++$i) {
            $place = (new Place())
                ->setZone($zone)
                ->setRangee(null)
                ->setNumero($i)
                ->setCode(sprintf('%s-%03d', $code, $i))
                ->setPosX(($i - 1) % 20 + 1)
                ->setPosY((int) floor(($i - 1) / 20) + 1);
            $zone->addPlace($place);
            $manager->persist($place);
        }

        return $zone;
    }

    private function createRepresentation(
        ObjectManager $manager,
        Evenement $evenement,
        ConfigurationSalle $config,
        \DateTimeImmutable $dateHeure,
        StatutRepresentation $statut
    ): Representation {
        $rep = (new Representation())
            ->setEvenement($evenement)
            ->setConfigurationSalle($config)
            ->setDateHeure($dateHeure)
            ->setStatut($statut);
        $evenement->addRepresentation($rep);
        $manager->persist($rep);

        return $rep;
    }

    /**
     * @param Tarif[] $tarifs
     * @param array<string, int> $prixParCode
     */
    private function attachTarifs(
        ObjectManager $manager,
        Representation $rep,
        Zone $zone,
        array $tarifs,
        array $prixParCode
    ): void {
        foreach ($tarifs as $tarif) {
            $prix = $prixParCode[$tarif->getCode()] ?? 0;
            $tr = (new TarifRepresentation())
                ->setRepresentation($rep)
                ->setZone($zone)
                ->setTarif($tarif)
                ->setPrixCentimes($prix);
            $rep->addTarifRepresentation($tr);
            $manager->persist($tr);
        }
    }

    /** @param Place[] $places */
    private function createCommandePayee(
        ObjectManager $manager,
        Representation $rep,
        array $places,
        Tarif $tarif,
        int $prixUnitaire,
        ?Utilisateur $client,
        ?Utilisateur $vendeur,
        CanalCommande $canal,
        ModePaiement $mode
    ): void {
        $total = count($places) * $prixUnitaire;
        $cmd = (new Commande())
            ->setClient($client)
            ->setVendeur($vendeur)
            ->setCanal($canal)
            ->setStatut(StatutCommande::PAYEE)
            ->setMontantTotal($total)
            ->setPayeeAt(new \DateTimeImmutable('-1 hour'));

        foreach ($places as $place) {
            $billet = (new Billet())
                ->setRepresentation($rep)
                ->setPlace($place)
                ->setTarif($tarif)
                ->setPrixUnitaire($prixUnitaire)
                ->setStatut(StatutBillet::VALIDE);
            $cmd->addBillet($billet);
        }

        $cmd->addPaiement(
            (new Paiement())
                ->setType(TypePaiement::PAIEMENT)
                ->setMode($mode)
                ->setMontant($total)
                ->setStatut(StatutPaiement::SUCCES)
        );

        $manager->persist($cmd);
    }
}
