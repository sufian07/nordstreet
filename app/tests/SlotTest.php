<?php

declare(strict_types=1);

namespace App\Tests;

use App\Booking\Slot;
use App\Booking\SlotFinder;
use App\Entity\StaffMember;
use PHPUnit\Framework\TestCase;

/** Which slots a day has. No database needed. */
final class SlotTest extends TestCase
{
    public function testFillsTheWorkingDay(): void
    {
        self::assertSame(['09:00', '09:45', '10:30'], $this->times($this->staff(45, 1, 9 * 60, 11 * 60 + 20), '2027-01-11'));
    }

    public function testHasNoSlotsOnADayOff(): void
    {
        self::assertSame([], $this->times($this->staff(30, 1, 540, 600), '2027-01-12'));
    }

    public function testSkipsTheHourThatDoesNotExistInSpring(): void
    {
        // Paris, 28 March 2027: the clocks jump from 02:00 to 03:00.
        $staff = $this->staff(30, 7, 60, 4 * 60);

        self::assertSame(['01:00', '01:30', '03:00', '03:30'], $this->times($staff, '2027-03-28'));
    }

    public function testASlotAcrossTheSpringChangeDoesNotOverlapTheNext(): void
    {
        // 01:45 plus 45 minutes is 03:30, so a slot cannot start at 03:15.
        $staff = $this->staff(45, 7, 60, 5 * 60);

        self::assertSame(['01:00', '01:45', '04:00'], $this->times($staff, '2027-03-28'));
        $this->assertNoOverlap($staff, '2027-03-28');
    }

    public function testEverySlotIsFullLengthInAutumn(): void
    {
        // Paris, 31 October 2027: 02:00 to 03:00 happens twice.
        $staff = $this->staff(60, 7, 60, 5 * 60);

        self::assertSame(['01:00', '02:00', '03:00', '04:00'], $this->times($staff, '2027-10-31'));
        $this->assertNoOverlap($staff, '2027-10-31');
    }

    private function assertNoOverlap(StaffMember $staff, string $date): void
    {
        $previous = null;
        foreach (SlotFinder::onDate($staff, $date) as $slot) {
            self::assertSame($staff->getSlotMinutes() * 60, $slot->end->getTimestamp() - $slot->start->getTimestamp());
            self::assertTrue(null === $previous || $slot->start >= $previous->end);
            $previous = $slot;
        }
    }

    /** @return list<string> */
    private function times(StaffMember $staff, string $date): array
    {
        return array_map(static fn (Slot $slot) => $slot->start->format('H:i'), SlotFinder::onDate($staff, $date));
    }

    private function staff(int $length, int $weekday, int $opens, int $closes): StaffMember
    {
        $staff = new StaffMember('Ana Example', 'ana', 'ana@example.com', 'Europe/Paris', slotMinutes: $length);
        $staff->open($weekday, $opens, $closes);

        return $staff;
    }
}
