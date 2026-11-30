<?php

declare(strict_types=1);

namespace PhpDb\Sql\Dialect;

use PhpDb\Sql\SqlInterface;

/**
 * What a platform renders differently from standard SQL.
 *
 * Statements are dialect-neutral. When one is rendered, the platform it is rendered for is asked
 * which of its clauses the dialect renders itself, so the dialect reaches every statement the
 * platform renders, however the statement was created, including a subselect.
 *
 * @api
 */
interface DialectInterface
{
    /**
     * The renderers for the clauses of this statement that the dialect renders itself, keyed by
     * clause name, such as Select::LIMIT. Empty where the statement is rendered as standard SQL.
     *
     * @return array<string, ClauseRendererInterface>
     */
    public function clauseRenderers(SqlInterface $statement): array;

    /**
     * The renderer for column definitions in DDL, or null where they are rendered as standard SQL.
     */
    public function columnRenderer(): ?ColumnRendererInterface;
}
