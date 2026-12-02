<?php

namespace App\Tests\Command;

use App\Entity\Admin;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class AuthCommandsTest extends KernelTestCase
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

    public function testRegisterUserCommandCreatesAUser(): void
    {
        $output = $this->runCommand('app:user:register', [
            '--email' => 'cli-user@example.com',
            '--password' => 'long-enough-pass',
            '--first-name' => 'Amine',
            '--last-name' => 'Berrada',
            '--phone' => '0612345678',
        ]);

        self::assertSame(0, $output['code'], $output['text']);

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'cli-user@example.com']);
        self::assertNotNull($user);
        self::assertTrue(password_verify('long-enough-pass', (string) $user->getPassword()));
        self::assertSame('0612345678', $user->getPhone());
    }

    public function testRegisterUserCommandRefusesADuplicateEmail(): void
    {
        $this->runCommand('app:user:register', [
            '--email' => 'cli-dup@example.com',
            '--password' => 'long-enough-pass',
            '--first-name' => 'Amine',
            '--last-name' => 'Berrada',
        ]);

        $output = $this->runCommand('app:user:register', [
            '--email' => 'cli-dup@example.com',
            '--password' => 'another-pass-1',
            '--first-name' => 'Other',
            '--last-name' => 'Person',
        ]);

        self::assertSame(1, $output['code']);
        self::assertStringContainsString('already exists', $output['text']);
    }

    public function testCreateAdminCommandCreatesAnAdmin(): void
    {
        $output = $this->runCommand('app:admin:create', [
            '--email' => 'cli-admin@example.com',
            '--password' => 'long-enough-pass',
            '--display-name' => 'Ops Team',
        ]);

        self::assertSame(0, $output['code'], $output['text']);

        $admin = $this->em->getRepository(Admin::class)->findOneBy(['email' => 'cli-admin@example.com']);
        self::assertNotNull($admin);
        self::assertSame('Ops Team', $admin->getDisplayName());
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertTrue(password_verify('long-enough-pass', (string) $admin->getPassword()));
    }

    public function testCreateAdminCommandRefusesADuplicateEmail(): void
    {
        $this->runCommand('app:admin:create', [
            '--email' => 'cli-admin-dup@example.com',
            '--password' => 'long-enough-pass',
            '--display-name' => 'Ops Team',
        ]);

        $output = $this->runCommand('app:admin:create', [
            '--email' => 'cli-admin-dup@example.com',
            '--password' => 'another-pass-1',
            '--display-name' => 'Other Ops',
        ]);

        self::assertSame(1, $output['code']);
        self::assertStringContainsString('already exists', $output['text']);
    }

    public function testCreateAdminCommandRefusesAnEmailUsedByAUser(): void
    {
        $user = new User();
        $user->setEmail('human@example.com');
        $user->setFirstName('Amine');
        $user->setLastName('Berrada');
        $user->setPassword('x');
        $this->em->persist($user);
        $this->em->flush();
        $this->em->clear();

        $output = $this->runCommand('app:admin:create', [
            '--email' => 'human@example.com',
            '--password' => 'long-enough-pass',
            '--display-name' => 'Ops Team',
        ]);

        self::assertSame(1, $output['code']);
        self::assertStringContainsString('already exists', $output['text']);
        self::assertNull($this->em->getRepository(Admin::class)->findOneBy(['email' => 'human@example.com']));
    }

    public function testCreateAdminCommandRefusesAShortPassword(): void
    {
        $output = $this->runCommand('app:admin:create', [
            '--email' => 'cli-short@example.com',
            '--password' => 'short',
            '--display-name' => 'Ops Team',
        ]);

        self::assertSame(1, $output['code']);
        self::assertStringContainsString('at least 8', $output['text']);

        self::assertNull($this->em->getRepository(Admin::class)->findOneBy(['email' => 'cli-short@example.com']));
    }

    /** @param array<string, string> $options */
    private function runCommand(string $name, array $options): array
    {
        $application = new Application(self::$kernel);
        $command = $application->find($name);
        $tester = new CommandTester($command);
        $code = $tester->execute($options);

        return ['code' => $code, 'text' => $tester->getDisplay()];
    }
}
