<?php

declare(strict_types=1);

namespace PhpDb\Sql\Dialect;

use PhpDb\Sql\Ddl\Column\ColumnInterface;

/**
 * Renders one column definition of a DDL statement for a dialect.
 *
 * @api
 */
interface ColumnRendererInterface
{
    /**
     * @param string $standard The column definition as standard SQL renders it.
     * @param string $clause   The clause the column belongs to, such as CreateTable::COLUMNS,
     *                         AlterTable::ADD_COLUMNS or AlterTable::CHANGE_COLUMNS.
     */
    public function renderColumn(
        ColumnInterface $column,
        string $standard,
        string $clause,
        RenderContext $context,
    ): string;
}
