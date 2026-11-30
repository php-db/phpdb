<?php

declare(strict_types=1);

namespace PhpDbTest\Sql;

use PhpDb\Sql\Select;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversMethod(Select::class, 'getLimit')]
#[CoversMethod(Select::class, 'getOffset')]
final class SelectPagingStateTest extends TestCase
{
    #[Test]
    public function aSelectHasNoLimitUntilOneIsSet(): void
    {
        static::assertNull((new Select('t'))->getLimit());
    }

    #[Test]
    public function aSelectHasNoOffsetUntilOneIsSet(): void
    {
        static::assertNull((new Select('t'))->getOffset());
    }

    #[Test]
    public function getLimitReturnsTheLimitAsItWasSet(): void
    {
        static::assertSame(
            '18446744073709551615',
            (new Select('t'))->limit('18446744073709551615')
                ->getLimit(),
        );
    }

    #[Test]
    public function getOffsetReturnsTheOffsetAsItWasSet(): void
    {
        static::assertSame(
            20,
            (new Select('t'))->offset(20)
                ->getOffset(),
        );
    }
}
