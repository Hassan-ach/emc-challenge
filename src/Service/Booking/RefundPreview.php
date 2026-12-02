<?php

declare(strict_types=1);

namespace App\Service\Booking;

final class RefundPreview
{
    public function __construct(
        public readonly int $percent,
        public readonly string $amount,
        public readonly string $label,
    ) {
    }
}
