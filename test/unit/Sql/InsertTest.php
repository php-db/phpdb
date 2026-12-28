<?php

declare(strict_types=1);

namespace PhpDbTest\Sql;

use Override;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\Driver\PdoDriverInterface;
use PhpDb\Adapter\Driver\StatementInterface;
use PhpDb\Adapter\ParameterContainer;
use PhpDb\Adapter\StatementContainer;
use PhpDb\Sql\AbstractPreparableSql;
use PhpDb\Sql\Exception\InvalidArgumentException;
use PhpDb\Sql\Expression;
use PhpDb\Sql\Insert;
use PhpDb\Sql\Select;
use PhpDb\Sql\TableIdentifier;
use PhpDbTest\AdapterTestTrait;
use PhpDbTest\DeprecatedAssertionsTrait;
use PhpDbTest\TestAsset\ArrayColumnValueProvider;
use PhpDbTest\TestAsset\RawValueInsert;
use PhpDbTest\TestAsset\Replace;
use PhpDbTest\TestAsset\TrustingSql92Platform;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use TypeError;

use function sprintf;

#[IgnoreDeprecations]
#[RequiresPhp('<= 8.6')]
#[CoversMethod(Insert::class, '__construct')]
#[CoversMethod(Insert::class, 'into')]
#[CoversMethod(Insert::class, 'columns')]
#[CoversMethod(Insert::class, 'values')]
#[CoversMethod(Insert::class, 'select')]
#[CoversMethod(Insert::class, 'getRawState')]
#[CoversMethod(Insert::class, 'processInsert')]
#[CoversMethod(Insert::class, 'processSelect')]
#[CoversMethod(Insert::class, 'prepareStatement')]
#[CoversMethod(Insert::class, 'getSqlString')]
#[CoversMethod(Insert::class, '__set')]
#[CoversMethod(Insert::class, 'assertNoArrayValues')]
#[CoversMethod(Insert::class, '__unset')]
#[CoversMethod(Insert::class, '__isset')]
#[CoversMethod(Insert::class, '__get')]
#[CoversMethod(AbstractPreparableSql::class, 'unaliasTable')]
final class InsertTest extends TestCase
{
    use AdapterTestTrait;
    use DeprecatedAssertionsTrait;

    protected Insert $insert;

    /** @return array<string, array{array<string, string|TableIdentifier>, string}> */
    public static function aliasedTableProvider(): array
    {
        return [
            'table name'       => [['f' => 'foo'], '"foo"'],
            'table identifier' => [['f' => new TableIdentifier('foo', 'sch')], '"sch"."foo"'],
        ];
    }

    #[Test]
    public function columns(): void
    {
        $columns = ['foo', 'bar'];
        $this->insert->columns($columns);
        static::assertEquals($columns, $this->insert->getRawState('columns'));
    }

    /**
     * @throws ReflectionException
     */
    #[Test]
    #[Group('Laminas-4926')]
    public function emptyArrayValues(): void
    {
        $this->insert->values([]);
        static::assertEquals([], static::readAttribute($this->insert, 'columns'));
    }

    #[Test]
    public function getSqlString(): void
    {
        $this->insert->into('foo')->values(['bar' => 'baz', 'boo' => new Expression('NOW()'), 'bam' => null]);

        static::assertSame(
            'INSERT INTO "foo" ("bar", "boo", "bam") VALUES (\'baz\', NOW(), NULL)',
            $this->insert->getSqlString(new TrustingSql92Platform()),
        );

        // with TableIdentifier
        $this->insert = new Insert();
        $this->insert
            ->into(new TableIdentifier('foo', 'sch'))
            ->values(['bar' => 'baz', 'boo' => new Expression('NOW()'), 'bam' => null]);

        static::assertSame(
            'INSERT INTO "sch"."foo" ("bar", "boo", "bam") VALUES (\'baz\', NOW(), NULL)',
            $this->insert->getSqlString(new TrustingSql92Platform()),
        );

        // with Select
        $this->insert = new Insert();
        $select       = new Select();
        $this->insert->into('foo')->select($select->from('bar'));

        static::assertSame(
            'INSERT INTO "foo"  SELECT "bar".* FROM "bar"',
            $this->insert->getSqlString(new TrustingSql92Platform()),
        );

        // with Select and columns
        $this->insert->columns(['col1', 'col2']);
        static::assertSame(
            'INSERT INTO "foo" ("col1", "col2") SELECT "bar".* FROM "bar"',
            $this->insert->getSqlString(new TrustingSql92Platform()),
        );
    }

