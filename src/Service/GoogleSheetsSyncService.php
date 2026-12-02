<?php

namespace App\Service;

use App\Entity\Commande;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class GoogleSheetsSyncService
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(bool:GOOGLE_SHEETS_ENABLED)%')]
        private readonly bool $enabled = false,
        #[Autowire('%env(string:GOOGLE_SHEETS_SPREADSHEET_ID)%')]
        private readonly string $spreadsheetId = '',
        #[Autowire('%env(string:GOOGLE_SHEETS_RANGE)%')]
        private readonly string $range = 'Ventes!A:I',
        #[Autowire('%env(string:GOOGLE_SHEETS_CREDENTIALS_PATH)%')]
        private readonly string $credentialsPath = '',
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->enabled
            && $this->spreadsheetId !== ''
            && $this->credentialsPath !== ''
            && is_file($this->credentialsPath);
    }

    /**
     * Formate une commande en ligne tabulaire prête pour Google Sheets.
     *
     * @return list<string|int|float>
     */
    public function formaterLigneCommande(Commande $commande): array
    {
        $premierBillet = $commande->getBillets()->first();
        $evenement = $premierBillet ? ($premierBillet->getRepresentation()?->getEvenement()?->getTitre() ?? '') : '';
        $dateRep = $premierBillet ? ($premierBillet->getRepresentation()?->getDateHeure()->format('Y-m-d H:i') ?? '') : '';
        $acheteur = $commande->getClient()?->getEmail() ?? 'Guichet anonyme';

        return [
            $commande->getReference(),
            $commande->getCreatedAt()->format('Y-m-d H:i:s'),
            $commande->getStatut()->value,
            $commande->getCanal()->value,
            $acheteur,
            $evenement,
            $dateRep,
            $commande->getBillets()->count(),
            round($commande->getMontantTotal() / 100, 2),
        ];
    }

    /**
     * Envoie une mise à jour de commande vers Google Sheets (ou journalise proprement en mode fallback).
     */
    public function synchroniserCommande(Commande $commande): bool
    {
        $ligne = $this->formaterLigneCommande($commande);

        if (!$this->isConfigured()) {
            $this->logger->info('Google Sheets (mode fallback local) : ligne prête pour synchronisation.', [
                'reference' => $commande->getReference(),
                'ligne' => $ligne,
            ]);

            return false;
        }

        try {
            $token = $this->obtenirAccessToken();
            $url = sprintf(
                'https://sheets.googleapis.com/v4/spreadsheets/%s/values/%s:append?valueInputOption=USER_ENTERED',
                rawurlencode($this->spreadsheetId),
                rawurlencode($this->range)
            );

            $response = $this->httpClient->request('POST', $url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                ],
                'json' => [
                    'values' => [$ligne],
                ],
            ]);

            if ($response->getStatusCode() >= 400) {
                $this->logger->error('Erreur HTTP lors de la synchronisation Google Sheets.', [
                    'status' => $response->getStatusCode(),
                    'reference' => $commande->getReference(),
                ]);

                return false;
            }

            $this->logger->info('Commande synchronisée vers Google Sheets.', [
                'reference' => $commande->getReference(),
            ]);

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Échec synchronisation Google Sheets : ' . $e->getMessage(), [
                'reference' => $commande->getReference(),
            ]);

            return false;
        }
    }

    private function obtenirAccessToken(): string
    {
        $json = json_decode((string) file_get_contents($this->credentialsPath), true, 512, JSON_THROW_ON_ERROR);
        $clientEmail = $json['client_email'] ?? throw new \RuntimeException('client_email manquant dans le JSON Google.');
        $privateKey = $json['private_key'] ?? throw new \RuntimeException('private_key manquante dans le JSON Google.');

        $now = time();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64UrlEncode(json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/spreadsheets',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $signingInput = $header . '.' . $claims;
        $signature = '';
        if (!openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Impossible de signer le JWT Google.');
        }

        $jwt = $signingInput . '.' . $this->base64UrlEncode($signature);

        $tokenResponse = $this->httpClient->request('POST', 'https://oauth2.googleapis.com/token', [
            'body' => [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ],
        ]);

        $data = $tokenResponse->toArray();

        return $data['access_token'] ?? throw new \RuntimeException('access_token absent de la réponse OAuth2 Google.');
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
