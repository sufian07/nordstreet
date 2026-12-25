<?php

declare(strict_types=1);

namespace App\Staff;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** One weekday in the working hours form, as "09:00". Both times empty means closed. */
final class DayInput
{
    // The form sends an empty time as an empty string.
    public ?string $opens = null {
        set => '' === $value ? null : $value;
    }
    public ?string $closes = null {
        set => '' === $value ? null : $value;
    }

    public function __construct(?string $opens = null, ?string $closes = null)
    {
        $this->opens = $opens;
        $this->closes = $closes;
    }

    #[Assert\Callback]
    public function check(ExecutionContextInterface $context): void
    {
        if ((null === $this->opens) !== (null === $this->closes)) {
            $context->buildViolation('Fill in both times, or leave both empty.')->atPath('closes')->addViolation();
        } elseif (null !== $this->opens && $this->opens >= $this->closes) {
            $context->buildViolation('The closing time must be after the opening time.')->atPath('closes')->addViolation();
        }
    }
}
