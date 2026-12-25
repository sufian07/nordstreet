<?php

declare(strict_types=1);

namespace App\Controller;

use App\Booking\BookingDesk;
use App\Entity\Booking;
use App\Entity\StaffMember;
use App\Form\WeekType;
use App\Staff\BookingVoter;
use App\Staff\WeekInput;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class StaffController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/login', name: 'login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $login): Response
    {
        return $this->render('staff/login.html.twig', [
            'email' => $login->getLastUsername(),
            'error' => $login->getLastAuthenticationError(),
        ]);
    }

    #[Route('/logout', name: 'logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('The firewall answers this address.');
    }

    /** Upcoming bookings: your own, or everyone's for an admin. */
    #[Route('/staff', name: 'staff', methods: ['GET'])]
    #[IsGranted('ROLE_STAFF')]
    public function bookings(#[CurrentUser] StaffMember $user, ClockInterface $clock): Response
    {
        $query = $this->em->createQueryBuilder()
            ->select('b', 's')->from(Booking::class, 'b')->join('b.staff', 's')
            ->where('b.active = true')->andWhere('b.endsAt > :now')
            ->setParameter('now', $clock->now()->setTimezone(new \DateTimeZone('UTC')), 'datetime_immutable')
            ->orderBy('b.startsAt', 'ASC')->setMaxResults(200);
        if (!$user->isAdmin()) {
            $query->andWhere('b.staff = :user')->setParameter('user', $user);
        }

        return $this->render('staff/bookings.html.twig', [
            'bookings' => $query->getQuery()->getResult(),
            'zone' => $user->getTimezone(),
            'now' => $clock->now(),
        ]);
    }

    #[Route('/staff/bookings/{id}/cancel', name: 'staff_cancel', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(BookingVoter::MANAGE, 'booking')]
    #[IsCsrfTokenValid('cancel')]
    public function cancel(#[MapEntity] Booking $booking, BookingDesk $desk): Response
    {
        $done = $desk->cancel($booking);
        $this->addFlash($done ? 'notice' : 'error', $done
            ? 'Cancelled. We have emailed '.$booking->getCustomerName().'.'
            : 'This appointment has started or was already cancelled.');

        return $this->redirectToRoute('staff', [], 303);
    }

    #[Route('/staff/hours', name: 'hours', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_STAFF')]
    public function hours(#[CurrentUser] StaffMember $user, Request $request): Response
    {
        $week = WeekInput::from($user);
        $form = $this->createForm(WeekType::class, $week)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $week->applyTo($user);
            $this->em->flush();
            $this->addFlash('notice', 'Saved. Appointments already booked stay as they are.');

            return $this->redirectToRoute('hours', [], 303);
        }

        return $this->render('staff/hours.html.twig', ['form' => $form, 'zone' => $user->getTimezone()]);
    }
}
