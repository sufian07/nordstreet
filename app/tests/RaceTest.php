<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Booking;
use App\Entity\StaffMember;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

/**
 * Many customers press "book" on the same time at once. Each is a separate process, so
 * this test really commits, and cleans up after itself.
 */
final class RaceTest extends KernelTestCase
{
    private const int CUSTOMERS = 12;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        StaticDriver::setKeepStaticConnections(false);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        StaticDriver::setKeepStaticConnections(true);
        parent::tearDown();
    }

    public function testOnlyOneCustomerGetsTheTime(): void
    {
        $staff = new StaffMember('Race Example', 'race', 'race@example.com', 'UTC');
        for ($weekday = 1; $weekday <= 7; ++$weekday) {
            $staff->open($weekday, 0, 1440);
        }
        $this->em->persist($staff);
        $this->em->flush();
        $time = new \DateTimeImmutable('tomorrow 12:00 UTC')->format('Y-m-d H:i e');

        // A file that all processes watch, because writing to each one in turn would start them in turn.
        $signal = sys_get_temp_dir().'/race-'.bin2hex(random_bytes(6));
        $customers = [];
        for ($i = 0; $i < self::CUSTOMERS; ++$i) {
            $process = new Process([\PHP_BINARY, __DIR__.'/book_once.php', 'race', $time, $signal], timeout: 50);
            $process->start();
            $customers[] = $process;
        }
        foreach ($customers as $process) {
            $process->waitUntil(static fn (string $type, string $output) => str_contains($output, 'ready'));
        }
        touch($signal);
        $results = [];
        foreach ($customers as $process) {
            $process->wait();
            $results[] = trim(str_replace('ready', '', $process->getOutput().$process->getErrorOutput()));
        }

        unlink($signal);

        self::assertSame(['booked' => 1, 'taken' => self::CUSTOMERS - 1], array_replace(['booked' => 0], array_count_values($results)));
        self::assertSame(1, $this->em->getRepository(Booking::class)->count());
    }

    private function cleanUp(): void
    {
        foreach (['booking', 'working_hours', 'staff_member'] as $table) {
            $this->em->getConnection()->executeStatement("DELETE FROM $table");
        }
    }
}
