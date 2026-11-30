<?php

declare(strict_types=1);

namespace PhpDb\Sql\Ddl;

use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Sql\AbstractSql;
use PhpDb\Sql\Exception\RuntimeException;

/**
 * Renders column definitions, through the platform's dialect where it renders columns itself.
 *
 * @internal
 *
 * @require-extends AbstractSql
 */
trait ColumnDefinitionTrait
{
    /**
     * @template TKey of array-key
     * @param array<TKey, Column\ColumnInterface> $columns
     * @param string $clause The clause the columns belong to, by its statement constant.
     * @return array<TKey, string> The column definitions, under the keys of the columns.
     * @throws RuntimeException
     */
    protected function processColumnDefinitions(array $columns, string $clause, PlatformInterface $platform): array
    {
        if ([] === $columns) {
            return [];
        }

        $renderer = $platform->getDialect()->columnRenderer();
        $context  = null;

        $sqls = [];
        foreach ($columns as $key => $column) {
            $standard = $this->processExpression($column, $platform);

            if (null === $renderer) {
                $sqls[$key] = $standard;
                continue;
            }

            $context    ??= $this->createRenderContext($platform);
            $sqls[$key] = $renderer->renderColumn($column, $standard, $clause, $context);
        }

        return $sqls;
    }
}
