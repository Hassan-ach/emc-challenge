<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\Admin;
use App\Entity\PlatformSetting;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class UpdateSettingCommandTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        if ($this->em->find(PlatformSetting::class, 1) === null) {
            $this->em->persist(PlatformSetting::defaults());
            $this->em->flush();
        }
        $this->createAdmin('settings-admin@example.com');
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        self::ensureKernelShutdown();
    }

    public function testUpdatesTheSettingsForAnAdministrator(): void
    {
        $code = $this->runCommand('settings-admin@example.com', [
            '--suggested' => '0.45',
            '--min' => '0.20',
            '--max' => '1.10',
            '--time-margin' => '25',
            '--auto-complete-after' => '80',
        ]);

        self::assertSame(0, $code);

        $setting = $this->em->find(PlatformSetting::class, 1);
        self::assertSame('0.450', $setting->getSuggestedPricePerKm());
        self::assertSame('0.200', $setting->getMinPricePerKm());
        self::assertSame('1.100', $setting->getMaxPricePerKm());
        self::assertSame(25, $setting->getTimeMarginMinutes());
        self::assertSame(80, $setting->getAutoCompleteAfterMinutes());
    }

    public function testRefusesAnUnknownAdministrator(): void
    {
        $code = $this->runCommand('ghost@example.com', [
            '--suggested' => '0.45',
            '--min' => '0.20',
            '--max' => '1.10',
            '--time-margin' => '25',
            '--auto-complete-after' => '80',
        ]);

        self::assertSame(1, $code);
    }

    public function testRefusesAnInvertedCorridor(): void
    {
        $code = $this->runCommand('settings-admin@example.com', [
            '--suggested' => '0.45',
            '--min' => '2.00',
            '--max' => '1.10',
            '--time-margin' => '25',
            '--auto-complete-after' => '80',
        ]);

        self::assertSame(1, $code);
        $setting = $this->em->find(PlatformSetting::class, 1);
        self::assertSame('0.250', $setting->getMinPricePerKm());
    }

    private function createAdmin(string $email): void
    {
        $admin = new Admin();
        $admin->setEmail($email);
        $admin->setDisplayName('Ops');
        $admin->setPassword('irrelevant');
        $this->em->persist($admin);
        $this->em->flush();
        $this->em->clear();
    }

    /** @param array<string, string> $options */
    private function runCommand(string $email, array $options): int
    {
        $application = new Application(self::$kernel);
        $command = $application->find('app:setting:update');
        $tester = new CommandTester($command);

        return $tester->execute([...$options, 'email' => $email]);
    }
}
