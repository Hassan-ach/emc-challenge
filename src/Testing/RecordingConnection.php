<?php

declare(strict_types=1);

namespace App\Testing;

use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class RecordingConnection implements DriverConnection
{
    public function __construct(
        private readonly DriverConnection $inner,
        private readonly SqlCollectorMiddleware $collector,
    ) {
    }

    public function prepare(string $sql): Statement
    {
        $this->collector->statements[] = $sql;

        return $this->inner->prepare($sql);
    }

    public function beginTransaction(): void
    {
        $this->inner->beginTransaction();
    }

    public function commit(): void
    {
        $this->inner->commit();
    }

    public function rollBack(): void
    {
        $this->inner->rollBack();
    }

    public function quote(string $value): string
    {
        return $this->inner->quote($value);
    }

    public function getServerVersion(): string
    {
        return $this->inner->getServerVersion();
    }

    public function query(string $sql): Result
    {
        return $this->inner->query($sql);
    }

    public function exec(string $sql): int|string
    {
        return $this->inner->exec($sql);
    }

    public function lastInsertId(): int|string
    {
        return $this->inner->lastInsertId();
    }

    public function getNativeConnection(): mixed
    {
        return $this->inner->getNativeConnection();
    }
}
