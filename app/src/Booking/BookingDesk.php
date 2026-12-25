<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Booking;
use App\Entity\StaffMember;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

final readonly class BookingDesk
{
    public function __construct(
        private EntityManagerInterface $em,
        private SlotFinder $slots,
        private BookingMailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Books a slot and emails both sides. Returns the secret for the customer's link.
     *
     * Two people may press "book" at the same moment. Locking the staff member's row
     * makes the second one wait, and by then the slot is no longer free. A lock on the
     * slot itself is impossible, because a free slot has no row to lock.
     *
     * @throws SlotTaken
     */
    public function book(StaffMember $staff, \DateTimeImmutable $start, CustomerDetails $customer, \DateTimeZone $timezone): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');

        try {
            $booking = $this->em->wrapInTransaction(function () use ($staff, $start, $customer, $timezone, $token): Booking {
                $this->em->find(StaffMember::class, $staff->getId(), LockMode::PESSIMISTIC_WRITE);
                $slot = $this->slots->find($staff, $start) ?? throw new SlotTaken();
                $note = trim($customer->note ?? '');
                $booking = new Booking(
                    $staff,
                    $slot,
                    trim((string) $customer->name),
                    trim((string) $customer->email),
                    $timezone->getName(),
                    '' === $note ? null : $note,
                    $token,
                    $this->clock->now(),
                );
                $this->em->persist($booking);

                return $booking;
            });
        } catch (UniqueConstraintViolationException) {
            throw new SlotTaken();
        }

        // After the commit, so nobody is told about a booking that was not saved.
        $this->mailer->confirmed($booking, $token);

        return $token;
    }

    /** Returns false if it was already cancelled or has started. */
    public function cancel(Booking $booking): bool
    {
        $cancelled = $this->em->wrapInTransaction(function () use ($booking): bool {
            $now = $this->clock->now();
            $locked = $this->em->find(Booking::class, $booking->getId(), LockMode::PESSIMISTIC_WRITE);
            if (null === $locked || !$locked->canBeCancelled($now)) {
                return false;
            }
            $locked->cancel($now);

            return true;
        });
        if ($cancelled) {
            $this->mailer->cancelled($booking);
        }

        return $cancelled;
    }

    public function findByToken(#[\SensitiveParameter] string $token): ?Booking
    {
        return $this->em->getRepository(Booking::class)->findOneBy(['tokenHash' => Booking::hash($token)]);
    }
}
