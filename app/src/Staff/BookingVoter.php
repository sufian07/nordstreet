<?php

declare(strict_types=1);

namespace App\Staff;

use App\Entity\Booking;
use App\Entity\StaffMember;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Staff may manage their own bookings. Admins may manage everyone's.
 *
 * @extends Voter<string, Booking>
 */
final class BookingVoter extends Voter
{
    public const string MANAGE = 'MANAGE_BOOKING';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof Booking;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof StaffMember
            && ($user->isAdmin() || $user->getId() === $subject->getStaff()->getId());
    }
}
