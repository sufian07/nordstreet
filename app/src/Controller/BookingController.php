<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\BookingDesk;
use App\Booking\CustomerDetails;
use App\Booking\SlotFinder;
use App\Booking\SlotTaken;
use App\Entity\Booking;
use App\Entity\StaffMember;
use App\Form\CustomerDetailsType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** The pages customers use. No account needed. */
final class BookingController extends AbstractController
{
    private const int DAYS_PER_PAGE = 7;

    public function __construct(
        private readonly SlotFinder $slots,
        private readonly BookingDesk $desk,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        return $this->render('booking/index.html.twig', [
            'people' => $em->getRepository(StaffMember::class)->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/book/{slug}', name: 'slots', methods: ['GET'])]
    public function slots(#[MapEntity(mapping: ['slug' => 'slug'])] StaffMember $staff, Request $request): Response
    {
        $zone = $this->zone($request, $staff);
        $today = $this->clock->now()->setTimezone($staff->getTimezone())->setTime(0, 0);
        $last = $today->modify('+'.SlotFinder::DAYS_AHEAD.' days');
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('from'), $staff->getTimezone());
        $from = $from && $from >= $today && $from <= $last ? $from : $today;

        // Grouped by date where the customer is, which may not be the date where the staff are.
        $days = [];
        foreach ($this->slots->free($staff, $from, self::DAYS_PER_PAGE) as $slot) {
            $days[$slot->start->setTimezone($zone)->format('Y-m-d')][] = $slot;
        }
        $previous = $from->modify('-'.self::DAYS_PER_PAGE.' days');
        $next = $from->modify('+'.self::DAYS_PER_PAGE.' days');

        return $this->render('booking/slots.html.twig', [
            'staff' => $staff,
            'zone' => $zone,
            'zones' => \DateTimeZone::listIdentifiers(),
            'days' => $days,
            'from' => $from,
            'until' => $next->modify('-1 day'),
            'previous' => $from > $today ? max($previous, $today) : null,
            'next' => $next <= $last ? $next : null,
        ]);
    }

    #[Route('/book/{slug}/{start}', name: 'book', requirements: ['start' => '\d{8}T\d{4}Z'], methods: ['GET', 'POST'])]
    public function book(
        #[MapEntity(mapping: ['slug' => 'slug'])]
        StaffMember $staff,
        string $start,
        Request $request,
        #[Target('booking.limiter')]
        RateLimiterFactoryInterface $limiter,
    ): Response {
        $zone = $this->zone($request, $staff);
        $time = \DateTimeImmutable::createFromFormat('!Ymd\THi\Z', $start, new \DateTimeZone('UTC'));
        $slot = $time ? $this->slots->find($staff, $time) : null;
        if (null === $slot) {
            return $this->taken($staff, $zone);
        }

        $customer = new CustomerDetails();
        $form = $this->createForm(CustomerDetailsType::class, $customer)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // Each booking sends an email to an address nobody has checked, so limit them.
            if ($limiter->create($request->getClientIp())->consume()->isAccepted()) {
                try {
                    $token = $this->desk->book($staff, $slot->start, $customer, $zone);
                    $this->addFlash('notice', 'Your appointment is booked.');

                    return $this->redirectToRoute('booking', ['token' => $token], 303);
                } catch (SlotTaken) {
                    return $this->taken($staff, $zone);
                }
            }
            $form->addError(new FormError('Too many bookings from your connection. Please try again in an hour.'));
        }

        return $this->render('booking/book.html.twig', ['staff' => $staff, 'slot' => $slot, 'zone' => $zone, 'form' => $form]);
    }

    #[Route('/booking/{token}', name: 'booking', requirements: ['token' => '[\w-]{32}'], methods: ['GET'])]
    public function show(string $token): Response
    {
        $booking = $this->byToken($token);

        return $this->keepPrivate($this->render('booking/show.html.twig', [
            'booking' => $booking,
            'zone' => $booking->getCustomerTimezone(),
            'token' => $token,
            'can_cancel' => $booking->canBeCancelled($this->clock->now()),
        ]));
    }

    /** A button and not a plain link, because mail scanners open every link in an email. */
    #[Route('/booking/{token}/cancel', name: 'cancel', requirements: ['token' => '[\w-]{32}'], methods: ['POST'])]
    public function cancel(string $token, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('cancel', $request->request->getString('_token'))) {
            // Usually an old page. IsCsrfTokenValid would send the customer to the staff sign-in.
            $this->addFlash('error', 'This page was open for too long. Please press the button again.');
        } elseif (!$this->desk->cancel($this->byToken($token))) {
            $this->addFlash('error', 'This appointment can no longer be cancelled here.');
        }

        return $this->redirectToRoute('booking', ['token' => $token], 303);
    }

    private function byToken(string $token): Booking
    {
        return $this->desk->findByToken($token) ?? throw $this->createNotFoundException();
    }

    private function taken(StaffMember $staff, \DateTimeZone $zone): Response
    {
        $this->addFlash('error', 'Sorry, that time is no longer free. Please choose another.');

        return $this->redirectToRoute('slots', ['slug' => $staff->getSlug(), 'tz' => $zone->getName()], 303);
    }

    private function zone(Request $request, StaffMember $staff): \DateTimeZone
    {
        $name = $request->query->getString('tz');

        return \in_array($name, \DateTimeZone::listIdentifiers(), true) ? new \DateTimeZone($name) : $staff->getTimezone();
    }

    /** The address itself is the key to the booking, so do not leak or index it. */
    private function keepPrivate(Response $response): Response
    {
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
