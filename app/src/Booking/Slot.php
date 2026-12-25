<?php

declare(strict_types=1);

namespace App\Booking;

final readonly class Slot
{
    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {
    }

    /** The start as it appears in addresses, such as 20270111T0900Z. */
    public function key(): string
    {
        return $this->start->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THi\Z');
    }
}
