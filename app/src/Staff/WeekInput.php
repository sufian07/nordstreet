<?php

declare(strict_types=1);

namespace App\Staff;

use App\Entity\StaffMember;
use Symfony\Component\Validator\Constraints as Assert;

/** The working hours form. Weekdays are 1 for Monday to 7 for Sunday. */
final class WeekInput
{
    #[Assert\Choice(StaffMember::SLOT_LENGTHS)]
    public int $slotMinutes;

    /** @var array<int, DayInput> */
    #[Assert\Valid]
    public array $days = [];

    public static function from(StaffMember $staff): self
    {
        $week = new self();
        $week->slotMinutes = $staff->getSlotMinutes();
        for ($weekday = 1; $weekday <= 7; ++$weekday) {
            $hours = $staff->hoursOn($weekday);
            $week->days[$weekday] = null === $hours
                ? new DayInput()
                : new DayInput(self::time($hours->getOpens()), self::time($hours->getCloses()));
        }

        return $week;
    }

    public function applyTo(StaffMember $staff): void
    {
        $staff->setSlotMinutes($this->slotMinutes);
        foreach ($this->days as $weekday => $day) {
            if (null === $day->opens || null === $day->closes) {
                $staff->close($weekday);
            } else {
                $staff->open($weekday, self::minutes($day->opens), self::minutes($day->closes));
            }
        }
    }

    private static function time(int $minutes): string
    {
        return \sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }
}
