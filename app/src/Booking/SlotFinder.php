<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\StaffMember;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Works out which appointments are free. Free slots are never stored, only calculated. */
final readonly class SlotFinder
{
    public const int NOTICE_HOURS = 2;
    public const int DAYS_AHEAD = 60;

    public function __construct(private EntityManagerInterface $em, private ClockInterface $clock)
    {
    }

    /**
     * Free slots on a number of days, starting from a date in the staff member's time zone.
     *
     * @return list<Slot>
     */
    public function free(StaffMember $staff, \DateTimeImmutable $firstDay, int $days): array
    {
        $now = $this->clock->now();
        $earliest = $now->modify('+'.self::NOTICE_HOURS.' hours');
        $latest = $now->modify('+'.self::DAYS_AHEAD.' days');

        $slots = [];
        for ($i = 0; $i < $days; ++$i) {
            $date = $firstDay->modify("+$i days")->format('Y-m-d');
            foreach (self::onDate($staff, $date) as $slot) {
                if ($slot->start >= $earliest && $slot->start <= $latest) {
                    $slots[] = $slot;
                }
            }
        }
        if ([] === $slots) {
            return [];
        }

        $taken = $this->taken($staff, $slots[0]->start, $slots[array_key_last($slots)]->end);

        return array_values(array_filter($slots, static fn (Slot $slot) => !array_any(
            $taken,
            // Compares whole periods, because the appointment length may have changed since.
            static fn (Slot $other) => $other->start < $slot->end && $other->end > $slot->start,
        )));
    }

    public function find(StaffMember $staff, \DateTimeImmutable $start): ?Slot
    {
        $day = $start->setTimezone($staff->getTimezone());

        return array_find($this->free($staff, $day, 1), static fn (Slot $slot) => $slot->start->getTimestamp() === $start->getTimestamp());
    }

    /**
     * Every slot on one date, free or not.
     *
     * @return list<Slot>
     */
    public static function onDate(StaffMember $staff, string $date): array
    {
        $zone = $staff->getTimezone();
        $hours = $staff->hoursOn((int) new \DateTimeImmutable($date)->format('N'));
        if (null === $hours) {
            return [];
        }

        $slots = [];
        $length = $staff->getSlotMinutes();
        for ($minute = $hours->getOpens(); $minute + $length <= $hours->getCloses(); $minute += $length) {
            $time = \sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
            $start = new \DateTimeImmutable("$date $time", $zone);
            if ($start->format('H:i') !== $time) {
                continue; // The clocks went forward, so this time does not exist today.
            }
            $previous = end($slots);
            if ($previous && $start < $previous->end) {
                continue; // The previous slot ran across the clock change and into this one.
            }
            // Added to the timestamp, so a slot is always the full length, even over a clock change.
            $slots[] = new Slot($start, $start->setTimestamp($start->getTimestamp() + $length * 60));
        }

        return $slots;
    }

    /** @return list<Slot> */
    private function taken(StaffMember $staff, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $utc = new \DateTimeZone('UTC');
        $rows = $this->em->createQuery(
            'SELECT b.startsAt, b.endsAt FROM App\Entity\Booking b
             WHERE b.staff = :staff AND b.active = true AND b.startsAt < :to AND b.endsAt > :from'
        )
            ->setParameter('staff', $staff)
            ->setParameter('from', $from->setTimezone($utc), 'datetime_immutable')
            ->setParameter('to', $to->setTimezone($utc), 'datetime_immutable')
            ->getArrayResult();

        return array_values(array_map(static fn (array $row) => new Slot($row['startsAt'], $row['endsAt']), $rows));
    }
}
