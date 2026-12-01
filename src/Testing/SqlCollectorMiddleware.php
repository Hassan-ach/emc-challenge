<?php

declare(strict_types=1);

namespace App\Testing;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\ServerVersionProvider;
use Doctrine\DBAL\Driver\Middleware;

final class SqlCollectorMiddleware implements Middleware
{
    /** @var list<string> */
    public array $statements = [];

    public function reset(): void
    {
        $this->statements = [];
    }

    public function wrap(Driver $driver): Driver
    {
        return new class($driver, $this) implements Driver {
            public function __construct(
                private readonly Driver $inner,
                private readonly SqlCollectorMiddleware $collector,
            ) {
            }

            public function connect(array $params): DriverConnection
            {
                return new RecordingConnection($this->inner->connect($params), $this->collector);
            }

            public function getDatabasePlatform(ServerVersionProvider $versionProvider): \Doctrine\DBAL\Platforms\AbstractPlatform
            {
                return $this->inner->getDatabasePlatform($versionProvider);
            }



            public function getExceptionConverter(): \Doctrine\DBAL\Driver\API\ExceptionConverter
            {
                return $this->inner->getExceptionConverter();
            }
        };
    }
}
