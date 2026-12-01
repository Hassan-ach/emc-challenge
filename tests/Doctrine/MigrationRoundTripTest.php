<?php

declare(strict_types=1);

namespace App\Tests\Doctrine;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class MigrationRoundTripTest extends TestCase
{
    private const TEST_DB_SUFFIX = '_test';

    public static function setUpBeforeClass(): void
    {
        if (!\extension_loaded('pdo_mysql')) {
            self::markTestSkipped('pdo_mysql is not loaded; database tests run inside the container.');
        }
        if (!isset($_SERVER['DATABASE_URL'])) {
            self::markTestSkipped('DATABASE_URL is not set; database tests need a database.');
        }
    }

    public function testMigrationsProduceSchemaInSyncWithMappingAndConstraints(): void
    {
        $databaseUrl = (string) ($_SERVER['DATABASE_URL'] ?? '');
        $parsed = parse_url($databaseUrl);
        self::assertNotFalse($parsed, 'DATABASE_URL must be set for database tests');

        $dbName = substr((string) ($parsed['path'] ?? ''), 1);
        $testDbName = $dbName.self::TEST_DB_SUFFIX;
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_]+$/', $testDbName);

        $this->createTestDatabase($parsed, $testDbName);
        $this->runConsole('doctrine:migrations:migrate', ['--no-interaction']);
        $this->runConsole('doctrine:schema:validate', ['--skip-mapping']);

        $connection = new \PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s', $parsed['host'] ?? 'db', $parsed['port'] ?? 3306, $testDbName),
            (string) $parsed['user'],
            (string) ($parsed['pass'] ?? ''),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
        );
        $indexes = $connection->prepare(
            'SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND INDEX_NAME IN (?, ?)'
        );
        $indexes->execute([$testDbName, 'uniq_trip_position', 'uniq_review_booking_author']);
        self::assertCount(2, $indexes->fetchAll(), 'Named ERD unique constraints must exist');

        $paymentUnique = $connection->prepare(
            'SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? AND NON_UNIQUE = 0'
        );
        $paymentUnique->execute([$testDbName, 'payment', 'booking_id']);
        self::assertSame('1', (string) $paymentUnique->fetchColumn(), 'payment.booking_id must be unique');

        $cascade = $connection->prepare(
            'SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = ? AND UPDATE_RULE = ? AND DELETE_RULE = ?'
        );
        $cascade->execute([$testDbName, 'trip_stop', 'NO ACTION', 'CASCADE']);
        self::assertSame('1', (string) $cascade->fetchColumn(), 'trip_stop.trip_id must cascade on delete');
    }

    /** @param array<string, mixed> $parsed */
    private function createTestDatabase(array $parsed, string $testDbName): void
    {
        $dsn = sprintf('mysql:host=%s;port=%s', $parsed['host'] ?? 'db', $parsed['port'] ?? 3306);
        $pdo = new \PDO($dsn, (string) $parsed['user'], (string) ($parsed['pass'] ?? ''), [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec(sprintf('DROP DATABASE IF EXISTS `%s`', $testDbName));
        $pdo->exec(sprintf(
            'CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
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
        $process->setTimeout(180);
        $process->run();
        self::assertSame(
            0,
            $process->getExitCode(),
            "$command must succeed: ".$process->getErrorOutput().$process->getOutput()
        );
    }
}
