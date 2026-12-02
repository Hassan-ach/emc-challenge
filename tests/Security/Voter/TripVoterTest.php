<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Admin;
use App\Entity\Trip;
use App\Entity\User;
use App\Security\Voter\TripVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class TripVoterTest extends TestCase
{
    public function testOwnerCanEditAndAdminCannotBook(): void
    {
        $voter = new TripVoter();
        $owner = new User();
        $this->setId($owner, 1);
        $other = new User();
        $this->setId($other, 2);
        $trip = new Trip();
        $trip->setDriver($owner);

        $ownerToken = new UsernamePasswordToken($owner, 'main', $owner->getRoles());
        $otherToken = new UsernamePasswordToken($other, 'main', $other->getRoles());
        $admin = new Admin();
        $adminToken = new UsernamePasswordToken($admin, 'main', $admin->getRoles());

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($ownerToken, $trip, [TripVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($otherToken, $trip, [TripVoter::EDIT]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($ownerToken, $trip, [TripVoter::BOOK]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($otherToken, $trip, [TripVoter::BOOK]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($adminToken, $trip, [TripVoter::BOOK]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($adminToken, $trip, [TripVoter::EDIT]));
    }

    private function setId(User $user, int $id): void
    {
        $ref = new \ReflectionProperty(User::class, 'id');
        $ref->setValue($user, $id);
    }
}
