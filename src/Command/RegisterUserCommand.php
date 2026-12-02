<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Auth\RegistrationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:user:register', description: 'Registers a customer account')]
final class RegisterUserCommand extends Command
{
    public function __construct(
        private readonly RegistrationService $registrationService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED)
            ->addOption('password', null, InputOption::VALUE_REQUIRED)
            ->addOption('first-name', null, InputOption::VALUE_REQUIRED)
            ->addOption('last-name', null, InputOption::VALUE_REQUIRED)
            ->addOption('phone', null, InputOption::VALUE_OPTIONAL);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = (string) $input->getOption('email');
        $password = (string) $input->getOption('password');
        $firstName = (string) $input->getOption('first-name');
        $lastName = (string) $input->getOption('last-name');
        $phoneValue = $input->getOption('phone');
        $phone = is_string($phoneValue) && $phoneValue !== '' ? $phoneValue : null;

        try {
            $user = $this->registrationService->register($email, $password, $firstName, $lastName, $phone);
        } catch (\DomainException | \InvalidArgumentException $error) {
            $output->writeln('<error>Refused: '.$error->getMessage().'</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf('User <info>%s</info> registered with id %d', $user->getEmail(), (int) $user->getId()));

        return Command::SUCCESS;
    }
}
