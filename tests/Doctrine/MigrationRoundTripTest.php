<?php

declare(strict_types=1);

namespace App\Tests\Doctrine;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class MigrationRoundTripTest extends TestCase
{
    private const string TEST_DB_SUFFIX = '_test';

    public static function setUpBeforeClass(): void
    {
        if (!\extension_loaded('pdo_mysql')) {
            self::markTestSkipped('pdo_mysql is not loaded; database tests run inside the container.');
        }
    }

    public function testMigrationsProduceSchemaInSyncWithMappingAndConstraints(): void
    {
        $databaseUrl = (string) ($_SERVER['DATABASE_URL'] ?? '');
        $parsed = parse_url($databaseUrl);
        self::assertNotFalse($parsed, 'DATABASE_URL must be set for database tests');

        $dbName = substr((string) ($parsed['path'] ?? ''), 1);
        $testDbName = $dbName.self::TEST_DB_SUFFIX;

        $this->createTestDatabase($parsed, $testDbName);
        $this->runConsole('doctrine:migrations:migrate', ['--no-interaction']);
        $this->runConsole('doctrine:schema:validate', ['--skip-mapping']);

        $connection = new \PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s', $parsed['host'] ?? 'db', $parsed['port'] ?? 3306, $testDbName),
            (string) $parsed['user'],
            (string) ($parsed['pass'] ?? '')
        );
        $constraint = $connection->query(
            "SELECT INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = '$testDbName' AND TABLE_NAME = 'trip_stop'
               AND INDEX_NAME = 'uniq_trip_position'"
        )->fetchColumn();
        self::assertNotFalse($constraint, 'uniq_trip_position must exist');
    }

    /** @param array<string, mixed> $parsed */
    private function createTestDatabase(array $parsed, string $testDbName): void
    {
        $dsn = sprintf('mysql:host=%s;port=%s', $parsed['host'] ?? 'db', $parsed['port'] ?? 3306);
        $pdo = new \PDO($dsn, (string) $parsed['user'], (string) ($parsed['pass'] ?? ''));
        $pdo->exec(sprintf(
            'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
            $testDbName
        ));
    }

    private function runConsole(string $command, array $flags = []): void
    {
        $process = new Process(
            ['php', 'bin/console', $command, '--env=test', ...$flags],
            dirname(__DIR__, 2),
            ['APP_ENV' => 'test']
        );
        $process->run();
        self::assertSame(
            0,
            $process->getExitCode(),
            "$command must succeed: ".$process->getErrorOutput().$process->getOutput()
        );
    }
}
