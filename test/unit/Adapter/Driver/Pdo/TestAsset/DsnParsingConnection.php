<?php

declare(strict_types=1);

namespace PhpDbTest\Adapter\Driver\Pdo\TestAsset;

use Override;
use PhpDb\Adapter\Driver\ConnectionInterface;
use PhpDb\Adapter\Driver\Pdo\AbstractPdoConnection;

/**
 * A connection whose parseDsn() result is supplied by the test.
 */
final class DsnParsingConnection extends AbstractPdoConnection
{
    /** @param array<non-empty-string, non-empty-string>|null $parsed */
    public function __construct(
        private readonly ?array $parsed,
    ) {}

    #[Override]
    public function connect(): ConnectionInterface
    {
        return $this;
    }

    /** Exposes the protected dsnIsValid() to the test. */
    public function exposesDsnValidity(string $dsn): bool
    {
        return $this->dsnIsValid($dsn);
    }

    #[Override]
    public function getCurrentSchema(): string|false
    {
        return false;
    }

    #[Override]
    public function getLastGeneratedValue(?string $name = null): string|int|false|null
    {
        return null;
    }

    /**
     * @return array<non-empty-string, non-empty-string>|null
     *
     * @mago-expect analysis:unused-parameter
     */
    #[Override]
    protected function parseDsn(string $dsn): ?array
    {
        return $this->parsed;
    }
}
