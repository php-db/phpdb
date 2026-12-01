<?php

declare(strict_types=1);

namespace PhpDbTest\Sql\Ddl\Index;

use PhpDb\Sql\Argument\Identifier;
use PhpDb\Sql\Argument\Literal;
use PhpDb\Sql\Ddl\AlterTable;
use PhpDb\Sql\Ddl\CreateTable;
use PhpDb\Sql\Ddl\Index\Index;
use PhpDbTest\TestAsset\TrustingSql92Platform;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_map;

#[CoversMethod(Index::class, '__construct')]
#[CoversMethod(Index::class, 'setType')]
#[CoversMethod(Index::class, 'getType')]
#[CoversMethod(Index::class, 'getExpressionData')]
#[Group('unit')]
final class IndexTest extends TestCase
{
    /**
     * Unnamed indexes, with the expression spec and the SQL fragment each renders to.
     *
     * @return array<string, array{Index, string, list<string>, string}>
     */
    public static function unnamedIndexProvider(): array
    {
        return [
            'name omitted, single column'               => [
                new Index('foo'),
                'INDEX (%s)',
                ['foo'],
                'INDEX ("foo")',
            ],
            'null name, single column'                  => [
                new Index('foo', null),
                'INDEX (%s)',
                ['foo'],
                'INDEX ("foo")',
            ],
            'empty name, single column'                 => [
                new Index('foo', ''),
                'INDEX (%s)',
                ['foo'],
                'INDEX ("foo")',
            ],
            'null name, single column with length'      => [
                new Index('foo', null, [10]),
                'INDEX (%s(10))',
                ['foo'],
                'INDEX ("foo"(10))',
            ],
            'null name, multiple columns'               => [
                new Index(['foo', 'bar']),
                'INDEX (%s, %s)',
                ['foo', 'bar'],
                'INDEX ("foo", "bar")',
            ],
            'empty name, multiple columns with lengths' => [
                new Index(['foo', 'bar'], '', [10, 5]),
                'INDEX (%s(10), %s(5))',
                ['foo', 'bar'],
                'INDEX ("foo"(10), "bar"(5))',
            ],
            'null name, multiple columns, one length'   => [
                new Index(['foo', 'bar'], null, [10]),
                'INDEX (%s(10), %s)',
                ['foo', 'bar'],
                'INDEX ("foo"(10), "bar")',
            ],
        ];
    }

    #[Test]
    public function getExpressionData(): void
    {
        $uk = new Index('foo', 'my_uk');

        $expressionData = $uk->getExpressionData();

        static::assertSame('INDEX %s(%s)', $expressionData['spec']);
        static::assertEquals(
            [
                new Identifier('my_uk'),
                new Identifier('foo'),
            ],
            $expressionData['values'],
        );
    }

    /**
     * @param list<string> $columns
     */
    #[Test]
    #[DataProvider('unnamedIndexProvider')]
    public function getExpressionDataOmitsNameWhenUnnamed(
        Index $index,
        string $expectedSpec,
        array $columns,
        string $expectedSql,
    ): void {
        $expressionData = $index->getExpressionData();

        static::assertSame($expectedSpec, $expressionData['spec']);
        static::assertEquals(
            array_map(static fn(string $column): Identifier => new Identifier($column), $columns),
            $expressionData['values'],
        );
    }

    #[Test]
    public function getExpressionDataWithBtreeType(): void
    {
        $index = new Index('foo', 'my_idx');
        $index->setType('BTREE');

        $expressionData = $index->getExpressionData();

        static::assertSame('INDEX %s(%s) USING %s', $expressionData['spec']);
        static::assertEquals(
            [
                new Identifier('my_idx'),
                new Identifier('foo'),
                new Literal('BTREE'),
            ],
            $expressionData['values'],
        );
    }

    #[Test]
    public function getExpressionDataWithHashType(): void
    {
        $index = new Index('foo', 'my_idx');
        $index->setType('HASH');

        $expressionData = $index->getExpressionData();

        static::assertSame('INDEX %s(%s) USING %s', $expressionData['spec']);
        static::assertEquals(
            [
                new Identifier('my_idx'),
                new Identifier('foo'),
                new Literal('HASH'),
            ],
            $expressionData['values'],
        );
    }

