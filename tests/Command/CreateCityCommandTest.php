<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\Admin;
use App\Entity\City;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateCityCommandTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testCreatesACityForAnAdministrator(): void
    {
        $this->createAdmin('city-admin@example.com');

        $code = $this->runCommand('city-admin@example.com', 'Inezgane', '30.349', '-9.544');

        self::assertSame(0, $code);
        $city = $this->em->getRepository(City::class)->findOneBy(['name' => 'Inezgane']);
        self::assertNotNull($city);
        self::assertSame('30.349000', $city->getLatitude());
    }

    public function testRefusesAnUnknownAdministrator(): void
    {
        $code = $this->runCommand('ghost-admin@example.com', 'Inezgane', '30.349', '-9.544');

        self::assertSame(1, $code);
        self::assertNull($this->em->getRepository(City::class)->findOneBy(['name' => 'Inezgane']));
    }

    public function testRefusesADuplicateCity(): void
    {
        $this->createAdmin('city-admin2@example.com');
        $this->runCommand('city-admin2@example.com', 'Inezgane', '30.349', '-9.544');

        $code = $this->runCommand('city-admin2@example.com', 'Inezgane', '30.349', '-9.544');

        self::assertSame(1, $code);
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

    private function runCommand(string $email, string $name, string $latitude, string $longitude): int
    {
        $application = new Application(self::$kernel);
        $command = $application->find('app:city:create');
        $tester = new CommandTester($command);

        return $tester->execute([
            'email' => $email,
            'name' => $name,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ]);
    }
}
