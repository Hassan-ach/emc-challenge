<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Admin;
use App\Service\Settings\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:setting:update', description: 'Updates the platform settings (administrator only)')]
final class UpdateSettingCommand extends Command
{
    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Email of an existing administrator')
            ->addOption('suggested', null, InputOption::VALUE_REQUIRED, 'Suggested price per km in MAD')
            ->addOption('min', null, InputOption::VALUE_REQUIRED, 'Minimum price per km in MAD')
            ->addOption('max', null, InputOption::VALUE_REQUIRED, 'Maximum price per km in MAD')
            ->addOption('time-margin', null, InputOption::VALUE_REQUIRED, 'Display margin for intermediate stops, in minutes')
            ->addOption('auto-complete-after', null, InputOption::VALUE_REQUIRED, 'Grace period before automatic completion, in minutes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = strtolower(trim((string) $input->getArgument('email')));
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['email' => $email]);
        if ($admin === null) {
            $output->writeln('<error>Unknown administrator: '.$email.'</error>');

            return Command::FAILURE;
        }

        foreach (['suggested', 'min', 'max'] as $name) {
            if ($input->getOption($name) === null) {
                $output->writeln('<error>The --'.$name.' option is required</error>');

                return Command::FAILURE;
            }
        }
        $minutes = [];
        foreach (['time-margin', 'auto-complete-after'] as $name) {
            $value = $input->getOption($name);
            if ($value === null || !ctype_digit((string) $value)) {
                $output->writeln('<error>The --'.$name.' option must be a whole number of minutes</error>');

                return Command::FAILURE;
            }
            $minutes[$name] = (int) $value;
        }

        try {
            $setting = $this->settingsService->update(
                (string) $input->getOption('suggested'),
                (string) $input->getOption('min'),
                (string) $input->getOption('max'),
                $minutes['time-margin'],
                $minutes['auto-complete-after']
            );
        } catch (\DomainException | \InvalidArgumentException | \RuntimeException $error) {
            $output->writeln('<error>Refused: '.$error->getMessage().'</error>');

            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            'Settings updated: suggested %s MAD/km, corridor %s–%s MAD/km, margin %d min, grace %d min',
            $setting->getSuggestedPricePerKm(),
            $setting->getMinPricePerKm(),
            $setting->getMaxPricePerKm(),
            $setting->getTimeMarginMinutes(),
            $setting->getAutoCompleteAfterMinutes()
        ));

        return Command::SUCCESS;
    }
}