    #[Test]
    public function getExpressionDataWithLength(): void
    {
        $key = new Index(['foo', 'bar'], 'my_uk', [10, 5]);

        $expressionData = $key->getExpressionData();

        static::assertSame('INDEX %s(%s(10), %s(5))', $expressionData['spec']);
        static::assertEquals(
            [
                new Identifier('my_uk'),
                new Identifier('foo'),
                new Identifier('bar'),
            ],
            $expressionData['values'],
        );
    }

    #[Test]
    public function getExpressionDataWithLengthUnmatched(): void
    {
        $key = new Index(['foo', 'bar'], 'my_uk', [10]);

        $expressionData = $key->getExpressionData();

        static::assertSame('INDEX %s(%s(10), %s)', $expressionData['spec']);
        static::assertEquals(
            [
                new Identifier('my_uk'),
                new Identifier('foo'),
                new Identifier('bar'),
            ],
            $expressionData['values'],
        );
    }

    #[Test]
    public function getExpressionDataWithoutNameKeepsLengthsAndType(): void
    {
        $index = new Index(['foo', 'bar'], null, [10]);
        $index->setType('BTREE');

        $expressionData = $index->getExpressionData();

        static::assertSame('INDEX (%s(10), %s) USING %s', $expressionData['spec']);
        static::assertEquals(
            [
                new Identifier('foo'),
                new Identifier('bar'),
                new Literal('BTREE'),
            ],
            $expressionData['values'],
        );
    }

    #[Test]
    public function getExpressionDataWithTypeAndLengths(): void
    {
        $index = new Index(['foo', 'bar'], 'my_idx', [10, 5]);
        $index->setType('BTREE');

        $expressionData = $index->getExpressionData();

        static::assertSame('INDEX %s(%s(10), %s(5)) USING %s', $expressionData['spec']);
        static::assertEquals(
            [
                new Identifier('my_idx'),
                new Identifier('foo'),
                new Identifier('bar'),
                new Literal('BTREE'),
            ],
            $expressionData['values'],
        );
    }

    #[Test]
    public function rendersNamedIndexInAlterTableAdd(): void
    {
        $alterTable = new AlterTable('t');
        $alterTable->addConstraint(new Index('foo', 'my_idx'));

        static::assertSame(
            "ALTER TABLE \"t\"\n    ADD INDEX \"my_idx\"(\"foo\")",
            $alterTable->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    public function rendersNamedIndexInCreateTable(): void
    {
        $createTable = new CreateTable('t');
        $createTable->addConstraint(new Index('foo', 'my_idx', [10]));

        static::assertSame(
            "CREATE TABLE \"t\" ( \n    INDEX \"my_idx\"(\"foo\"(10)) \n)",
            $createTable->getSqlString(new TrustingSql92Platform()),
        );
    }

    /**
     * @param list<string> $columns
     */
    #[Test]
    #[DataProvider('unnamedIndexProvider')]
    public function rendersUnnamedIndexInAlterTableAdd(
        Index $index,
        string $expectedSpec,
        array $columns,
        string $expectedSql,
    ): void {
        $alterTable = new AlterTable('t');
        $alterTable->addConstraint($index);

        static::assertSame(
            "ALTER TABLE \"t\"\n    ADD {$expectedSql}",
            $alterTable->getSqlString(new TrustingSql92Platform()),
        );
    }

    /**
     * @param list<string> $columns
     */
    #[Test]
    #[DataProvider('unnamedIndexProvider')]
    public function rendersUnnamedIndexInCreateTable(
        Index $index,
        string $expectedSpec,
        array $columns,
        string $expectedSql,
    ): void {
        $createTable = new CreateTable('t');
        $createTable->addConstraint($index);

        static::assertSame(
            "CREATE TABLE \"t\" ( \n    {$expectedSql} \n)",
            $createTable->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    public function setTypeAndGetType(): void
    {
        $index = new Index('foo', 'my_idx');
        static::assertNull($index->getType());

        $result = $index->setType('BTREE');
        static::assertSame($index, $result);
        static::assertSame('BTREE', $index->getType());
    }
}
