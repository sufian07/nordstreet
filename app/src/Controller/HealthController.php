<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final readonly class HealthController
{
    /** 200 when the app can reach its database, 503 when it cannot. */
    #[Route('/health', methods: ['GET'])]
    public function __invoke(Connection $database): JsonResponse
    {
        try {
            $database->executeQuery('SELECT 1');
        } catch (Exception) {
            return new JsonResponse(['status' => 'database unavailable'], 503);
        }

        return new JsonResponse(['status' => 'ok']);
    }
}
