<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** When someone works on one day of the week, in their own time zone. */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['staff_id', 'weekday'])]
class WorkingHours
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'hours')]
        #[ORM\JoinColumn(nullable: false)]
        private StaffMember $staff,
        #[ORM\Column(type: 'smallint')]
        private int $weekday,
        #[ORM\Column(type: 'smallint')]
        private int $opens,
        #[ORM\Column(type: 'smallint')]
        private int $closes,
    ) {
        if ($weekday < 1 || $weekday > 7) {
            throw new \InvalidArgumentException('A weekday is 1 to 7.');
        }
        $this->change($opens, $closes);
    }

    public function change(int $opens, int $closes): void
    {
        if ($opens < 0 || $closes > 1440 || $opens >= $closes) {
            throw new \InvalidArgumentException('The closing time must be after the opening time.');
        }
        $this->opens = $opens;
        $this->closes = $closes;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStaff(): StaffMember
    {
        return $this->staff;
    }

    public function getWeekday(): int
    {
        return $this->weekday;
    }

    public function getOpens(): int
    {
        return $this->opens;
    }

    public function getCloses(): int
    {
        return $this->closes;
    }
}
