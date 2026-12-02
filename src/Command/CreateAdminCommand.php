<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Auth\AdminAccountService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Helper\QuestionHelper;

#[AsCommand(name: 'app:admin:create', description: 'Creates an administrator account')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly AdminAccountService $adminAccountService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED)
            ->addOption('password', null, InputOption::VALUE_OPTIONAL)
            ->addOption('display-name', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = (string) $input->getOption('email');
        $displayName = (string) $input->getOption('display-name');

        $password = $this->resolvePassword($input, $output);
        if ($password === null) {
            return Command::FAILURE;
        }

        try {
            $admin = $this->adminAccountService->create($email, $password, $displayName);
        } catch (\DomainException | \InvalidArgumentException $error) {
            $output->writeln('<error>Refused: '.$error->getMessage().'</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf('Admin <info>%s</info> created with id %d', $admin->getEmail(), (int) $admin->getId()));

        return Command::SUCCESS;
    }

    private function resolvePassword(InputInterface $input, OutputInterface $output): ?string
    {
        $password = $input->getOption('password');
        if (is_string($password) && $password !== '') {
            return $password;
        }
        if (!$input->isInteractive()) {
            $output->writeln('<error>Provide --password or run the command interactively</error>');

            return null;
        }
        $question = new Question('Password: ');
        $question->setHidden(true);
        $helper = $this->getHelper('question');
        if (!$helper instanceof QuestionHelper) {
            return null;
        }

        return (string) $helper->ask($input, $output, $question);
    }
}
