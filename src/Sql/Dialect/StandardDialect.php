<?php

declare(strict_types=1);

namespace PhpDb\Sql\Dialect;

use Override;
use PhpDb\Sql\SqlInterface;

/**
 * The dialect of a platform that renders every statement as standard SQL.
 *
 * @api
 */
final class StandardDialect implements DialectInterface
{
    #[Override]
    public function clauseRenderers(SqlInterface $statement): array
    {
        return [];
    }

    #[Override]
    public function columnRenderer(): ?ColumnRendererInterface
    {
        return null;
    }
}
