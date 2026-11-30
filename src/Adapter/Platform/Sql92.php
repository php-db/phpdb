<?php

declare(strict_types=1);

namespace PhpDb\Adapter\Platform;

use Override;
use PhpDb\Adapter\Exception;
use PhpDb\Sql\Dialect\DialectInterface;
use PhpDb\Sql\Dialect\StandardDialect;

/**
 * Standard SQL conformance platform.
 *
 * The test suite renders statements through it, and extends it to specialize quoting per dialect,
 * which is why it is not final. Nothing in the library selects it and no statement falls back to it.
 *
 * @internal
 *
 * @mago-expect analysis:class-must-be-final
 */
class Sql92 extends AbstractPlatform
{
    final public const string PLATFORM_NAME = 'SQL92';

    private ?DialectInterface $dialect = null;

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getDialect(): DialectInterface
    {
        return $this->dialect ??= new StandardDialect();
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getName(): string
    {
        return self::PLATFORM_NAME;
    }

    /**
     * {@inheritDoc}
     *
     * @throws Exception\RuntimeException Always: this platform has no driver to quote with.
     */
    #[Override]
    public function quoteValue(string $value): string
    {
        throw Exception\RuntimeException::forVulnerablePlatformQuote(static::class, __METHOD__);
    }
}
