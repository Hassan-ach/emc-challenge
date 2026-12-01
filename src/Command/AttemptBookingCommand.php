<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Trip;
use App\Entity\User;
use App\Service\Booking\BookingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:booking:attempt', description: 'Attempts one booking through the single booking path')]
class AttemptBookingCommand extends Command
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('trip-id', null, InputOption::VALUE_REQUIRED)
            ->addOption('email', null, InputOption::VALUE_REQUIRED)
            ->addOption('from', null, InputOption::VALUE_REQUIRED)
            ->addOption('to', null, InputOption::VALUE_REQUIRED)
            ->addOption('seats', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $trip = $this->em->find(Trip::class, (int) $input->getOption('trip-id'));
        $passenger = $this->em->getRepository(User::class)->findOneBy([
            'email' => $input->getOption('email'),
        ]);

        if ($trip === null || $passenger === null) {
            $output->writeln('Unknown trip or passenger');

            return Command::FAILURE;
        }

        try {
            $booking = $this->bookingService->book(
                passenger: $passenger,
                trip: $trip,
                fromPosition: (int) $input->getOption('from'),
                toPosition: (int) $input->getOption('to'),
                seats: (int) $input->getOption('seats')
            );
        } catch (\DomainException | \InvalidArgumentException $error) {
            $output->writeln('Refused: '.$error->getMessage());

            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            'Booked %d seat(s) from position %d to %d for %s MAD',
            $booking->getSeats(),
            $booking->getFromPosition(),
            $booking->getToPosition(),
            $booking->getPrice()
        ));

        return Command::SUCCESS;
    }
}
