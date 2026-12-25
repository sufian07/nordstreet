<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Booking;
use App\Entity\StaffMember;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** What staff can do, and what they cannot. */
final class StaffTest extends AppTestCase
{
    public function testStaffPagesNeedASignIn(): void
    {
        foreach (['/staff', '/staff/hours'] as $page) {
            $this->client->request('GET', $page);
            self::assertResponseRedirects('/login');
        }
    }

    public function testSignsInAndOut(): void
    {
        $this->staff();
        $this->signIn();
        self::assertResponseRedirects('/staff');
        $this->client->followRedirect();
        $this->client->submitForm('Sign out');
        $this->client->request('GET', '/staff');

        self::assertResponseRedirects('/login');
    }

    public function testAWrongPasswordAndAnUnknownAddressLookTheSame(): void
    {
        $this->staff();
        $this->signIn(password: 'wrong');
        $wrong = $this->client->followRedirect()->filter('.flash')->text();
        $this->signIn('nobody');

        self::assertSame('Invalid credentials.', $wrong);
        self::assertSame($wrong, $this->client->followRedirect()->filter('.flash')->text());
    }

    public function testSlowsDownPasswordGuessing(): void
    {
        $this->staff();
        for ($i = 0; $i < 5; ++$i) {
            $this->signIn(password: 'wrong');
        }
        $this->signIn();
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash', 'Too many failed login attempts');
    }

    public function testStaffSeeOnlyTheirOwnBookingsAndAdminsSeeAll(): void
    {
        $this->staff(admin: true);
        $this->staff('ben');
        $this->book();
        $this->book(slug: 'ben');

        $this->signIn('ben');
        self::assertCount(1, $this->client->followRedirect()->filter('.booking'));
        $this->client->request('GET', '/');
        $this->client->submitForm('Sign out');
        $this->signIn();
        self::assertCount(2, $this->client->followRedirect()->filter('.booking'));
    }

    public function testShowsTheCustomersNoteAsPlainText(): void
    {
        $this->staff();
        $this->client->request('GET', '/book/ana/'.self::SLOT);
        $this->submitDetails(note: '<script>alert(1)</script>');
        $this->signIn();
        $this->client->followRedirect();

        self::assertSelectorNotExists('.booking script');
        self::assertSelectorTextContains('.customer-note', '<script>alert(1)</script>');
    }

    public function testCancelsABookingAndEmailsBothSides(): void
    {
        $this->staff();
        $this->book();
        $this->signIn();
        $this->client->followRedirect();
        $this->client->submitForm('Cancel');

        self::assertEmailCount(2);
        self::assertSame(0, $this->activeBookings());
    }

    public function testCannotCancelSomeoneElsesBooking(): void
    {
        $this->staff();
        $this->staff('ben');
        $this->book();
        $this->book(slug: 'ben');
        $theirs = $this->em()->getRepository(Booking::class)->findOneBy([], ['id' => 'ASC']) ?? self::fail();
        $this->signIn('ben');
        $token = $this->client->followRedirect()->filter('.booking input[name=_token]')->attr('value');
        $this->client->request('POST', "/staff/bookings/{$theirs->getId()}/cancel", ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(2, $this->activeBookings());
    }

    public function testChangesTheWorkingHours(): void
    {
        $staff = $this->staff();
        $this->signIn();
        $this->client->request('GET', '/staff/hours');
        $this->client->submitForm('Save', [
            'week[slotMinutes]' => 60,
            'week[days][2][opens]' => '13:00', 'week[days][2][closes]' => '15:00',
            'week[days][3][opens]' => '', 'week[days][3][closes]' => '',
            'week[days][6][opens]' => '10:00', 'week[days][6][closes]' => '11:00',
        ]);
        self::assertResponseRedirects('/staff/hours');
        $crawler = $this->client->request('GET', '/book/ana?from=2027-01-12');

        self::assertSame(['13:00', '14:00'], $crawler->filter('.slots')->first()->filter('a')->each(static fn ($a) => $a->text()));
        $days = $crawler->filter('h2')->each(static fn ($h) => $h->text());
        self::assertNotContains('Wednesday 13 January', $days);
        self::assertContains('Saturday 16 January', $days);
    }

    public function testRefusesHoursThatMakeNoSense(): void
    {
        $this->staff();
        $this->signIn();
        foreach ([['17:00', '09:00', 'must be after'], ['09:00', '09:00', 'must be after'], ['09:00', '', 'both times']] as [$opens, $closes, $message]) {
            $this->client->request('GET', '/staff/hours');
            $this->client->submitForm('Save', ['week[days][1][opens]' => $opens, 'week[days][1][closes]' => $closes]);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('fieldset', $message);
        }
    }

    public function testCreatesStaffFromTheCommandLine(): void
    {
        self::assertNotNull(self::$kernel);
        $command = new CommandTester(new Application(self::$kernel)->find('app:create-staff'));
        $command->setInputs([self::PASSWORD]);
        self::assertSame(0, $command->execute(['name' => 'Zoë Exämple', 'email' => 'Zoe@Example.com', '--timezone' => 'Europe/Paris']));

        self::assertSame('zoe-example', $this->em()->getRepository(StaffMember::class)->findOneBy([])?->getSlug());
        $this->signIn('zoe');
        self::assertResponseRedirects('/staff');
    }

    public function testTheCommandChecksItsInput(): void
    {
        self::assertNotNull(self::$kernel);
        $command = new CommandTester(new Application(self::$kernel)->find('app:create-staff'));

        self::assertSame(2, $command->execute(['name' => 'Ana', 'email' => 'nope']));
        self::assertSame(2, $command->execute(['name' => 'Ana', 'email' => 'ana@example.com', '--timezone' => 'Mars/Base']));
    }
}
