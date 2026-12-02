<?php

declare(strict_types=1);

namespace App\Form\Data;

use Symfony\Component\Validator\Constraints as Assert;

final class RegistrationData
{
    #[Assert\NotBlank(message: 'Le prénom est obligatoire')]
    public string $firstName = '';

    #[Assert\NotBlank(message: 'Le nom est obligatoire')]
    public string $lastName = '';

    #[Assert\NotBlank(message: 'L’e-mail est obligatoire')]
    #[Assert\Email(message: 'Saisissez un e-mail valide')]
    public string $email = '';

    public ?string $phone = null;

    #[Assert\NotBlank(message: 'Le mot de passe est obligatoire')]
    #[Assert\Length(min: 8, minMessage: 'Le mot de passe doit contenir au moins 8 caractères')]
    public string $plainPassword = '';
}
