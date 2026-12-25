<?php

declare(strict_types=1);

namespace App\Booking;

use App\Entity\Booking;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

final readonly class BookingMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire('%env(MAIL_FROM)%')]
        private string $from,
    ) {
    }

    public function confirmed(Booking $booking, #[\SensitiveParameter] string $token): void
    {
        $this->toCustomer($booking, 'Your appointment is booked', 'email/confirmed.txt.twig', ['token' => $token]);
        $this->toStaff($booking, 'New appointment: '.$booking->getCustomerName());
    }

    public function cancelled(Booking $booking): void
    {
        $this->toCustomer($booking, 'Your appointment is cancelled', 'email/cancelled.txt.twig');
        $this->toStaff($booking, 'Cancelled: '.$booking->getCustomerName());
    }

    /** @param array<string, string> $context */
    private function toCustomer(Booking $booking, string $subject, string $template, array $context = []): void
    {
        $this->send(
            new Address($booking->getCustomerEmail(), $booking->getCustomerName()),
            $subject,
            $template,
            ['booking' => $booking, 'zone' => $booking->getCustomerTimezone()] + $context,
        );
    }

    private function toStaff(Booking $booking, string $subject): void
    {
        $staff = $booking->getStaff();
        $this->send(new Address($staff->getEmail(), $staff->getName()), $subject, 'email/staff.txt.twig', [
            'booking' => $booking,
            'zone' => $staff->getTimezone(),
        ]);
    }

    /** @param array<string, mixed> $context */
    private function send(Address $to, string $subject, string $template, array $context): void
    {
        try {
            $this->mailer->send(new TemplatedEmail()->from($this->from)->to($to)->subject($subject)->textTemplate($template)->context($context));
        } catch (TransportExceptionInterface $e) {
            // The booking is already saved and the customer sees it on screen, so a
            // broken mail server must not turn a good booking into an error page.
            $this->logger->error('Could not send a booking email: {reason}', ['reason' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
