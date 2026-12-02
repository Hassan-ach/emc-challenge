<?php

declare(strict_types=1);

namespace App\Service\Auth;

final class AccountCredentialsValidator
{
    private const MIN_PASSWORD_LENGTH = 8;
    private const MAX_EMAIL_LENGTH = 180;
    private const MAX_NAME_LENGTH = 100;

    public function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if (strlen($email) > self::MAX_EMAIL_LENGTH) {
            throw new \InvalidArgumentException('The email is too long');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('A valid email is required');
        }

        return $email;
    }

    public function validatePassword(string $plainPassword): void
    {
        if (strlen($plainPassword) < self::MIN_PASSWORD_LENGTH) {
            throw new \InvalidArgumentException(sprintf(
                'The password must hold at least %d characters',
                self::MIN_PASSWORD_LENGTH
            ));
        }
    }

    public function requireName(string $name, string $field): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException(sprintf('The %s is required', $field));
        }
        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new \InvalidArgumentException(sprintf('The %s is too long', $field));
        }

        return $name;
    }
}
