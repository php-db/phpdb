<?php

declare(strict_types=1);

namespace PhpDb\Sql\Ddl;

use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Sql\AbstractSql;
use PhpDb\Sql\Exception\RuntimeException;

/**
 * Renders a column definition, through the platform's dialect where it renders columns itself.
 *
 * @internal
 *
 * @require-extends AbstractSql
 */
trait ColumnDefinitionTrait
{
    /**
     * @param string $clause The clause the column belongs to, by its statement constant.
     * @throws RuntimeException
     */
    protected function processColumnDefinition(
        Column\ColumnInterface $column,
        string $clause,
        PlatformInterface $platform,
    ): string {
        $standard = $this->processExpression($column, $platform);
        $renderer = $platform->getDialect()->columnRenderer();

        if (null === $renderer) {
            return $standard;
        }

        return $renderer->renderColumn($column, $standard, $clause, $this->createRenderContext($platform));
    }
}
