<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form\Data;

use App\Form\Data\BookingData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class BookingDataTest extends TestCase
{
    public function testDropOffMustFollowBoarding(): void
    {
        $data = new BookingData();
        $data->fromPosition = 2;
        $data->toPosition = 0;

        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($data);

        self::assertGreaterThan(0, $violations->count());
        self::assertSame('error.booking.order', $violations->get(0)->getMessage());
    }

    public function testValidPortionPassesValidation(): void
    {
        $data = new BookingData();
        $data->fromPosition = 0;
        $data->toPosition = 2;

        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate($data);

        self::assertCount(0, $violations);
    }
}