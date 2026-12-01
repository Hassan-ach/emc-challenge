<?php

declare(strict_types=1);

namespace App\Entity;

enum TripStatus: string
{
    case Published = 'published';
    case Cancelled = 'cancelled';
}
