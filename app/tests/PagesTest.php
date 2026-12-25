<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PagesTest extends WebTestCase
{
    public function testHomeShowsANumberFrom0To100(): void
    {
        $crawler = self::createClient()->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression('/^Lucky number: (\d{1,2}|100)$/', $crawler->filter('h1')->text());
    }

    public function testHealthReachesTheDatabase(): void
    {
        self::createClient()->request('GET', '/health');

        self::assertResponseIsSuccessful();
    }

    public function testHealthReportsAMissingDatabase(): void
    {
        $url = $_ENV['DATABASE_URL'];
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'mysql://nobody:nothing@127.0.0.1:1/none?serverVersion=8.4.0';
        try {
            self::createClient()->request('GET', '/health');
            self::assertResponseStatusCodeSame(503);
        } finally {
            $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
        }
    }
}
