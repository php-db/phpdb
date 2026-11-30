<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

use Override;
use PhpDb\Sql\Select;

/**
 * A Select subclass that renders the limit clause with a different specification, so a test can
 * prove which class rendered a statement.
 */
final class DialectSelect extends Select
{
    final public const string LIMIT_SPECIFICATION = 'DIALECT_LIMIT %1$s';

    #[Override]
    public function limit(int|string $limit): static
    {
        $this->setSpecification(self::LIMIT, self::LIMIT_SPECIFICATION);

        return parent::limit($limit);
    }
}
