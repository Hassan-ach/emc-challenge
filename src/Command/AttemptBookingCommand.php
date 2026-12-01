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
final class AttemptBookingCommand extends Command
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
        $options = $this->numericOptions($input);
        if ($options === null) {
            $this->error($output, 'Trip, positions and seats must be numeric');

            return Command::FAILURE;
        }

        $trip = $this->em->find(Trip::class, $options['trip-id']);
        $passenger = $this->em->getRepository(User::class)->findOneBy([
            'email' => $input->getOption('email'),
        ]);

        if ($trip === null || $passenger === null) {
            $this->error($output, 'Unknown trip or passenger');

            return Command::FAILURE;
        }

        try {
            $booking = $this->bookingService->book(
                passenger: $passenger,
                trip: $trip,
                fromPosition: $options['from'],
                toPosition: $options['to'],
                seats: $options['seats']
            );
        } catch (\DomainException | \InvalidArgumentException $error) {
            $this->error($output, 'Refused: '.$error->getMessage());

            return Command::FAILURE;
        } catch (\Throwable $error) {
            $this->error($output, 'Failed: '.$error->getMessage());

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

    /** @return array{trip-id: int, from: int, to: int, seats: int}|null */
    private function numericOptions(InputInterface $input): ?array
    {
        $options = [];
        foreach (['trip-id', 'from', 'to', 'seats'] as $name) {
            $value = (string) $input->getOption($name);
            if (!is_numeric($value)) {
                return null;
            }
            $options[$name] = (int) $value;
        }

        return $options;
    }

    private function error(OutputInterface $output, string $message): void
    {
        if ($output instanceof \Symfony\Component\Console\Output\ConsoleOutput) {
            $output->getErrorOutput()->writeln($message);

            return;
        }
        $output->writeln($message);
    }
}
