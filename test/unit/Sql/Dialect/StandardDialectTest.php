<?php

declare(strict_types=1);

namespace PhpDbTest\Sql\Dialect;

use PhpDb\Sql\Dialect\StandardDialect;
use PhpDb\Sql\Select;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversClass(StandardDialect::class)]
final class StandardDialectTest extends TestCase
{
    #[Test]
    public function rendersNoClauseItself(): void
    {
        static::assertSame([], (new StandardDialect())->clauseRenderers(new Select('foo')));
    }

    #[Test]
    public function rendersNoColumnItself(): void
    {
        static::assertNull((new StandardDialect())->columnRenderer());
    }
}
