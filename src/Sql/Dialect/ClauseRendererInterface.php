<?php

declare(strict_types=1);

namespace PhpDb\Sql\Dialect;

use PhpDb\Sql\SqlInterface;

/**
 * Renders one clause of a statement for a dialect.
 *
 * @api
 */
interface ClauseRendererInterface
{
    /**
     * @return string|null The finished clause, an empty string to leave the clause out, or null
     *                     to render it as standard SQL.
     */
    public function renderClause(SqlInterface $statement, RenderContext $context): ?string;
}
