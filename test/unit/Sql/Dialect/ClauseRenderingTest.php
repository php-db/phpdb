<?php

declare(strict_types=1);

namespace PhpDbTest\Sql\Dialect;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Adapter\StatementContainer;
use PhpDb\Sql\AbstractSql;
use PhpDb\Sql\Delete;
use PhpDb\Sql\Dialect\FixedClause;
use PhpDb\Sql\Dialect\RenderContext;
use PhpDb\Sql\Expression;
use PhpDb\Sql\Predicate\In;
use PhpDb\Sql\Select;
use PhpDb\Sql\SqlInterface;
use PhpDbTest\TestAsset\CallbackClauseRenderer;
use PhpDbTest\TestAsset\DialectPlatform;
use PhpDbTest\TestAsset\MappedDialect;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function sprintf;

#[Group('unit')]
#[CoversMethod(AbstractSql::class, 'buildSqlString')]
#[CoversMethod(AbstractSql::class, 'createRenderContext')]
#[CoversMethod(AbstractSql::class, 'renderExpressionOf')]
#[CoversMethod(AbstractSql::class, 'renderSubselectOf')]
final class ClauseRenderingTest extends TestCase
{
    /** @return array<string, array{?string, string}> */
    public static function limitRenderingProvider(): array
    {
        return [
            'a finished clause replaces the standard one' => [
                'FETCH FIRST 5 ROWS ONLY',
                'SELECT "t".* FROM "t" FETCH FIRST 5 ROWS ONLY',
            ],
            'null hands the clause back to standard SQL'  => [
                null,
                'SELECT "t".* FROM "t" LIMIT 5',
            ],
            'an empty string leaves the clause out'       => [
                '',
                'SELECT "t".* FROM "t"',
            ],
        ];
    }

    #[Test]
    public function aFixedClauseIsUsedAsTheFinishedClause(): void
    {
        $platform = new DialectPlatform(new MappedDialect([
            Select::class => [Select::LIMIT => new FixedClause('LIMIT ALL')],
        ]));
        $outer = (new Select('t'))->where([new In('a', (new Select('u'))->columns(['id']))]);

        static::assertSame(
            'SELECT "t".* FROM "t" WHERE "a" IN (SELECT "u"."id" AS "id" FROM "u" LIMIT ALL) LIMIT ALL',
            $outer->getSqlString($platform),
        );
    }

    #[Test]
    public function anEmptyFixedClauseLeavesTheClauseOut(): void
    {
        $platform = new DialectPlatform(new MappedDialect([
            Select::class => [Select::LIMIT => new FixedClause('')],
        ]));

        static::assertSame(
            'SELECT "t".* FROM "t"',
            (new Select('t'))->limit(5)
                ->getSqlString($platform),
        );
    }

    #[Test]
    public function aRendererInsideASubselectBindsUnderThatSubselectsPrefix(): void
    {
        $platform = $this->platformRenderingLimitWith(
            static fn(Select $select, RenderContext $context): ?string => null === $select->getLimit()
                ? null
                : "TOP_N {$context->renderInteger($select->getLimit(), 'limit')}",
        );
        $statement = (new Select('t'))->where([new In('a', (new Select('u'))->columns(['id'])->limit(3))])
            ->limit(10);

        $driver = $this->createStub(DriverInterface::class);
        $driver->method('formatParameterName')->willReturnCallback(static fn(string $name): string => ":{$name}");
        $adapter = $this->createStub(AdapterInterface::class);
        $adapter->method('getDriver')->willReturn($driver);
        $adapter->method('getPlatform')->willReturn($platform);

        $container = $statement->prepareStatement($adapter, new StatementContainer());

        static::assertSame(
            [
                'SELECT "t".* FROM "t" WHERE "a" IN'
                    . ' (SELECT "u"."id" AS "id" FROM "u" TOP_N :subselect1limit) TOP_N :limit',
                ['subselect1limit' => 3, 'limit' => 10],
            ],
            [$container->getSql(), $container->getParameterContainer()?->getNamedArray()],
        );
    }

    #[Test]
    public function aStatementTheDialectDoesNotRenderIsStandardSql(): void
    {
        $platform = $this->platformRenderingLimitWith(static fn(): string => 'NEVER USED');

        static::assertSame(
            'DELETE FROM "t" WHERE "a" = \'1\'',
            (new Delete('t'))->where(['a' => 1])->getSqlString($platform),
        );
    }

    #[Test]
    public function theContextCarriesThePlatformTheStatementIsRenderedFor(): void
    {
        $received = null;
        $platform = $this->platformRenderingLimitWith(
            static function (Select $select, RenderContext $context) use (&$received): ?string {
                $received = $context->platform;

                return null;
            },
        );

        (new Select('t'))->getSqlString($platform);

        static::assertSame($platform, $received);
    }

    #[Test]
    public function theContextRendersAnExpressionAsTheStatementWould(): void
    {
        $platform = $this->platformRenderingLimitWith(
            static fn(Select $select, RenderContext $context): string => sprintf(
                'LIMIT %s',
                $context->renderExpression(new Expression('GREATEST(?, 1)', [5])),
            ),
        );

        static::assertSame(
            'SELECT "t".* FROM "t" LIMIT GREATEST(\'5\', 1)',
            (new Select('t'))->getSqlString($platform),
        );
    }

    #[Test]
    public function theContextRendersASubselectAsTheStatementWould(): void
    {
        $platform = new DialectPlatform(new MappedDialect([
            Delete::class => [
                Delete::SPECIFICATION_WHERE => new CallbackClauseRenderer(
                    static fn(SqlInterface $statement, RenderContext $context): string => sprintf(
                        'WHERE EXISTS (%s)',
                        $context->renderSubselect((new Select('u'))->columns(['id'])),
                    ),
                ),
            ],
        ]));

        static::assertSame(
            'DELETE FROM "t" WHERE EXISTS (SELECT "u"."id" AS "id" FROM "u")',
            (new Delete('t'))->getSqlString($platform),
        );
    }

    #[Test]
    public function theDialectCanRenderAClauseStandardSqlWouldLeaveOut(): void
    {
        $platform = $this->platformRenderingLimitWith(static fn(): string => 'LIMIT ALL');

        static::assertSame('SELECT "t".* FROM "t" LIMIT ALL', (new Select('t'))->getSqlString($platform));
    }

    #[Test]
    #[DataProvider('limitRenderingProvider')]
    public function theDialectDecidesHowItsClauseIsRendered(?string $rendered, string $expected): void
    {
        $platform = $this->platformRenderingLimitWith(static fn(): ?string => $rendered);

        static::assertSame(
            $expected,
            (new Select('t'))->limit(5)
                ->getSqlString($platform),
        );
    }

    #[Test]
    public function theDialectReachesASubselectBuiltWithoutThePlatform(): void
    {
        $platform = $this->platformRenderingLimitWith(
            static fn(Select $select): ?string => null === $select->getLimit()
                ? null
                : sprintf('TOP_N %s', $select->getLimit()),
        );
        $outer = (new Select('t'))->where([new In('a', (new Select('u'))->columns(['id'])->limit(3))]);

        static::assertSame(
            'SELECT "t".* FROM "t" WHERE "a" IN (SELECT "u"."id" AS "id" FROM "u" TOP_N 3)',
            $outer->getSqlString($platform),
        );
    }

    /**
     * @param callable(Select, RenderContext): ?string $render
     */
    private function platformRenderingLimitWith(callable $render): PlatformInterface
    {
        return new DialectPlatform(new MappedDialect([
            Select::class => [Select::LIMIT => new CallbackClauseRenderer($render(...))],
        ]));
    }
}
