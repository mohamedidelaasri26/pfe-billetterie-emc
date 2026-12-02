<?php

namespace App\Command;

use App\Service\ReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:reservations:expirer',
    description: 'Libère les places des réservations temporaires expirées.',
)]
class ExpirerReservationsCommand extends Command
{
    public function __construct(
        private readonly ReservationService $reservationService,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $count = $this->reservationService->expirerReservationsObsoletes();
        $io->success(sprintf('%d réservation(s) expirée(s) libérée(s).', $count));

        return Command::SUCCESS;
    }
}
