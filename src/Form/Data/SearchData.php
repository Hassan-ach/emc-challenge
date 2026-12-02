<?php

declare(strict_types=1);

namespace App\Form\Data;

use App\Entity\City;
use Symfony\Component\Validator\Constraints as Assert;

final class SearchData
{
    #[Assert\NotBlank(message: 'Choisissez une ville de départ')]
    public ?City $departure = null;

    #[Assert\NotBlank(message: 'Choisissez une ville d’arrivée')]
    public ?City $arrival = null;

    #[Assert\NotBlank(message: 'Choisissez une date')]
    public ?\DateTimeImmutable $date = null;
}
