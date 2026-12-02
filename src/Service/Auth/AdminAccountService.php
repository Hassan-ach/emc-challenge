<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\Admin;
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

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $taken = $connection->fetchOne('SELECT id FROM `user` WHERE email = ? FOR UPDATE', [$email]) !== false
                || $connection->fetchOne('SELECT id FROM admin WHERE email = ? FOR UPDATE', [$email]) !== false;
            if ($taken) {
                throw new \DomainException('An account already exists with this email');
            }

            $admin = new Admin();
            $admin->setEmail($email);
            $admin->setDisplayName($displayName);
            $admin->setPassword($this->passwordHasher->hashPassword($admin, $plainPassword));

            $this->em->persist($admin);
            $this->em->flush();
            $connection->commit();

            return $admin;
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }
}
