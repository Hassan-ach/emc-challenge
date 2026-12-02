<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RegistrationService
{
    private const MIN_PASSWORD_LENGTH = 8;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function register(
        string $email,
        string $plainPassword,
        string $firstName,
        string $lastName,
        ?string $phone = null,
    ): User {
        $email = strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('A valid email is required');
        }
        if (strlen($plainPassword) < self::MIN_PASSWORD_LENGTH) {
            throw new \InvalidArgumentException(sprintf(
                'The password must hold at least %d characters',
                self::MIN_PASSWORD_LENGTH
            ));
        }
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        if ($firstName === '' || $lastName === '') {
            throw new \InvalidArgumentException('First and last names are required');
        }
        $phone = $phone === null ? null : trim($phone);
        if ($phone !== null && mb_strlen($phone) > 30) {
            throw new \InvalidArgumentException('The phone number is too long');
        }

        $existing = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($existing !== null) {
            throw new \DomainException('An account already exists with this email');
        }

        $user = new User();
        $user->setEmail($email);
        $user->setFirstName($firstName);
        $user->setLastName($lastName);
        $user->setPhone($phone);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
