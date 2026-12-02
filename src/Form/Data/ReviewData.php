<?php

declare(strict_types=1);

namespace App\Form\Data;

use Symfony\Component\Validator\Constraints as Assert;

final class ReviewData
{
    #[Assert\Range(min: 1, max: 5)]
    public int $rating = 5;

    #[Assert\Length(max: 500)]
    public ?string $comment = null;
}
