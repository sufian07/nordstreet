<?php

declare(strict_types=1);

namespace App\Tests;

use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthTest extends WebTestCase
{
    public function testReachesTheDatabase(): void
    {
        self::createClient()->request('GET', '/health');

        self::assertResponseIsSuccessful();
    }

    public function testReportsAMissingDatabase(): void
    {
        $url = $_ENV['DATABASE_URL'];
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'mysql://nobody:nothing@127.0.0.1:1/none?serverVersion=8.4.0';
        StaticDriver::setKeepStaticConnections(false); // Otherwise the open connection is used again.
        try {
            self::createClient()->request('GET', '/health');
            self::assertResponseStatusCodeSame(503);
        } finally {
            StaticDriver::setKeepStaticConnections(true);
            $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
        }
    }
}
