<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RegistrationService
{
    private const MAX_PHONE_LENGTH = 30;
    private const MAX_PASSWORD_LENGTH = 256;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly AccountCredentialsValidator $validator,
    ) {
    }

    public function register(
        string $email,
        string $plainPassword,
        string $firstName,
        string $lastName,
        ?string $phone = null,
    ): User {
        $email = $this->validator->normalizeEmail($email);
        $this->validator->validatePassword($plainPassword);
        if (strlen($plainPassword) > self::MAX_PASSWORD_LENGTH) {
            throw new \InvalidArgumentException('The password is too long');
        }
        $firstName = $this->validator->requireName($firstName, 'first name');
        $lastName = $this->validator->requireName($lastName, 'last name');
        $phone = $phone === null ? null : trim($phone);
        if ($phone !== null && mb_strlen($phone) > self::MAX_PHONE_LENGTH) {
            throw new \InvalidArgumentException('The phone number is too long');
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $this->assertEmailAvailable($connection, $email);

            $user = new User();
            $user->setEmail($email);
            $user->setFirstName($firstName);
            $user->setLastName($lastName);
            $user->setPhone($phone);
            $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));

            $this->em->persist($user);
            $this->em->flush();
            $connection->commit();

            return $user;
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    private function assertEmailAvailable($connection, string $email): void
    {
        $taken = $connection->fetchOne('SELECT id FROM `user` WHERE email = ? FOR UPDATE', [$email]) !== false
            || $connection->fetchOne('SELECT id FROM admin WHERE email = ? FOR UPDATE', [$email]) !== false;
        if ($taken) {
            throw new \DomainException('An account already exists with this email');
        }
    }
}
