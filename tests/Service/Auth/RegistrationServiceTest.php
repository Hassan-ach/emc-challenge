<?php

namespace App\Tests\Service\Auth;

use App\Entity\Admin;
use App\Entity\User;
use App\Service\Auth\RegistrationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RegistrationServiceTest extends KernelTestCase
{
    private RegistrationService $service;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->service = $container->get(RegistrationService::class);
        $this->em = $container->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testRegisterPersistsAUserWithHashedPassword(): void
    {
        $user = $this->service->register(
            'new-passenger@example.com',
            'long-enough-pass',
            'Amine',
            'Berrada',
            '0612345678'
        );

        $stored = $this->em->find(User::class, $user->getId());
        self::assertNotNull($stored);
        self::assertSame('new-passenger@example.com', $stored->getEmail());
        self::assertSame('Amine', $stored->getFirstName());
        self::assertSame('Berrada', $stored->getLastName());
        self::assertSame('0612345678', $stored->getPhone());
        self::assertNotSame('long-enough-pass', $stored->getPassword());
        self::assertTrue(password_verify('long-enough-pass', (string) $stored->getPassword()));
        self::assertTrue($stored->isActive());
    }

    public function testRegisterLowercasesTheEmail(): void
    {
        $user = $this->service->register('Mixed.Case@Example.COM', 'long-enough-pass', 'Amine', 'Berrada');

        self::assertSame('mixed.case@example.com', $user->getEmail());
    }

    public function testRegisterRejectsAnEmailAlreadyUsed(): void
    {
        $this->service->register('dup@example.com', 'long-enough-pass', 'Amine', 'Berrada');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('An account already exists with this email');
        $this->service->register('dup@example.com', 'another-pass-123', 'Other', 'Person');
    }

    public function testRegisterRejectsAnEmailUsedByAnAdmin(): void
    {
        $admin = new Admin();
        $admin->setEmail('staff@example.com');
        $admin->setDisplayName('Ops');
        $admin->setPassword('irrelevant');
        $this->em->persist($admin);
        $this->em->flush();
        $this->em->clear();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('An account already exists with this email');
        $this->service->register('staff@example.com', 'long-enough-pass', 'Amine', 'Berrada');
    }

    public function testRegisterRejectsATooLongEmail(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The email is too long');
        $this->service->register(str_repeat('a', 170).'@example.com', 'long-enough-pass', 'Amine', 'Berrada');
    }

    public function testRegisterRejectsATooLongFirstName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->register('longname@example.com', 'long-enough-pass', str_repeat('a', 101), 'Berrada');
    }

    public function testRegisterRejectsATooLongPassword(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The password is too long');
        $this->service->register('longpass@example.com', str_repeat('a', 257), 'Amine', 'Berrada');
    }

    public function testRegisterRejectsAnInvalidEmail(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->register('not-an-email', 'long-enough-pass', 'Amine', 'Berrada');
    }

    public function testRegisterRejectsAShortPassword(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The password must hold at least 8 characters');
        $this->service->register('short-pass@example.com', 'short', 'Amine', 'Berrada');
    }

    public function testRegisterRejectsBlankFirstName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->register('blank-name@example.com', 'long-enough-pass', '   ', 'Berrada');
    }

    public function testRegisterRejectsBlankLastName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->register('blank-last@example.com', 'long-enough-pass', 'Amine', '');
    }

    public function testRegisterRejectsATooLongPhone(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->register('phone@example.com', 'long-enough-pass', 'Amine', 'Berrada', '012345678901234567890123456789012');
    }
}
