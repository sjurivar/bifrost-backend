<?php

declare(strict_types=1);

namespace App\Service;

use App\Support\Environment;

final class HealthService
{
    /**
     * @return array{status: string, service: string, timestamp: string, database?: string, database_name?: string, app_env?: string}
     */
    public static function status(?\PDO $pdo = null): array
    {
        $result = [
            'status' => 'ok',
            'service' => 'bifrost-backend',
            'timestamp' => date('c'),
        ];

        if ($pdo === null) {
            return $result;
        }

        try {
            $pdo->query('SELECT 1');
            $result['database'] = 'ok';
        } catch (\Throwable) {
            $result['status'] = 'degraded';
            $result['database'] = 'error';
        }

        $dbName = self::databaseNameFromDsn((string) ($_ENV['DB_DSN'] ?? ''));
        if ($dbName !== null && $dbName !== '') {
            $result['database_name'] = $dbName;
        }

        if (!Environment::isProduction()) {
            $result['app_env'] = Environment::current();
        }

        return $result;
    }

    private static function databaseNameFromDsn(string $dsn): ?string
    {
        if ($dsn === '') {
            return null;
        }

        foreach (explode(';', $dsn) as $part) {
            $part = trim($part);
            if (str_starts_with(strtolower($part), 'dbname=')) {
                return trim(substr($part, 7));
            }
        }

        return null;
    }
}
