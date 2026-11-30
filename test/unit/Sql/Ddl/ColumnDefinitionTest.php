<?php

declare(strict_types=1);

namespace PhpDbTest\Sql\Ddl;

use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Sql\Ddl\AlterTable;
use PhpDb\Sql\Ddl\Column\ColumnInterface;
use PhpDb\Sql\Ddl\Column\Integer;
use PhpDb\Sql\Ddl\Column\Varchar;
use PhpDb\Sql\Ddl\CreateTable;
use PhpDb\Sql\Dialect\DialectInterface;
use PhpDb\Sql\Dialect\RenderContext;
use PhpDbTest\TestAsset\CallbackColumnRenderer;
use PhpDbTest\TestAsset\DialectPlatform;
use PhpDbTest\TestAsset\MappedDialect;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('unit')]
#[CoversMethod(CreateTable::class, 'processColumns')]
#[CoversMethod(CreateTable::class, 'processColumnDefinitions')]
#[CoversMethod(AlterTable::class, 'processAddColumns')]
#[CoversMethod(AlterTable::class, 'processChangeColumns')]
#[CoversMethod(AlterTable::class, 'processColumnDefinitions')]
final class ColumnDefinitionTest extends TestCase
{
    #[Test]
    public function aColumnIsStandardSqlWhereTheDialectRendersNoColumns(): void
    {
        $table = (new CreateTable('t'))->addColumn(new Integer('id'));

        static::assertSame(
            "CREATE TABLE \"t\" ( \n    \"id\" INTEGER NOT NULL \n)",
            $table->getSqlString(new DialectPlatform(new MappedDialect())),
        );
    }

    #[Test]
    public function alterTableRendersAChangedColumnThroughTheDialect(): void
    {
        $table = (new AlterTable('t'))->changeColumn('old', new Integer('id'));

        static::assertSame(
            "ALTER TABLE \"t\"\n  CHANGE COLUMN \"old\" \"id\" INTEGER NOT NULL <changeColumns:id>",
            $table->getSqlString($this->platformTaggingColumns()),
        );
    }

    #[Test]
    public function alterTableRendersAnAddedColumnThroughTheDialect(): void
    {
        $table = (new AlterTable('t'))->addColumn(new Integer('id'));

        static::assertSame(
            "ALTER TABLE \"t\"\n ADD COLUMN \"id\" INTEGER NOT NULL <addColumns:id>",
            $table->getSqlString($this->platformTaggingColumns()),
        );
    }

    #[Test]
    public function createTableRendersEachColumnThroughTheDialect(): void
    {
        $table = (new CreateTable('t'))->addColumn(new Integer('id'))
            ->addColumn(new Varchar('name', 20));

        static::assertSame(
            "CREATE TABLE \"t\" ( \n    \"id\" INTEGER NOT NULL <columns:id>,\n"
                . "    \"name\" VARCHAR(20) NOT NULL <columns:name> \n)",
            $table->getSqlString($this->platformTaggingColumns()),
        );
    }

    #[Test]
    public function theColumnRendererWorksThroughAContextThatIsNotPrepared(): void
    {
        $received = null;
        $platform = new DialectPlatform(new MappedDialect(columnRenderer: new CallbackColumnRenderer(
            static function (
                ColumnInterface $column,
                string $standard,
                string $clause,
                RenderContext $context,
            ) use (&$received): string {
                $received = $context;

                return $standard;
            },
        )));

        (new CreateTable('t'))->addColumn(new Integer('id'))
            ->getSqlString($platform);

        static::assertSame(
            [$platform, false],
            [$received?->platform, $received?->isPrepared()],
        );
    }

    #[Test]
    public function theColumnsOfOneClauseShareOneContext(): void
    {
        $contexts = [];
        $platform = new DialectPlatform(new MappedDialect(columnRenderer: new CallbackColumnRenderer(
            static function (
                ColumnInterface $column,
                string $standard,
                string $clause,
                RenderContext $context,
            ) use (&$contexts): string {
                $contexts[] = $context;

                return $standard;
            },
        )));

        (new CreateTable('t'))->addColumn(new Integer('id'))
            ->addColumn(new Varchar('name', 20))
            ->getSqlString($platform);

        static::assertSame([$contexts[0] ?? null, $contexts[0] ?? null], $contexts);
    }

    #[Test]
    public function theDialectIsNotAskedForAColumnRendererWhenThereAreNoColumns(): void
    {
        $dialect = $this->createMock(DialectInterface::class);
        $dialect->method('clauseRenderers')->willReturn([]);
        $dialect->expects($this->never())->method('columnRenderer');

        static::assertSame(
            "ALTER TABLE \"t\"\n   DROP COLUMN \"a\"",
            (new AlterTable('t'))->dropColumn('a')
                ->getSqlString(new DialectPlatform($dialect)),
        );
    }

    private function platformTaggingColumns(): PlatformInterface
    {
        return new DialectPlatform(
            new MappedDialect(columnRenderer: new CallbackColumnRenderer(
                static fn(
                    ColumnInterface $column,
                    string $standard,
                    string $clause,
                ): string => "{$standard} <{$clause}:{$column->getName()}>",
            )),
        );
    }
}
