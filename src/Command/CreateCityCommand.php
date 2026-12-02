<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Admin;
use App\Service\City\CityService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:city:create', description: 'Creates a city (administrator only)')]
final class CreateCityCommand extends Command
{
    public function __construct(
        private readonly CityService $cityService,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email of an existing administrator')
            ->addArgument('name', InputArgument::REQUIRED, 'City name (normalized)')
            ->addArgument('latitude', InputArgument::REQUIRED, 'Decimal latitude between -90 and 90')
            ->addArgument('longitude', InputArgument::REQUIRED, 'Decimal longitude between -180 and 180')
            ->addOption('region', null, InputOption::VALUE_OPTIONAL, 'Optional region name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = strtolower(trim((string) $input->getArgument('email')));
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['email' => $email]);
        if ($admin === null) {
            $output->writeln('<error>Unknown administrator: '.$email.'</error>');

            return Command::FAILURE;
        }

        $regionOption = $input->getOption('region');
        $region = is_string($regionOption) && $regionOption !== '' ? $regionOption : null;

        try {
            $city = $this->cityService->create(
                (string) $input->getArgument('name'),
                $region,
                (string) $input->getArgument('latitude'),
                (string) $input->getArgument('longitude')
            );
        } catch (\DomainException | \InvalidArgumentException | \Doctrine\DBAL\Exception\UniqueConstraintViolationException $error) {
            $output->writeln('<error>Refused: '.$error->getMessage().'</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf('City <info>%s</info> created with id %d', $city->getName(), (int) $city->getId()));

        return Command::SUCCESS;
    }
}
