<?php

declare(strict_types=1);

namespace App\Booking;

use Symfony\Component\Validator\Constraints as Assert;

/** Filled in by the booking form. */
final class CustomerDetails
{
    #[Assert\NotBlank(message: 'Please tell us your name.')]
    #[Assert\Length(max: 100)]
    public ?string $name = null;

    #[Assert\NotBlank(message: 'We need an email address to send the confirmation to.')]
    #[Assert\Email(message: 'This does not look like an email address.')]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: 500)]
    public ?string $note = null;
}
