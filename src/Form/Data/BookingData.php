<?php

declare(strict_types=1);

namespace App\Form\Data;

use Symfony\Component\Validator\Constraints as Assert;

final class BookingData
{
    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual(0)]
    public int $fromPosition = 0;

    #[Assert\NotNull]
    #[Assert\Positive]
    public int $toPosition = 1;

    #[Assert\Range(min: 1, max: 4)]
    public int $seats = 1;
}