    /** @param array<array-key, mixed> $value */
    #[Test]
    #[DataProviderExternal(ArrayColumnValueProvider::class, 'arrayValues')]
    public function getSqlStringRejectsArrayValueAssignedBySubclass(array $value): void
    {
        $insert = new RawValueInsert('users');
        $insert->assignRaw('role', $value);

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(InvalidArgumentException::ARRAY_COLUMN_VALUE, 'role'));
        $insert->getSqlString(new TrustingSql92Platform());
    }

    /**
     * @param array<string, string|TableIdentifier> $table
     */
    #[Test]
    #[DataProvider('aliasedTableProvider')]
    public function getSqlStringRendersBareTableForAliasedTable(array $table, string $expected): void
    {
        $this->insert->into($table)->values(['bar' => 'baz']);

        static::assertSame(
            "INSERT INTO {$expected} (\"bar\") VALUES ('baz')",
            $this->insert->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    public function getSqlStringThrowsExceptionWhenNoValuesOrSelect(): void
    {
        $this->insert->into('foo');

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::MISSING_VALUES_OR_SELECT);
        $this->insert->getSqlString(new TrustingSql92Platform());
    }

    #[Test]
    public function getSqlStringUsingColumnsAndValuesMethods(): void
    {
        // With columns() and values()
        $this->insert
            ->into('foo')
            ->columns(['col1', 'col2', 'col3'])
            ->values(['val1', 'val2', 'val3']);
        static::assertSame(
            'INSERT INTO "foo" ("col1", "col2", "col3") VALUES (\'val1\', \'val2\', \'val3\')',
            $this->insert->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    public function getThrowsExceptionForNonExistentColumn(): void
    {
        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(InvalidArgumentException::UNKNOWN_COLUMN_KEY, 'nonexistent'));
        $this->insert->nonexistent;
    }

    #[Test]
    public function into(): void
    {
        $this->insert->into('table');
        static::assertSame('table', $this->insert->getRawState('table'));

        $tableIdentifier = new TableIdentifier('table', 'schema');
        $this->insert->into($tableIdentifier);
        static::assertEquals($tableIdentifier, $this->insert->getRawState('table'));
    }

    #[Test]
    public function magicGetReturnsAssignedValue(): void
    {
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $this->insert->foo = 'bar';
        static::assertSame('bar', $this->insert->foo);

        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $this->insert->foo = null;
        static::assertNull($this->insert->foo);
    }

    // @mago-expect lint:no-isset
    #[Test]
    public function magicIssetIsTrueForAssignedColumnEvenWhenNull(): void
    {
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $this->insert->foo = 'bar';
        /** @psalm-suppress RedundantCondition */
        static::assertTrue(isset($this->insert->foo));

        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $this->insert->foo = null;
        /** @psalm-suppress TypeDoesNotContainType */
        static::assertTrue(isset($this->insert->foo));
    }

    #[Test]
    public function magicSetAddsColumnAndValue(): void
    {
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $this->insert->foo = 'bar';
        static::assertEquals(['foo'], $this->insert->getRawState('columns'));
        static::assertEquals(['bar'], $this->insert->getRawState('values'));
    }

    /** @param array<array-key, mixed> $value */
    #[Test]
    #[DataProviderExternal(ArrayColumnValueProvider::class, 'arrayValues')]
    public function magicSetRejectsArrayValue(array $value): void
    {
        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(InvalidArgumentException::ARRAY_COLUMN_VALUE, 'role'));
        $this->insert->role = $value;
    }

    #[Test]
    public function magicUnsetRemovesColumnAndValue(): void
    {
        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $this->insert->foo = 'bar';
        static::assertEquals(['foo'], $this->insert->getRawState('columns'));
        static::assertEquals(['bar'], $this->insert->getRawState('values'));
        unset($this->insert->foo);
        static::assertEquals([], $this->insert->getRawState('columns'));
        static::assertEquals([], $this->insert->getRawState('values'));

        /** @psalm-suppress UndefinedMagicPropertyAssignment */
        $this->insert->foo = null;
        static::assertEquals(['foo'], $this->insert->getRawState('columns'));
        static::assertEquals([null], $this->insert->getRawState('values'));

        unset($this->insert->foo);
        static::assertEquals([], $this->insert->getRawState('columns'));
        static::assertEquals([], $this->insert->getRawState('values'));
    }

    #[Test]
    public function prepareStatement(): void
    {
        $mockDriver = $this->getMockBuilder(DriverInterface::class)->getMock();
        $mockDriver->expects($this->any())->method('getPrepareType')->willReturn('positional');
        $mockDriver->expects($this->any())->method('formatParameterName')->willReturn('?');
        $mockAdapter = $this->createMockAdapter($mockDriver);

        $mockStatement = $this->getMockBuilder(StatementInterface::class)->getMock();
        $pContainer    = new ParameterContainer([]);
        $mockStatement->expects($this->any())->method('getParameterContainer')->willReturn($pContainer);
        $mockStatement->expects($this->once())
            ->method('setSql')
            ->with(static::equalTo('INSERT INTO "foo" ("bar", "boo") VALUES (?, NOW())'));

        $this->insert->into('foo')->values(['bar' => 'baz', 'boo' => new Expression('NOW()')]);

        $this->insert->prepareStatement($mockAdapter, $mockStatement);

        // with TableIdentifier
        $this->insert = new Insert();

        $mockDriver = $this->getMockBuilder(DriverInterface::class)->getMock();
        $mockDriver->expects($this->any())->method('getPrepareType')->willReturn('positional');
        $mockDriver->expects($this->any())->method('formatParameterName')->willReturn('?');
        $mockAdapter = $this->createMockAdapter($mockDriver);

        $mockStatement = $this->getMockBuilder(StatementInterface::class)->getMock();
        $pContainer    = new ParameterContainer([]);
        $mockStatement->expects($this->any())->method('getParameterContainer')->willReturn($pContainer);
        $mockStatement->expects($this->once())
            ->method('setSql')
            ->with(static::equalTo('INSERT INTO "sch"."foo" ("bar", "boo") VALUES (?, NOW())'));

        $this->insert
            ->into(new TableIdentifier('foo', 'sch'))
            ->values(['bar' => 'baz', 'boo' => new Expression('NOW()')]);

        $this->insert->prepareStatement($mockAdapter, $mockStatement);
    }

    #[Test]
    public function prepareStatementCreatesParameterContainerWhenNotPresent(): void
    {
        $mockDriver = $this->getMockBuilder(DriverInterface::class)->getMock();
        $mockDriver->expects($this->any())->method('getPrepareType')->willReturn('positional');
        $mockDriver->expects($this->any())->method('formatParameterName')->willReturn('?');
        $mockAdapter = $this->createMockAdapter($mockDriver);

        $mockStatement = $this->getMockBuilder(StatementInterface::class)->getMock();
        $mockStatement->expects($this->once())
            ->method('getParameterContainer')
            ->willReturn(null);
        $mockStatement->expects($this->once())
            ->method('setParameterContainer')
            ->with(static::isInstanceOf(ParameterContainer::class))
            ->willReturnSelf();
        $mockStatement->expects($this->once())
            ->method('setSql')
            ->with(static::stringContains('INSERT INTO'))
            ->willReturnSelf();

        $this->insert->into('foo')->values(['bar' => 'baz']);

        $result = $this->insert->prepareStatement($mockAdapter, $mockStatement);

        static::assertSame($mockStatement, $result);
    }

    /** @param array<array-key, mixed> $value */
    #[Test]
    #[DataProviderExternal(ArrayColumnValueProvider::class, 'arrayValues')]
    public function prepareStatementRejectsArrayValueAssignedBySubclass(array $value): void
    {
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('getPrepareType')->willReturn('positional');
        $driver->method('formatParameterName')->willReturn('?');

        $statement = $this->createMock(StatementInterface::class);
        $statement->method('getParameterContainer')->willReturn(new ParameterContainer());
        $statement->expects($this->never())->method('setSql');

        $sql = new RawValueInsert('users');
        $sql->values(['name' => 'alice']);
        $sql->assignRaw('role', $value);

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(InvalidArgumentException::ARRAY_COLUMN_VALUE, 'role'));
        $sql->prepareStatement($this->createMockAdapter($driver), $statement);
    }

    #[Test]
    public function prepareStatementWithSelect(): void
    {
        $mockDriver = $this->getMockBuilder(DriverInterface::class)->getMock();
        $mockDriver->expects($this->any())->method('getPrepareType')->willReturn('positional');
        $mockDriver->expects($this->any())->method('formatParameterName')->willReturn('?');
        $mockAdapter = $this->createMockAdapter($mockDriver);

        $mockStatement = new StatementContainer();

        $select = new Select('bar');
        $this->insert
            ->into('foo')
            ->columns(['col1'])
            ->select($select->where(['x' => 5]))
            ->prepareStatement($mockAdapter, $mockStatement);

        static::assertSame(
            'INSERT INTO "foo" ("col1") SELECT "bar".* FROM "bar" WHERE "x" = ?',
            $mockStatement->getSql(),
        );
        $parameters = $mockStatement->getParameterContainer();
        static::assertInstanceOf(ParameterContainer::class, $parameters);

        $namedArray = $parameters->getNamedArray();
        static::assertSame(['subselect1where1' => 5], $namedArray);
    }

    #[Test]
    public function processInsertWithPdoDriverUsesDriverColumnQuoting(): void
    {
        $mockDriver = $this->getMockBuilder(PdoDriverInterface::class)->getMock();
        $mockDriver->expects($this->any())->method('getPrepareType')->willReturn('positional');
        $mockDriver->expects($this->any())
            ->method('formatParameterName')
            ->willReturnCallback(static fn(string $name): string => ":{$name}");
        $mockAdapter = $this->createMockAdapter($mockDriver);

        $mockStatement = new StatementContainer();

        $this->insert->into('foo')->values(['bar' => 'baz', 'boo' => 'qux']);

        $this->insert->prepareStatement($mockAdapter, $mockStatement);

        $sql = $mockStatement->getSql();
        static::assertStringContainsString(':c_0', $sql);
        static::assertStringContainsString(':c_1', $sql);
    }

    #[Test]
    public function quotesFloatValue(): void
    {
        $insert = (new Insert('t'))->values(['a' => 1.5]);

        static::assertSame(
            'INSERT INTO "t" ("a") VALUES (\'1.5\')',
            $insert->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    #[CoversNothing]
    public function specificationconstantsCouldBeOverridedByExtensionInGetSqlString(): void
    {
        $replace = new Replace();
        $replace->into('foo')
            ->values(['bar' => 'baz', 'boo' => new Expression('NOW()'), 'bam' => null]);

        static::assertSame(
            'REPLACE INTO "foo" ("bar", "boo", "bam") VALUES (\'baz\', NOW(), NULL)',
            $replace->getSqlString(new TrustingSql92Platform()),
        );

        // with TableIdentifier
        $replace = new Replace();
        $replace->into(new TableIdentifier('foo', 'sch'))
            ->values(['bar' => 'baz', 'boo' => new Expression('NOW()'), 'bam' => null]);

        static::assertSame(
            'REPLACE INTO "sch"."foo" ("bar", "boo", "bam") VALUES (\'baz\', NOW(), NULL)',
            $replace->getSqlString(new TrustingSql92Platform()),
        );
    }

    #[Test]
    #[CoversNothing]
    public function specificationconstantsCouldBeOverridedByExtensionInPrepareStatement(): void
    {
        $replace = new Replace();

        $mockDriver = $this->getMockBuilder(DriverInterface::class)->getMock();
        $mockDriver->expects($this->any())->method('getPrepareType')->willReturn('positional');
        $mockDriver->expects($this->any())->method('formatParameterName')->willReturn('?');
        $mockAdapter = $this->createMockAdapter($mockDriver);

        $mockStatement = $this->getMockBuilder(StatementInterface::class)->getMock();
        $pContainer    = new ParameterContainer([]);
        $mockStatement->expects($this->any())->method('getParameterContainer')->willReturn($pContainer);
        $mockStatement->expects($this->once())
            ->method('setSql')
            ->with(static::equalTo('REPLACE INTO "foo" ("bar", "boo") VALUES (?, NOW())'));

        $replace->into('foo')
            ->values(['bar' => 'baz', 'boo' => new Expression('NOW()')]);

        $replace->prepareStatement($mockAdapter, $mockStatement);

        // with TableIdentifier
        $replace = new Replace();

        $mockDriver = $this->getMockBuilder(DriverInterface::class)->getMock();
        $mockDriver->expects($this->any())->method('getPrepareType')->willReturn('positional');
        $mockDriver->expects($this->any())->method('formatParameterName')->willReturn('?');
        $mockAdapter = $this->createMockAdapter($mockDriver);

        $mockStatement = $this->getMockBuilder(StatementInterface::class)->getMock();
        $pContainer    = new ParameterContainer([]);
        $mockStatement->expects($this->any())->method('getParameterContainer')->willReturn($pContainer);
        $mockStatement->expects($this->once())
            ->method('setSql')
            ->with(static::equalTo('REPLACE INTO "sch"."foo" ("bar", "boo") VALUES (?, NOW())'));

        $replace->into(new TableIdentifier('foo', 'sch'))
            ->values(['bar' => 'baz', 'boo' => new Expression('NOW()')]);

        $replace->prepareStatement($mockAdapter, $mockStatement);
    }

    #[Test]
    public function unsetThrowsExceptionForNonExistentColumn(): void
    {
        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(InvalidArgumentException::UNKNOWN_COLUMN_KEY, 'nonexistent'));
        unset($this->insert->nonexistent);
    }

    #[Test]
    public function values(): void
    {
        $this->insert->values(['foo' => 'bar']);
        static::assertEquals(['foo'], $this->insert->getRawState('columns'));
        static::assertEquals(['bar'], $this->insert->getRawState('values'));

        // test will merge cols and values of previously set stuff
        $this->insert->values(['foo' => 'bax'], Insert::VALUES_MERGE);
        $this->insert->values(['boom' => 'bam'], Insert::VALUES_MERGE);
        static::assertEquals(['foo', 'boom'], $this->insert->getRawState('columns'));
        static::assertEquals(['bax', 'bam'], $this->insert->getRawState('values'));

        $this->insert->values(['foo' => 'bax']);
        static::assertEquals(['foo'], $this->insert->getRawState('columns'));
        static::assertEquals(['bax'], $this->insert->getRawState('values'));
    }

    #[Test]
    #[Group('Laminas-536')]
    public function valuesMerge(): void
    {
        $this->insert->into('foo')->values(['bar' => 'baz', 'boo' => new Expression('NOW()'), 'bam' => null]);
        $this->insert->into('foo')
            ->values(['qux' => 100], Insert::VALUES_MERGE);

        static::assertSame(
            'INSERT INTO "foo" ("bar", "boo", "bam", "qux") VALUES (\'baz\', NOW(), NULL, \'100\')',
            $this->insert->getSqlString(new TrustingSql92Platform()),
        );
    }

    /** @param array<array-key, mixed> $value */
    #[Test]
    #[DataProviderExternal(ArrayColumnValueProvider::class, 'arrayValues')]
    public function valuesRejectsArrayValue(array $value): void
    {
        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(InvalidArgumentException::ARRAY_COLUMN_VALUE, 'role'));
        $this->insert->into('users')->values(['name' => 'alice', 'role' => $value]);
    }

    /** @param array<array-key, mixed> $value */
    #[Test]
    #[DataProviderExternal(ArrayColumnValueProvider::class, 'arrayValues')]
    public function valuesRejectsArrayValueWithMergeFlag(array $value): void
    {
        $this->insert->into('users')->values(['name' => 'alice']);

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(InvalidArgumentException::ARRAY_COLUMN_VALUE, 'role'));
        $this->insert->values(['role' => $value], Insert::VALUES_MERGE);
    }

    #[Test]
    public function valuesThrowsExceptionWhenArrayMergeOverSelect(): void
    {
        $this->insert->values(new Select());

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(
            'An array of values cannot be provided with the merge flag when a PhpDb\Sql\Select instance already '
                . 'exists as the value source',
        );
        $this->insert->values(['foo' => 'bar'], Insert::VALUES_MERGE);
    }

    #[Test]
    public function valuesThrowsExceptionWhenNotArrayOrSelect(): void
    {
        self::expectException(TypeError::class);
        /** @psalm-suppress InvalidArgument */
        $this->insert->values(5);
    }

    #[Test]
    public function valuesThrowsExceptionWhenSelectMergeOverArray(): void
    {
        $this->insert->values(['foo' => 'bar']);

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::SELECT_WITH_MERGE_FLAG);
        $this->insert->values(new Select(), Insert::VALUES_MERGE);
    }

    /**
     * Sets up the fixture, for example, opens a network connection.
     * This method is called before a test is executed.
     */
    #[Override]
    protected function setUp(): void
    {
        $this->insert = new Insert();
    }
}
