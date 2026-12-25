<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Booking;
use App\Entity\StaffMember;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/** It is always Monday 11 January 2027, 08:00 UTC. That is 09:00 in Paris. */
abstract class AppTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    protected const string PASSWORD = 'test-password-only';
    /** Paris 14:00 today. */
    protected const string SLOT = '20270111T1300Z';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        self::mockTime('2027-01-11 08:00:00 UTC');
        $this->client = self::createClient();
        // The rate limits live in the cache, which outlives a test.
        $clearer = self::getContainer()->get('cache.global_clearer');
        $clearer->clear('');
    }

    protected function staff(string $slug = 'ana', bool $admin = false, string $timezone = 'Europe/Paris'): StaffMember
    {
        $staff = new StaffMember(ucfirst($slug).' Example', $slug, "$slug@example.com", $timezone, $admin);
        $staff->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($staff, self::PASSWORD));
        for ($weekday = 1; $weekday <= 5; ++$weekday) {
            $staff->open($weekday, 9 * 60, 17 * 60);
        }
        $this->em()->persist($staff);
        $this->em()->flush();

        return $staff;
    }

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /** Books through the web page and returns the address of the customer's page. */
    protected function book(string $slot = self::SLOT, string $slug = 'ana', string $query = ''): string
    {
        $this->client->request('GET', "/book/$slug/$slot$query");
        self::assertResponseIsSuccessful();
        $this->submitDetails();
        self::assertResponseStatusCodeSame(303);

        return (string) $this->client->getResponse()->headers->get('Location');
    }

    protected function submitDetails(string $name = 'Chris Customer', string $email = 'chris@example.org', string $note = ''): void
    {
        $this->client->submitForm('Book this time', [
            'customer_details[name]' => $name,
            'customer_details[email]' => $email,
            'customer_details[note]' => $note,
        ]);
    }

    protected function signIn(string $slug = 'ana', string $password = self::PASSWORD): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Sign in', ['_username' => "$slug@example.com", '_password' => $password]);
    }

    protected function activeBookings(): int
    {
        return $this->em()->getRepository(Booking::class)->count(['active' => true]);
    }
}
