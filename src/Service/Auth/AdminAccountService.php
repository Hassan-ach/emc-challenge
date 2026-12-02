<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\Admin;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminAccountService
{
    private const MAX_PASSWORD_LENGTH = 256;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AccountCredentialsValidator $validator,
    ) {
    }

    public function create(string $email, string $plainPassword, string $displayName): Admin
    {
        $email = $this->validator->normalizeEmail($email);
        $this->validator->validatePassword($plainPassword);
        if (strlen($plainPassword) > self::MAX_PASSWORD_LENGTH) {
            throw new \InvalidArgumentException('The password is too long');
        }
        $displayName = $this->validator->requireName($displayName, 'display name');

        $taken = $this->em->getRepository(User::class)->findOneBy(['email' => $email]) !== null
            || $this->em->getRepository(Admin::class)->findOneBy(['email' => $email]) !== null;
        if ($taken) {
            throw new \DomainException('An account already exists with this email');
        }

        $admin = new Admin();
        $admin->setEmail($email);
        $admin->setDisplayName($displayName);
        $admin->setPassword($this->passwordHasher->hashPassword($admin, $plainPassword));

        $this->em->persist($admin);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            $this->em->detach($admin);

            throw new \DomainException('An account already exists with this email');
        }

        return $admin;
    }
}
