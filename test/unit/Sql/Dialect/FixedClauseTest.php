<?php

declare(strict_types=1);

namespace PhpDbTest\Sql\Dialect;

use PhpDb\Sql\Dialect\FixedClause;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversClass(FixedClause::class)]
final class FixedClauseTest extends TestCase
{
    #[Test]
    public function rendersAsTheSqlItWasGiven(): void
    {
        static::assertSame('LIMIT 18446744073709551615', (string) new FixedClause('LIMIT 18446744073709551615'));
    }
}
