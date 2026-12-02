<?php

namespace App\Tests\Service;

use App\Entity\Billet;
use App\Entity\Commande;
use App\Entity\Evenement;
use App\Entity\Place;
use App\Entity\Representation;
use App\Entity\Tarif;
use App\Entity\Utilisateur;
use App\Entity\Zone;
use App\Enum\CanalCommande;
use App\Enum\StatutBillet;
use App\Enum\StatutCommande;
use App\Service\GoogleSheetsSyncService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class GoogleSheetsSyncServiceTest extends TestCase
{
    public function testModeFallbackQuandNonConfigure(): void
    {
        $httpClient = new MockHttpClient();
        $service = new GoogleSheetsSyncService(
            $httpClient,
            new NullLogger(),
            false,
            '',
            'Ventes!A:I',
            ''
        );

        $commande = $this->creerCommandeExemple();
        $ligne = $service->formaterLigneCommande($commande);

        $this->assertFalse($service->isConfigured());
        $this->assertFalse($service->synchroniserCommande($commande));
        $this->assertCount(9, $ligne);
        $this->assertSame('CMD-TEST-001', $ligne[0]);
        $this->assertSame('PAYEE', $ligne[2]);
        $this->assertSame(180.0, $ligne[8]);
    }

    public function testSynchronisationAvecApiGoogleSheetsMockee(): void
    {
        $res = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($res);
        openssl_pkey_export($res, $privateKeyPem);

        $credFile = sys_get_temp_dir() . '/google-sa-test-' . uniqid('', true) . '.json';
        file_put_contents($credFile, json_encode([
            'client_email' => 'billetterie-bot@test-project.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
        ], JSON_THROW_ON_ERROR));

        $appels = [];
        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (&$appels): MockResponse {
            $appels[] = ['method' => $method, 'url' => $url, 'options' => $options];

            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return new MockResponse(json_encode(['access_token' => 'fake-oauth-token'], JSON_THROW_ON_ERROR));
            }

            return new MockResponse(json_encode(['updates' => ['updatedRows' => 1]], JSON_THROW_ON_ERROR));
        });

        try {
            $service = new GoogleSheetsSyncService(
                $httpClient,
                new NullLogger(),
                true,
                'spreadsheet-123',
                'Ventes!A:I',
                $credFile
            );

            $this->assertTrue($service->isConfigured());
            $ok = $service->synchroniserCommande($this->creerCommandeExemple());
            $this->assertTrue($ok);
            $this->assertCount(2, $appels);
            $this->assertStringContainsString('oauth2.googleapis.com/token', $appels[0]['url']);
            $this->assertStringContainsString('sheets.googleapis.com/v4/spreadsheets/spreadsheet-123/values/', $appels[1]['url']);
            $this->assertStringContainsString('Bearer fake-oauth-token', implode(' ', $appels[1]['options']['headers'] ?? []));
        } finally {
            @unlink($credFile);
        }
    }

    private function creerCommandeExemple(): Commande
    {
        $client = (new Utilisateur())->setEmail('sara@test.local')->setNom('El Amrani')->setPrenom('Sara');
        $evt = (new Evenement())->setTitre('Soirée Gnaoua');
        $rep = (new Representation())->setEvenement($evt)->setDateHeure(new \DateTimeImmutable('2026-12-10 20:30:00'));
        $zone = (new Zone())->setNom('Orchestre')->setCode('ORCH');
        $place = (new Place())->setZone($zone)->setCode('ORCH-A01');
        $tarif = (new Tarif())->setCode('PLEIN')->setLibelle('Tarif Plein');

        $commande = (new Commande())
            ->setReference('CMD-TEST-001')
            ->setClient($client)
            ->setCanal(CanalCommande::EN_LIGNE)
            ->setStatut(StatutCommande::PAYEE)
            ->setMontantTotal(18000);

        $billet = (new Billet())
            ->setRepresentation($rep)
            ->setPlace($place)
            ->setTarif($tarif)
            ->setPrixUnitaire(18000)
            ->setStatut(StatutBillet::VALIDE);
        $commande->addBillet($billet);

        return $commande;
    }
}
