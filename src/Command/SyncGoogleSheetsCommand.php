<?php

namespace App\Command;

use App\Enum\StatutCommande;
use App\Repository\CommandeRepository;
use App\Service\GoogleSheetsSyncService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:google-sheets:sync',
    description: 'Synchronise les commandes payées/remboursées vers Google Sheets.',
)]
class SyncGoogleSheetsCommand extends Command
{
    public function __construct(
        private readonly CommandeRepository $commandeRepository,
        private readonly GoogleSheetsSyncService $syncService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $commandes = $this->commandeRepository->findBy([
            'statut' => [StatutCommande::PAYEE, StatutCommande::REMBOURSEE],
        ], ['createdAt' => 'ASC']);

        $ok = 0;
        foreach ($commandes as $commande) {
            if ($this->syncService->synchroniserCommande($commande)) {
                ++$ok;
            }
        }

        if (!$this->syncService->isConfigured()) {
            $io->warning(sprintf(
                'Google Sheets est en mode fallback local (%d commande(s) préparée(s) dans les logs).',
                count($commandes)
            ));
        } else {
            $io->success(sprintf('%d / %d commande(s) synchronisée(s) vers Google Sheets.', $ok, count($commandes)));
        }

        return Command::SUCCESS;
    }
}
