<?php

declare(strict_types=1);

namespace PhpDb\Sql\Argument;

use Override;
use PhpDb\Sql\ArgumentInterface;
use PhpDb\Sql\ArgumentType;
use PhpDb\Sql\Exception;

use function array_fill;
use function array_map;
use function count;
use function implode;

/**
 * Represents multiple SQL identifiers (column names for multi-column clauses).
 *
 * Used for multi-column IN predicates like (col1, col2) IN (SELECT ...).
 * Each identifier will be quoted appropriately by the platform driver.
 */
final readonly class Identifiers implements ArgumentInterface
{
    /** @var list<Identifier> */
    private array $identifiers;

    /**
     * @param array<array-key, string|Identifier> $identifiers
     * @throws Exception\InvalidArgumentException When a string identifier is empty, has an empty
     *     qualifier part, or opens a quote it never closes.
     */
    public function __construct(array $identifiers)
    {
        $list = [];
        foreach ($identifiers as $identifier) {
            $list[] = $identifier instanceof Identifier ? $identifier : new Identifier($identifier);
        }

        $this->identifiers = $list;
    }

    /**
     * @return list<Identifier>
     */
    public function getIdentifiers(): array
    {
        return $this->identifiers;
    }

    #[Override]
    public function getSpecification(): string
    {
        $count = count($this->identifiers);
        return $count > 0
            ? '(' . implode(', ', array_fill(0, count: $count, value: '%s')) . ')'
            : '(NULL)';
    }

    #[Override]
    public function getType(): ArgumentType
    {
        return ArgumentType::Identifiers;
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function getValue(): array
    {
        return array_map(static fn(Identifier $identifier): string => $identifier->getValue(), $this->identifiers);
    }
}
