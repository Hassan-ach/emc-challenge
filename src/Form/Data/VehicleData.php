<?php

declare(strict_types=1);

namespace App\Form\Data;

use Symfony\Component\Validator\Constraints as Assert;

final class VehicleData
{
    #[Assert\NotBlank(message: 'La marque est obligatoire')]
    public string $brand = '';

    #[Assert\NotBlank(message: 'Le modèle est obligatoire')]
    public string $model = '';

    #[Assert\NotBlank(message: 'L’immatriculation est obligatoire')]
    public string $plate = '';

    #[Assert\Range(min: 2, max: 9)]
    public int $seats = 4;
}
