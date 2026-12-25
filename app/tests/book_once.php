<?php

declare(strict_types=1);

/*
 * One customer in RaceTest, as a separate process with its own database connection.
 * Prints "ready", waits for the starting signal (a file), then tries to book.
 */

use App\Booking\BookingDesk;
use App\Booking\CustomerDetails;
use App\Booking\SlotTaken;
use App\Entity\StaffMember;
use App\Kernel;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;

require __DIR__.'/bootstrap.php';

StaticDriver::setKeepStaticConnections(false);
$kernel = new Kernel('test', false);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
assert($container instanceof ContainerInterface);
$staff = $container->get(EntityManagerInterface::class)->getRepository(StaffMember::class)->findOneBy(['slug' => $_SERVER['argv'][1]]);
assert($staff instanceof StaffMember);
$desk = $container->get(BookingDesk::class);
$customer = new CustomerDetails();
$customer->name = 'Racer';
$customer->email = 'racer@example.org';

echo "ready\n";
while (!file_exists($_SERVER['argv'][3])) {
    clearstatcache();
    usleep(100);
}
try {
    $desk->book($staff, new DateTimeImmutable($_SERVER['argv'][2]), $customer, new DateTimeZone('UTC'));
    echo "booked\n";
} catch (SlotTaken) {
    echo "taken\n";
}
