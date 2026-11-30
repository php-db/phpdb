<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

use Override;
use PhpDb\Sql\Dialect\ClauseRendererInterface;
use PhpDb\Sql\Dialect\ColumnRendererInterface;
use PhpDb\Sql\Dialect\DialectInterface;
use PhpDb\Sql\SqlInterface;
use Stringable;

/**
 * A dialect whose clause renderers are listed per statement class.
 */
final readonly class MappedDialect implements DialectInterface
{
    /**
     * @param array<class-string<SqlInterface>, array<string, ClauseRendererInterface|Stringable>> $clauseRenderers
     */
    public function __construct(
        private array $clauseRenderers = [],
        private ?ColumnRendererInterface $columnRenderer = null,
    ) {}

    #[Override]
    public function clauseRenderers(SqlInterface $statement): array
    {
        foreach ($this->clauseRenderers as $class => $renderers) {
            if ($statement instanceof $class) {
                return $renderers;
            }
        }

        return [];
    }

    #[Override]
    public function columnRenderer(): ?ColumnRendererInterface
    {
        return $this->columnRenderer;
    }
}
