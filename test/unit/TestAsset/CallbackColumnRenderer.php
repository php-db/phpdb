<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

use Closure;
use Override;
use PhpDb\Sql\Ddl\Column\ColumnInterface;
use PhpDb\Sql\Dialect\ColumnRendererInterface;
use PhpDb\Sql\Dialect\RenderContext;

/**
 * A column renderer that renders with the callback it is given.
 */
final readonly class CallbackColumnRenderer implements ColumnRendererInterface
{
    /**
     * @param Closure(ColumnInterface, string, string, RenderContext): string $render
     */
    public function __construct(
        private Closure $render,
    ) {}

    #[Override]
    public function renderColumn(
        ColumnInterface $column,
        string $standard,
        string $clause,
        RenderContext $context,
    ): string {
        return ($this->render)($column, $standard, $clause, $context);
    }
}
