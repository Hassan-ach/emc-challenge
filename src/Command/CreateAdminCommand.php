<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Admin;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:admin:create', description: 'Creates an administrator account')]
final class CreateAdminCommand extends Command
{
    private const MIN_PASSWORD_LENGTH = 8;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED)
            ->addOption('password', null, InputOption::VALUE_REQUIRED)
            ->addOption('display-name', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = strtolower(trim((string) $input->getOption('email')));
        $password = (string) $input->getOption('password');
        $displayName = trim((string) $input->getOption('display-name'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $output->writeln('<error>Refused: a valid email is required</error>');

            return Command::FAILURE;
        }
        if (strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $output->writeln('<error>Refused: the password must hold at least 8 characters</error>');

            return Command::FAILURE;
        }
        if ($displayName === '') {
            $output->writeln('<error>Refused: the display name is required</error>');

            return Command::FAILURE;
        }

        if ($this->em->getRepository(Admin::class)->findOneBy(['email' => $email]) !== null) {
            $output->writeln('<error>Refused: an administrator already exists with this email</error>');

            return Command::FAILURE;
        }

        $admin = new Admin();
        $admin->setEmail($email);
        $admin->setDisplayName($displayName);
        $admin->setPassword($this->passwordHasher->hashPassword($admin, $password));

        $this->em->persist($admin);
        $this->em->flush();

        $output->writeln(sprintf('Admin <info>%s</info> created with id %d', $admin->getEmail(), (int) $admin->getId()));

        return Command::SUCCESS;
    }
}
