<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

use Closure;
use Override;
use PhpDb\Sql\Dialect\ClauseRendererInterface;
use PhpDb\Sql\Dialect\RenderContext;
use PhpDb\Sql\SqlInterface;

/**
 * A clause renderer that renders with the callback it is given.
 */
final readonly class CallbackClauseRenderer implements ClauseRendererInterface
{
    /**
     * @param Closure(SqlInterface, RenderContext): ?string $render
     */
    public function __construct(
        private Closure $render,
    ) {}

    #[Override]
    public function renderClause(SqlInterface $statement, RenderContext $context): ?string
    {
        return ($this->render)($statement, $context);
    }
}
