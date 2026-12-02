<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Trip;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, Trip>
 */
final class TripVoter extends Voter
{
    public const EDIT = 'TRIP_EDIT';
    public const CANCEL = 'TRIP_CANCEL';
    public const COMPLETE = 'TRIP_COMPLETE';
    public const REPUBLISH = 'TRIP_REPUBLISH';
    public const MANIFEST = 'TRIP_MANIFEST';
    public const BOOK = 'TRIP_BOOK';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [
            self::EDIT,
            self::CANCEL,
            self::COMPLETE,
            self::REPUBLISH,
            self::MANIFEST,
            self::BOOK,
        ], true) && $subject instanceof Trip;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if ($attribute === self::BOOK) {
            return $user instanceof User && $subject->getDriver()?->getId() !== $user->getId();
        }

        if (!$user instanceof User) {
            return false;
        }

        $isOwner = $subject->getDriver()?->getId() === $user->getId();

        return match ($attribute) {
            self::EDIT, self::CANCEL, self::COMPLETE, self::REPUBLISH, self::MANIFEST => $isOwner,
            default => false,
        };
    }
}
