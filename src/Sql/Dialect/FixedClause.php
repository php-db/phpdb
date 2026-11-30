<?php

declare(strict_types=1);

namespace PhpDb\Sql\Dialect;

use Override;
use Stringable;

/**
 * A clause a dialect renders the same way every time, with nothing to read from the statement.
 *
 * A dialect lists it in place of a clause renderer. The statement uses it as the finished clause
 * without building a render context.
 *
 * @api
 */
final readonly class FixedClause implements Stringable
{
    public function __construct(
        private string $sql,
    ) {}

    #[Override]
    public function __toString(): string
    {
        return $this->sql;
    }
}
