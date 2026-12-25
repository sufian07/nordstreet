<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Component\Mime\Email;

/** What a customer can do. */
final class BookingTest extends AppTestCase
{
    public function testListsThePeopleYouCanBook(): void
    {
        $this->staff();
        $this->client->request('GET', '/');
        $this->client->clickLink('Ana Example 30 minutes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Ana Example');
    }

    public function testOffersFreeTimesAfterTheNoticePeriod(): void
    {
        $this->staff();
        $crawler = $this->client->request('GET', '/book/ana');

        // It is 09:00 in Paris and bookings need two hours' notice.
        self::assertSame('11:00', $crawler->filter('.slots a')->first()->text());
        self::assertSame('Friday 15 January', $crawler->filter('h2')->last()->text());
    }

    public function testShowsTimesInTheCustomersTimeZone(): void
    {
        $this->staff();
        $crawler = $this->client->request('GET', '/book/ana?tz=Asia/Tokyo');

        self::assertSame('19:00', $crawler->filter('.slots a')->first()->text());
        // 16:30 in Paris is already the next day in Tokyo.
        self::assertSame('00:00', $crawler->filter('.slots')->eq(1)->filter('a')->first()->text());
    }

    public function testBadInputInTheAddressFallsBackToTheDefaults(): void
    {
        $this->staff();
        foreach (['tz=Mars/Base', 'from=nonsense', 'from=1999-01-01', 'from=2099-01-01', 'from=2027-02-31x'] as $query) {
            $crawler = $this->client->request('GET', "/book/ana?$query");
            self::assertSame('11:00', $crawler->filter('.slots a')->first()->text(), $query);
        }
    }

    public function testBooksATimeAndEmailsBothSides(): void
    {
        $this->staff();
        $page = $this->book(query: '?tz=Asia/Tokyo');

        self::assertEmailCount(2);
        [$customer, $staff] = [self::getMailerMessage(0), self::getMailerMessage(1)];
        \assert($customer instanceof Email && $staff instanceof Email);
        self::assertSame('chris@example.org', $customer->getTo()[0]->getAddress());
        self::assertEmailTextBodyContains($customer, 'Monday 11 January 2027, 22:00 to 22:30');
        self::assertEmailTextBodyContains($customer, 'http://localhost'.$page);
        self::assertSame('ana@example.com', $staff->getTo()[0]->getAddress());
        self::assertEmailTextBodyContains($staff, 'Monday 11 January 2027, 14:00 to 14:30');
        // Only the customer gets the link.
        self::assertStringNotContainsString($page, (string) $staff->getTextBody());

        $this->client->followRedirect();
        self::assertSelectorTextContains('.visit', '22:00');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
    }

    public function testABookedTimeIsNoLongerOffered(): void
    {
        $this->staff();
        $this->book();

        self::assertSelectorNotExistsAfter($this->client->request('GET', '/book/ana'), self::SLOT);
        $this->client->request('GET', '/book/ana/'.self::SLOT);
        self::assertResponseRedirects('/book/ana?tz=Europe/Paris');
    }

    public function testTheSlowerOfTwoCustomersIsToldTheTimeHasGone(): void
    {
        $this->staff();
        $this->client->request('GET', '/book/ana/'.self::SLOT);
        $form = $this->client->getCrawler()->selectButton('Book this time')->form([
            'customer_details[name]' => 'Slow Customer', 'customer_details[email]' => 'slow@example.org',
        ]);
        $this->book();
        $this->client->submit($form);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash.error', 'no longer free');
        self::assertSame(1, $this->activeBookings());
    }

    public function testTwoPeopleCanBeBookedAtTheSameTime(): void
    {
        $this->staff();
        $this->staff('ben');
        $this->book();
        $this->book(slug: 'ben');

        self::assertSame(2, $this->activeBookings());
    }

    public function testChangingTheLengthDoesNotOfferATimeThatOverlapsABooking(): void
    {
        $staff = $this->staff();
        $this->book('20270112T0930Z'); // 10:30 to 11:00 in Paris, tomorrow
        $staff = $this->em()->find($staff::class, $staff->getId()) ?? self::fail();
        $staff->setSlotMinutes(60);
        $this->em()->flush();
        $crawler = $this->client->request('GET', '/book/ana?from=2027-01-12');

        self::assertSelectorNotExistsAfter($crawler, '20270112T0900Z');
        self::assertCount(1, $crawler->filter('a[href*="20270112T1000Z"]'));
    }

