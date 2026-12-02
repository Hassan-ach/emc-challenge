<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Booking;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, Booking>
 */
final class BookingVoter extends Voter
{
    public const CANCEL = 'BOOKING_CANCEL';
    public const REVIEW = 'BOOKING_REVIEW';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::CANCEL, self::REVIEW], true)
            && $subject instanceof Booking;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $isPassenger = $subject->getPassenger()?->getId() === $user->getId();
        $isDriver = $subject->getTrip()?->getDriver()?->getId() === $user->getId();

        return match ($attribute) {
            self::CANCEL => $isPassenger,
            self::REVIEW => $isPassenger || $isDriver,
            default => false,
        };
    }
}
