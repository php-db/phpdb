<?php

declare(strict_types=1);

namespace PhpDb\Sql\Dialect;

use PhpDb\Sql\SqlInterface;
use Stringable;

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
     * The clauses of this statement that the dialect renders itself, keyed by clause name, such
     * as Select::LIMIT. Empty where the statement is rendered as standard SQL.
     *
     * A clause that needs nothing from the render is given as a Stringable, such as a FixedClause,
     * and used as the finished clause. Any other is given as a renderer. The statement is passed
     * so the dialect can leave out a clause it would only hand back to standard SQL.
     *
     * @return array<string, ClauseRendererInterface|Stringable>
     */
    public function clauseRenderers(SqlInterface $statement): array;

    /**
     * The renderer for column definitions in DDL, or null where they are rendered as standard SQL.
     */
    public function columnRenderer(): ?ColumnRendererInterface;
}
