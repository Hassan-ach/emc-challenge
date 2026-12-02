<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Entity\Admin;
use App\Entity\User;
use App\Twig\NavAccount;
use PHPUnit\Framework\TestCase;

final class NavAccountTest extends TestCase
{
    public function testUserLabelUsesDisplayName(): void
    {
        $user = new User();
        $user->setFirstName('Sofia');
        $user->setLastName('Rider');
        $user->setEmail('sofia@example.com');
        $user->setPassword('x');

        self::assertSame('Sofia Rider', (new NavAccount())->label($user));
    }

    public function testAdminLabelUsesDisplayName(): void
    {
        $admin = new Admin();
        $admin->setEmail('admin@example.com');
        $admin->setPassword('x');
        $admin->setDisplayName('Opérateur');

        self::assertSame('Opérateur', (new NavAccount())->label($admin));
    }
}