    public function testRefusesTimesThatWereNeverOffered(): void
    {
        $this->staff();
        foreach (['20270111T1310Z', '20270111T0800Z', '20270116T1000Z', '20270111T2200Z', '20280110T1000Z', '20271399T9999Z'] as $slot) {
            $this->client->request('GET', "/book/ana/$slot");
            self::assertResponseRedirects(message: $slot);
        }
    }

    public function testExplainsWhatIsWrongWithTheForm(): void
    {
        $this->staff();
        $this->client->request('GET', '/book/ana/'.self::SLOT);
        $this->submitDetails(' ', 'not-an-address');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Please tell us your name.');
        self::assertSelectorTextContains('form', 'does not look like an email address');
        self::assertSame(0, $this->activeBookings());
    }

    public function testHeadersCannotBeAddedToTheEmailThroughTheName(): void
    {
        $this->staff();
        $this->client->request('GET', '/book/ana/'.self::SLOT);
        $this->submitDetails("Eve\r\nBcc: victim@example.net");

        self::assertResponseStatusCodeSame(303);
        foreach (self::getMailerMessages() as $message) {
            self::assertDoesNotMatchRegularExpression('/^Bcc:/mi', explode("\r\n\r\n", $message->toString())[0]);
        }
    }

    public function testLimitsBookingsFromOneConnection(): void
    {
        $this->staff();
        for ($i = 0; $i < 10; ++$i) {
            $this->book(\sprintf('202701%02dT%02d00Z', 12 + intdiv($i, 5), 9 + $i % 5));
        }
        $this->client->request('GET', '/book/ana/20270115T1000Z');
        $this->submitDetails();

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Too many bookings');
        self::assertSame(10, $this->activeBookings());
    }

    public function testCancellingFreesTheTime(): void
    {
        $this->staff();
        $page = $this->book();
        $this->client->followRedirect();
        $this->client->submitForm('Cancel this appointment');
        self::assertEmailCount(2);
        $this->client->followRedirect();

        self::assertSelectorTextContains('h1', 'This appointment is cancelled');
        $this->book();
        self::assertSame(1, $this->activeBookings());
        $this->client->request('GET', $page);
        self::assertSelectorTextContains('h1', 'This appointment is cancelled');
    }

    public function testTheSameTimeCanBeCancelledTwice(): void
    {
        $this->staff();
        for ($i = 0; $i < 2; ++$i) {
            $this->book();
            $this->client->followRedirect();
            $this->client->submitForm('Cancel this appointment');
        }

        self::assertSame(0, $this->activeBookings());
    }

    public function testOpeningTheEmailLinkDoesNotCancel(): void
    {
        $this->staff();
        $page = $this->book();
        $this->client->request('GET', $page);
        $this->client->request('GET', $page.'/cancel');
        self::assertResponseStatusCodeSame(405);
        $this->client->request('POST', $page.'/cancel');

        self::assertResponseRedirects($page);
        self::assertSame(1, $this->activeBookings());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.error', 'press the button again');
    }

    public function testAnAppointmentThatHasStartedCannotBeCancelled(): void
    {
        $this->staff();
        $page = $this->book();
        $form = $this->client->followRedirect()->selectButton('Cancel this appointment')->form();
        self::mockTime('2027-01-11 13:00:00 UTC');
        $this->client->submit($form);

        self::assertEmailCount(0);
        self::assertSame(1, $this->activeBookings());
        $this->client->request('GET', $page);
        self::assertSelectorNotExists('main form');
    }

    public function testAWrongLinkShowsNothing(): void
    {
        $this->client->request('GET', '/booking/'.str_repeat('a', 32));

        self::assertResponseStatusCodeSame(404);
    }

    public function testRefusesAnotherHostName(): void
    {
        $this->client->request('GET', '/', server: ['HTTP_HOST' => 'evil.example']);

        self::assertResponseStatusCodeSame(400);
    }

    private static function assertSelectorNotExistsAfter(\Symfony\Component\DomCrawler\Crawler $crawler, string $slot): void
    {
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter("a[href*=\"$slot\"]"));
    }
}
