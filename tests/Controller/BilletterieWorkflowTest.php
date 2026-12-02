<?php

namespace App\Tests\Controller;

use App\Entity\ConfigurationSalle;
use App\Entity\Evenement;
use App\Entity\Place;
use App\Entity\Representation;
use App\Entity\Salle;
use App\Entity\Tarif;
use App\Entity\TarifRepresentation;
use App\Entity\Utilisateur;
use App\Entity\Zone;
use App\Enum\CategorieEvenement;
use App\Enum\StatutRepresentation;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class BilletterieWorkflowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    private Utilisateur $userClient;
    private Utilisateur $userGuichet;
    private Utilisateur $userAdmin;
    private Representation $representation;
    private Place $place;
    private Tarif $tarifPlein;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $hasher = $container->get(UserPasswordHasherInterface::class);

        $conn = $this->em->getConnection();
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['paiement', 'billet', 'commande', 'tarif_representation', 'representation', 'evenement', 'tarif', 'place', 'zone', 'configuration_salle', 'salle', 'utilisateur'] as $table) {
            $conn->executeStatement("TRUNCATE TABLE {$table}");
        }
        $conn->executeStatement('SET FOREIGN_KEY_CHECKS = 1');

        $this->userClient = $this->createUser($hasher, 'client.web@test.local', ['ROLE_CLIENT']);
        $this->userGuichet = $this->createUser($hasher, 'guichet.web@test.local', ['ROLE_GUICHETIER']);
        $this->userAdmin = $this->createUser($hasher, 'admin.web@test.local', ['ROLE_ADMIN']);

        $salle = (new Salle())->setNom('Salle Web')->setAdresse('Agadir')->setCapaciteMax(10);
        $this->em->persist($salle);

        $config = (new ConfigurationSalle())->setSalle($salle)->setNom('Assis')->setCapaciteTotale(10)->setEstDefaut(true);
        $this->em->persist($config);

        $zone = (new Zone())->setConfiguration($config)->setNom('Orchestre')->setCode('ORCH')->setCapacite(1)->setEstNumerotee(true);
        $this->em->persist($zone);

        $this->place = (new Place())->setZone($zone)->setRangee('A')->setNumero(1)->setCode('ORCH-A01')->setPosX(1)->setPosY(1);
        $this->em->persist($this->place);

        $this->tarifPlein = (new Tarif())
            ->setCode('PLEIN')
            ->setLibelle('Tarif Plein')
            ->setRolesAutorises(['ROLE_CLIENT', 'ROLE_GUICHETIER', 'ROLE_ADMIN'])
            ->setQuantiteMin(1);
        $this->em->persist($this->tarifPlein);

        $evt = (new Evenement())
            ->setTitre('Spectacle WebTest')
            ->setDescription('Test complet')
            ->setCategorie(CategorieEvenement::THEATRE)
            ->setDureeMinutes(90);
        $this->em->persist($evt);

        $this->representation = (new Representation())
            ->setEvenement($evt)
            ->setConfigurationSalle($config)
            ->setDateHeure(new \DateTimeImmutable('+5 days 20:00'))
            ->setStatut(StatutRepresentation::OUVERTE);
        $this->em->persist($this->representation);

        $this->em->persist(
            (new TarifRepresentation())
                ->setRepresentation($this->representation)
                ->setZone($zone)
                ->setTarif($this->tarifPlein)
                ->setPrixCentimes(18000)
        );

        $this->em->flush();
    }

    /** @param list<string> $roles */
    private function createUser(UserPasswordHasherInterface $hasher, string $email, array $roles): Utilisateur
    {
        $u = (new Utilisateur())->setEmail($email)->setNom('Test')->setPrenom('User')->setRoles($roles);
        $u->setPassword($hasher->hashPassword($u, 'Secret123!'));
        $this->em->persist($u);

        return $u;
    }

    public function testControleAccesParRole(): void
    {
        $this->client->request('GET', '/');
        $this->assertResponseIsSuccessful();

        $this->client->loginUser($this->userClient);
        $this->client->request('GET', '/admin');
        $this->assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/guichet');
        $this->assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->userGuichet);
        $this->client->request('GET', '/guichet');
        $this->assertResponseIsSuccessful();
        $this->client->request('GET', '/admin');
        $this->assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->userAdmin);
        $this->client->request('GET', '/admin');
        $this->assertResponseIsSuccessful();
    }

    public function testParcoursAchatCompletEtTelechargementBilletPdf(): void
    {
        $this->client->loginUser($this->userClient);

        $crawler = $this->client->request('GET', '/representations/' . $this->representation->getId() . '/reserver');
        $this->assertResponseIsSuccessful();

        $token = $crawler->filter('input[name="_token"]')->attr('value');

        $this->client->request('POST', '/representations/' . $this->representation->getId() . '/reserver', [
            '_token' => $token,
            'tarif_id' => $this->tarifPlein->getId(),
            'places' => [$this->place->getId()],
        ]);

        $this->assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        $payToken = $crawler->filter('input[name="_token"]')->attr('value');
        $this->client->submitForm('Confirmer et payer (180,00 MAD)', [
            '_token' => $payToken,
            'mode' => 'CARTE',
        ]);

        $this->assertResponseRedirects();
        $crawler = $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        $pdfLink = $crawler->selectLink('PDF')->attr('href');
        $this->assertNotEmpty($pdfLink);

        $this->client->request('GET', $pdfLink);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());
    }
}
