<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Admin;
use App\Entity\User;
use Symfony\Component\Security\Core\User\UserInterface;

final class NavAccount
{
    public function label(UserInterface $user): ?string
    {
        if ($user instanceof User) {
            $name = trim($user->getDisplayName());

            return $name !== '' ? $name : null;
        }

        if ($user instanceof Admin) {
            $name = trim((string) $user->getDisplayName());

            return $name !== '' ? $name : null;
        }

        return null;
    }
}