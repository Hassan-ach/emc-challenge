<?php

declare(strict_types=1);

namespace App\Entity;

enum TripAdminLifecycle: string
{
    case Published = 'published';
    case Finished = 'finished';
    case Cancelled = 'cancelled';
}