<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

use Override;
use PhpDb\Adapter\Platform\Sql92;
use PhpDb\Sql\Dialect\DialectInterface;

/**
 * A standard SQL platform that renders through the dialect it is given, and quotes values
 * without a driver so a test can render a statement to a string.
 */
final class DialectPlatform extends Sql92
{
    public function __construct(
        private readonly DialectInterface $testDialect,
    ) {}

    #[Override]
    public function getDialect(): DialectInterface
    {
        return $this->testDialect;
    }

    #[Override]
    public function quoteValue(string $value): string
    {
        return $this->quoteTrustedValue($value);
    }
}
