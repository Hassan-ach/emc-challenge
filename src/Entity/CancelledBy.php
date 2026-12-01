<?php

declare(strict_types=1);

namespace App\Entity;

enum CancelledBy: string
{
    case Passenger = 'passenger';
    case Driver = 'driver';
    case Admin = 'admin';
}
