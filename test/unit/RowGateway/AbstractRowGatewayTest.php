<?php

declare(strict_types=1);

namespace PhpDbTest\RowGateway;

use Override;
use PhpDb\Adapter\Adapter;
use PhpDb\Adapter\Driver\ConnectionInterface;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\Driver\ResultInterface;
use PhpDb\Adapter\Driver\StatementInterface;
use PhpDb\Adapter\ParameterContainer;
use PhpDb\RowGateway\AbstractRowGateway;
use PhpDb\RowGateway\Exception\InvalidArgumentException;
use PhpDb\RowGateway\Exception\RuntimeException;
use PhpDb\RowGateway\Feature\FeatureSet;
use PhpDb\RowGateway\RowGateway;
use PhpDb\Sql\Select;
use PhpDb\Sql\Sql;
use PhpDbTest\TestAsset\TrustingSql92Platform;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use ReflectionObject;

use function array_shift;
use function count;
use function sprintf;

#[IgnoreDeprecations]
#[CoversClass(AbstractRowGateway::class)]
final class AbstractRowGatewayTest extends TestCase
{
    /** @var Adapter&MockObject */
    protected Adapter|MockObject $mockAdapter;

    /** @var RowGateway */
    protected RowGateway|AbstractRowGateway|MockObject $rowGateway;

    /** @var ResultInterface&MockObject */
    protected ResultInterface|MockObject $mockResult;

    /** @var list<array{string, array<string, mixed>}> */
    private array $executed = [];

    /** @return array<string, array{'delete'|'save'}> */
    public static function initializingOperationProvider(): array
    {
        return [
            'delete' => ['delete'],
            'save'   => ['save'],
        ];
    }

    #[Test]
    public function countsPopulatedColumns(): void
    {
        $this->rowGateway->populate(['id' => 5, 'name' => 'foo'], true);
        static::assertSame(2, $this->rowGateway->count());
    }

    #[Test]
    public function delete(): void
    {
        $this->rowGateway->foo = 'bar';
        $affectedRows          = $this->rowGateway->delete();
        static::assertFalse($this->rowGateway->rowExistsInDatabase());
        static::assertSame(1, $affectedRows);
    }

    #[Test]
    public function deleteFiltersByThePrimaryKey(): void
    {
        $rowGateway = new RowGateway(['one', 'two'], 'foo', $this->recordingAdapter([]));
        $rowGateway->populate(['one' => 1, 'two' => 2, 'name' => 'foo'], true);

        $rowGateway->delete();

        static::assertSame(
            [['DELETE FROM "foo" WHERE "one" = ? AND "two" = ?', ['where1' => 1, 'where2' => 2]]],
            $this->executed,
        );
    }

    #[Test]
    public function deleteKeepsTheRowInTheDatabaseWhenNoRowWasDeleted(): void
    {
        $rowGateway = new RowGateway('id', 'foo', $this->recordingAdapter([], affectedRows: 0));
        $rowGateway->populate(['id' => 1], true);

        $rowGateway->delete();

        static::assertTrue($rowGateway->rowExistsInDatabase());
    }

    #[Test]
    public function deleteMarksTheRowAsNoLongerInTheDatabase(): void
    {
        $rowGateway = new RowGateway('id', 'foo', $this->recordingAdapter([]));
        $rowGateway->populate(['id' => 1], true);

        $rowGateway->delete();

        static::assertFalse($rowGateway->rowExistsInDatabase());
    }

    #[Test]
    public function deleteThrowsWhenTheStatementReturnsNoResult(): void
    {
        $nullStatement = $this->getMockBuilder(StatementInterface::class)->getMock();
        $nullStatement->method('execute')->willReturn(null);

        $driver = $this->getMockBuilder(DriverInterface::class)->getMock();
        $driver->method('createStatement')->willReturn($nullStatement);

        $adapter = $this->getMockBuilder(Adapter::class)
            ->onlyMethods([])
            ->setConstructorArgs([$driver, new TrustingSql92Platform()])
            ->getMock();

        $rowGateway = new RowGateway('id', 'foo', $adapter);
        $rowGateway->populate(['id' => 1], true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(RuntimeException::MISSING_STATEMENT_RESULT);

        $rowGateway->delete();
    }

    #[Test]
    public function exchangeArray(): void
    {
        $this->rowGateway->populate(['id' => 5, 'name' => 'foo'], true);
        static::assertEquals(['id' => 5, 'name' => 'foo'], $this->rowGateway->toArray());

        $oldData = $this->rowGateway->exchangeArray(['id' => 10, 'name' => 'bar']);

        /** @phpstan-ignore staticMethod.alreadyNarrowedType */
        static::assertIsArray($oldData);
        static::assertEquals(['id' => 5, 'name' => 'foo'], $oldData);

        static::assertSame(10, $this->rowGateway['id']);
        static::assertSame('bar', $this->rowGateway['name']);
        static::assertTrue($this->rowGateway->rowExistsInDatabase());
    }

    #[Test]
    public function getFeatureSetReturnsNullWhenNoneIsConfigured(): void
    {
        static::assertNull($this->rowGateway->getFeatureSet());
    }

    #[Test]
    public function getFeatureSetReturnsTheConfiguredFeatureSet(): void
    {
        $featureSet = $this->createStub(FeatureSet::class);
        $featureSet->method('setRowGateway')->willReturnSelf();
        $this->setRowGatewayState(['featureSet' => $featureSet]);

        static::assertSame($featureSet, $this->rowGateway->getFeatureSet());
    }

    #[Test]
    public function initializeAppliesItsFeatureEventsOnlyOnce(): void
    {
        $featureSet = $this->createMock(FeatureSet::class);
        $featureSet->method('setRowGateway')->willReturnSelf();
        $featureSet->expects($this->exactly(2))->method('apply');
        $this->setRowGatewayState(['featureSet' => $featureSet]);

        $this->rowGateway->initialize();
        $this->rowGateway->initialize();
    }

    #[Test]
    public function initializeBindsAndRunsAConfiguredFeatureSet(): void
    {
        $rowGateway = $this->getMockBuilder(AbstractRowGateway::class)->onlyMethods([])->getMock();
        $featureSet = $this->createMock(FeatureSet::class);
        $featureSet->expects($this->once())->method('setRowGateway')->with($rowGateway)->willReturnSelf();

        $applied = [];
        $featureSet->expects($this->exactly(2))
            ->method('apply')
            ->willReturnCallback(static function (string $method) use (&$applied): void {
                $applied[] = $method;
            });

        $refRowGateway = new ReflectionObject($rowGateway);
        $refRowGateway->getProperty('table')->setValue($rowGateway, 'foo');
        $refRowGateway->getProperty('primaryKeyColumn')->setValue($rowGateway, ['id']);
        $refRowGateway->getProperty('sql')->setValue($rowGateway, new Sql($this->mockAdapter));
        $refRowGateway->getProperty('featureSet')->setValue($rowGateway, $featureSet);

        $rowGateway->initialize();

        static::assertSame(['preInitialize', 'postInitialize'], $applied);
    }

    #[Test]
    public function initializeDoesNotCreateAFeatureSetWhenNoneIsConfigured(): void
    {
        $rowGateway = $this->getMockBuilder(AbstractRowGateway::class)->onlyMethods([])->getMock();

        $refRowGateway = new ReflectionObject($rowGateway);
        $refRowGateway->getProperty('table')->setValue($rowGateway, 'foo');
        $refRowGateway->getProperty('primaryKeyColumn')->setValue($rowGateway, ['id']);
        $refRowGateway->getProperty('sql')->setValue($rowGateway, new Sql($this->mockAdapter));

        $rowGateway->populate(['id' => 1, 'name' => 'test'], true);

        static::assertNull($refRowGateway->getProperty('featureSet')->getValue($rowGateway));
    }

    #[Test]
    public function initializeEarlyReturnWhenAlreadyInitialized(): void
    {
        $rowGateway        = new RowGateway('id', 'test_table', $this->mockAdapter);
        $refRowGateway     = new ReflectionObject($rowGateway);
        $isInitializedProp = $refRowGateway->getProperty('isInitialized');
        static::assertTrue($isInitializedProp->getValue($rowGateway));

        $featureSet = $this->createMock(FeatureSet::class);
        $featureSet->expects($this->never())->method('setRowGateway');
        $featureSet->expects($this->never())->method('apply');
        $refRowGateway->getProperty('featureSet')->setValue($rowGateway, $featureSet);

        $rowGateway->populate(['id' => 2, 'name' => 'bar'], true);

        static::assertSame($featureSet, $refRowGateway->getProperty('featureSet')->getValue($rowGateway));
    }

    #[Test]
    public function initializeOnlyRunsOnce(): void
    {
        $this->rowGateway->populate(['id' => 1, 'name' => 'foo'], true);

        $refRowGateway     = new ReflectionObject($this->rowGateway);
        $isInitializedProp = $refRowGateway->getProperty('isInitialized');
        static::assertTrue($isInitializedProp->getValue($this->rowGateway));

        $this->rowGateway->populate(['id' => 2, 'name' => 'bar'], true);

        static::assertSame(2, $this->rowGateway['id']);
        static::assertSame('bar', $this->rowGateway['name']);
    }

    #[Test]
    public function initializeThrowsExceptionWhenPrimaryKeyColumnIsNull(): void
    {
        $rowGateway = $this->getMockBuilder(AbstractRowGateway::class)->onlyMethods([])->getMock();

        $refRowGateway = new ReflectionObject($rowGateway);

        $tableProp = $refRowGateway->getProperty('table');
        $tableProp->setValue($rowGateway, 'foo');

        $sqlProp = $refRowGateway->getProperty('sql');
        $sqlProp->setValue($rowGateway, new Sql($this->mockAdapter));

        self::expectException(RuntimeException::class);
        self::expectExceptionMessage(RuntimeException::MISSING_PRIMARY_KEY_COLUMN);

        $rowGateway->populate(['name' => 'test']);
    }

    #[Test]
    public function initializeThrowsExceptionWhenSqlIsNull(): void
    {
        self::expectException(RuntimeException::class);
        self::expectExceptionMessage(RuntimeException::MISSING_SQL_OBJECT);

        $rowGateway = new RowGateway('id', 'temp_table', $this->mockAdapter);

        $refRowGateway = new ReflectionObject($rowGateway);

        $sqlProp = $refRowGateway->getProperty('sql');
        $sqlProp->setValue($rowGateway, null);

        $isInitializedProp = $refRowGateway->getProperty('isInitialized');
        $isInitializedProp->setValue($rowGateway, false);

        $rowGateway->populate(['name' => 'test']);
    }

    #[Test]
    public function initializeThrowsExceptionWhenTableIsNull(): void
    {
        self::expectException(RuntimeException::class);
        self::expectExceptionMessage(RuntimeException::MISSING_TABLE);

        $rowGateway = new RowGateway('id', 'temp_table', $this->mockAdapter);

        $refRowGateway = new ReflectionObject($rowGateway);
        $tableProp     = $refRowGateway->getProperty('table');
        $tableProp->setValue($rowGateway, null);

        $isInitializedProp = $refRowGateway->getProperty('isInitialized');
        $isInitializedProp->setValue($rowGateway, false);

        $rowGateway->populate(['name' => 'test']);
    }

    #[Test]
    public function magicGetReturnsTheColumnValue(): void
    {
        $this->rowGateway->testColumn = 'test';
        static::assertSame('test', $this->rowGateway->testColumn);
        static::assertSame('test', $this->rowGateway['testColumn']);
    }

    #[Test]
    public function magicGetThrowsForUnknownColumn(): void
    {
        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(InvalidArgumentException::INVALID_COLUMN, 'nonExistentColumn'));

        /** @phpstan-ignore property.notFound, expr.resultUnused */
        $this->rowGateway->nonExistentColumn;
    }

    #[Test]
    public function magicIssetReportsWhetherAColumnIsSet(): void
    {
        static::assertFalse($this->rowGateway->__isset('foo'));
        $this->rowGateway->foo = 'bar';
        static::assertTrue($this->rowGateway->__isset('foo'));
    }

    #[Test]
    public function magicSetAssignsTheColumnValue(): void
    {
        $this->rowGateway->testColumn = 'test';
        static::assertSame('test', $this->rowGateway->testColumn);
        static::assertSame('test', $this->rowGateway['testColumn']);
    }

    #[Test]
    public function magicUnsetClearsTheColumnValue(): void
    {
        $this->rowGateway->foo = 'bar';
        static::assertSame('bar', $this->rowGateway->foo);
        unset($this->rowGateway->foo);
        static::assertEmpty($this->rowGateway->foo);
        static::assertEmpty($this->rowGateway['foo']);
    }

    #[Test]
    public function offsetExists(): void
    {
        static::assertFalse($this->rowGateway->offsetExists('foo'));
        $this->rowGateway['foo'] = 'bar';
        static::assertTrue($this->rowGateway->offsetExists('foo'));
    }

    #[Test]
    public function offsetGet(): void
    {
        $this->rowGateway['testColumn'] = 'test';
        static::assertSame('test', $this->rowGateway->testColumn);
        static::assertSame('test', $this->rowGateway['testColumn']);
    }

    #[Test]
    public function offsetGetReturnsNullForAnUnknownColumn(): void
    {
        $this->rowGateway->populate(['id' => 5], true);

        static::assertNull($this->rowGateway['unknown']);
    }

    #[Test]
    public function offsetSet(): void
    {
        $this->rowGateway['testColumn'] = 'test';
        static::assertSame('test', $this->rowGateway->testColumn);
        static::assertSame('test', $this->rowGateway['testColumn']);
    }

    #[Test]
    public function offsetUnset(): void
    {
        $this->rowGateway['foo'] = 'bar';
        static::assertSame('bar', $this->rowGateway['foo']);
        unset($this->rowGateway['foo']);
        static::assertEmpty($this->rowGateway->foo);
        static::assertEmpty($this->rowGateway['foo']);
    }

    #[Test]
    #[DataProvider('initializingOperationProvider')]
    public function operationInitializesTheGatewayBeforeRunningItsStatements(string $operation): void
    {
        $statementsBeforeInitializing = null;
        $featureSet                   = $this->createStub(FeatureSet::class);
        $featureSet->method('setRowGateway')->willReturnSelf();
        $featureSet->method('apply')
            ->willReturnCallback(
                function (string $method) use (&$statementsBeforeInitializing): void {
                    if ('preInitialize' === $method) {
                        $statementsBeforeInitializing = count($this->executed);
                    }
                },
            );

        $this->rowGateway->populate(['id' => 1], true);
        $this->setRowGatewayState([
            'featureSet'    => $featureSet,
            'isInitialized' => false,
            'sql'           => new Sql($this->recordingAdapter([['id' => 1]])),
        ]);

        $this->rowGateway->{$operation}();

        static::assertSame(0, $statementsBeforeInitializing);
    }

    #[Test]
    public function populate(): void
    {
        $this->rowGateway->populate(['id' => 5, 'name' => 'foo']);
        static::assertSame(5, $this->rowGateway['id']);
        static::assertSame('foo', $this->rowGateway['name']);
        static::assertFalse($this->rowGateway->rowExistsInDatabase());

        $this->rowGateway->populate(['id' => 5, 'name' => 'foo'], true);
        static::assertTrue($this->rowGateway->rowExistsInDatabase());
    }

    #[Test]
    public function processPrimaryKeyData(): void
    {
        $this->rowGateway->populate(['id' => 5, 'name' => 'foo'], true);

        self::expectException(RuntimeException::class);
        self::expectExceptionMessage(sprintf(RuntimeException::MISSING_PRIMARY_KEY_DATA, 'id'));
        $this->rowGateway->populate(['boo' => 5, 'name' => 'foo'], true);
    }

    #[Test]
    public function rowExistsInDatabaseReturnsFalseWhenNew(): void
    {
        $this->rowGateway->populate(['name' => 'foo']);
        static::assertFalse($this->rowGateway->rowExistsInDatabase());
    }

    #[Test]
    public function rowExistsInDatabaseReturnsTrueAfterPopulateWithTrue(): void
    {
        $this->rowGateway->populate(['id' => 5, 'name' => 'foo'], true);
        static::assertTrue($this->rowGateway->rowExistsInDatabase());
    }

    #[Test]
    public function saveInsert(): void
    {
        $this->mockResult->expects($this->any())->method('current')->willReturn(['id' => 5, 'name' => 'foo']);
        $this->mockResult->expects($this->any())->method('getGeneratedValue')->willReturn(5);
        $this->rowGateway->populate(['name' => 'foo']);
        $this->rowGateway->save();
        static::assertSame(5, $this->rowGateway->id);
        static::assertSame(5, $this->rowGateway['id']);
    }

    /**
     * @throws ReflectionException
     * @throws Exception
     */
    #[Test]
    #[RequiresPhp('<= 8.6')]
    public function saveInsertMultiKey(): void
    {
        $this->rowGateway = $this->getMockBuilder(AbstractRowGateway::class)->onlyMethods([])->getMock();

        $mockSql = $this->getMockBuilder(Sql::class)
            ->setConstructorArgs([$this->mockAdapter])
            ->onlyMethods([])
            ->getMock();

        $rgPropertyValues = [
            'primaryKeyColumn' => ['one', 'two'],
            'table'            => 'foo',
            'sql'              => $mockSql,
        ];
        $this->setRowGatewayState($rgPropertyValues);

        $this->mockResult->expects($this->any())->method('current')->willReturn(['one' => 'foo', 'two' => 'bar']);

        // @todo Need to assert that $where was filled in

        $refRowGateway     = new ReflectionObject($this->rowGateway);
        $refRowGatewayProp = $refRowGateway->getProperty('primaryKeyData');

        $this->rowGateway->populate(['one' => 'foo', 'two' => 'bar']);

        static::assertNull($refRowGatewayProp->getValue($this->rowGateway));

        $this->rowGateway->save();

        static::assertEquals(['one' => 'foo', 'two' => 'bar'], $refRowGatewayProp->getValue($this->rowGateway));
    }

    #[Test]
    public function saveInsertReselectsByTheGeneratedPrimaryKey(): void
    {
        $rowGateway = new RowGateway('id', 'foo', $this->recordingAdapter([['id' => 42, 'name' => 'foo']], 42));
        $rowGateway->populate(['name' => 'foo']);

        $rowGateway->save();

        static::assertSame(['SELECT "foo".* FROM "foo" WHERE "id" = ?', ['where1' => 42]], $this->executed[1]);
    }

    #[Test]
    public function saveInsertWithoutAGeneratedValueReselectsByTheRowData(): void
    {
        $rowGateway = new RowGateway(['one', 'two'], 'foo', $this->recordingAdapter([['one' => 1, 'two' => 2]]));
        $rowGateway->populate(['one' => 1, 'two' => 2]);

        $rowGateway->save();

        static::assertSame(
            ['SELECT "foo".* FROM "foo" WHERE "one" = ? AND "two" = ?', ['where1' => 1, 'where2' => 2]],
            $this->executed[1],
        );
    }

    #[Test]
    public function saveThrowsWhenTheSavedRowCannotBeReadBack(): void
    {
        $this->mockResult->expects($this->any())->method('current')->willReturn(false);
        $this->rowGateway->populate(['id' => 6, 'name' => 'foo'], true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(RuntimeException::MISSING_SAVED_ROW);

        $this->rowGateway->save();
    }

    #[Test]
    public function saveUpdate(): void
    {
        $this->mockResult->expects($this->any())->method('current')->willReturn(['id' => 6, 'name' => 'foo']);
        $this->rowGateway->populate(['id' => 6, 'name' => 'foo'], true);
        $this->rowGateway->save();
        static::assertSame(6, $this->rowGateway['id']);
    }

    #[Test]
    public function saveUpdateChangingOneColumnOfACompositeKeyReselectsByTheNewKey(): void
    {
        $selectMock = $this->getMockBuilder(Select::class)
            ->onlyMethods(['where'])
            ->getMock();
        $selectMock->expects($this->once())
            ->method('where')
            ->with(static::equalTo(['one' => 1, 'two' => 3]))
            ->willReturn($selectMock);

        $sqlMock = $this->getMockBuilder(Sql::class)
            ->onlyMethods(['select'])
            ->setConstructorArgs([$this->mockAdapter])
            ->getMock();
        $sqlMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $this->setRowGatewayState(['primaryKeyColumn' => ['one', 'two'], 'sql' => $sqlMock]);

        $this->mockResult
            ->expects($this->any())
            ->method('current')
            ->willReturn(['one' => 1, 'two' => 3, 'name' => 'foo']);

        $this->rowGateway->populate(['one' => 1, 'two' => 2, 'name' => 'foo'], true);
        $this->rowGateway->two = 3;
        $this->rowGateway->save();

        static::assertEquals(['one' => 1, 'two' => 3, 'name' => 'foo'], $this->rowGateway->toArray());
    }

    #[Test]
    public function saveUpdateChangingPrimaryKey(): void
    {
        $selectMock = $this->getMockBuilder(Select::class)
            ->onlyMethods(['where'])
            ->getMock();
        $selectMock->expects($this->once())
            ->method('where')
            ->with(static::equalTo(['id' => 7]))
            ->willReturn($selectMock);

        $sqlMock = $this->getMockBuilder(Sql::class)
            ->onlyMethods(['select'])
            ->setConstructorArgs([$this->mockAdapter])
            ->getMock();
        $sqlMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $this->setRowGatewayState(['sql' => $sqlMock]);

        $this->mockResult
            ->expects($this->any())
            ->method('current')
            ->willReturn(['id' => 7, 'name' => 'fooUpdated']);

        $this->rowGateway->populate(['id' => 6, 'name' => 'foo'], true);
        $this->rowGateway->id = 7;
        $this->rowGateway->save();
        static::assertEquals(['id' => 7, 'name' => 'fooUpdated'], $this->rowGateway->toArray());
    }

    #[Test]
    public function saveUpdateWithMissingCompositeKeyColumnReselectsByTheOldKeyValue(): void
    {
        $selectMock = $this->getMockBuilder(Select::class)
            ->onlyMethods(['where'])
            ->getMock();
        $selectMock->expects($this->once())
            ->method('where')
            ->with(static::equalTo(['one' => 1, 'two' => 2]))
            ->willReturn($selectMock);

        $sqlMock = $this->getMockBuilder(Sql::class)
            ->onlyMethods(['select'])
            ->setConstructorArgs([$this->mockAdapter])
            ->getMock();
        $sqlMock->expects($this->any())
            ->method('select')
            ->willReturn($selectMock);

        $this->setRowGatewayState(['primaryKeyColumn' => ['one', 'two'], 'sql' => $sqlMock]);

        $this->mockResult
            ->expects($this->any())
            ->method('current')
            ->willReturn(['one' => 1, 'two' => 2, 'name' => 'bar']);

        $this->rowGateway->populate(['one' => 1, 'two' => 2, 'name' => 'foo'], true);
        // offsetUnset() nulls the column instead of removing it, so drop the key from the data directly
        $this->setRowGatewayState(['data' => ['one' => 1, 'name' => 'bar']]);
        $this->rowGateway->save();

        static::assertEquals(['one' => 1, 'two' => 2, 'name' => 'bar'], $this->rowGateway->toArray());
    }

    #[Test]
    public function toArray(): void
    {
        $this->rowGateway->populate(['id' => 5, 'name' => 'foo'], true);
        static::assertEquals(['id' => 5, 'name' => 'foo'], $this->rowGateway->toArray());
    }

    /**
     * @throws ReflectionException
     */
    #[RequiresPhp('<= 8.6')]
    protected function setRowGatewayState(array $properties): void
    {
        $refRowGateway = new ReflectionObject($this->rowGateway);
        foreach ($properties as $rgPropertyName => $rgPropertyValue) {
            $refRowGatewayProp = $refRowGateway->getProperty($rgPropertyName);
            $refRowGatewayProp->setValue($this->rowGateway, $rgPropertyValue);
        }
    }

    /**
     * @throws ReflectionException
     * @throws Exception
     */
    #[Override]
    protected function setUp(): void
    {
        $mockResult = $this->getMockBuilder(ResultInterface::class)->getMock();
        $mockResult->expects($this->any())->method('getAffectedRows')->willReturn(1);
        $this->mockResult = $mockResult;
        $mockStatement    = $this->getMockBuilder(StatementInterface::class)->getMock();
        $mockStatement->expects($this->any())->method('execute')->willReturn($mockResult);
        $mockConnection = $this->getMockBuilder(ConnectionInterface::class)->getMock();
        $mockDriver     = $this->getMockBuilder(DriverInterface::class)->getMock();
        $mockDriver->expects($this->any())->method('createStatement')->willReturn($mockStatement);
        $mockDriver->expects($this->any())->method('getConnection')->willReturn($mockConnection);

        $this->mockAdapter = $this->getMockBuilder(Adapter::class)
            ->onlyMethods([])
            ->setConstructorArgs(
                [
                    $mockDriver,
                    new TrustingSql92Platform(),
                ],
            )
            ->getMock();

        $this->rowGateway = $this->getMockBuilder(AbstractRowGateway::class)->onlyMethods([])->getMock();

        $rgPropertyValues = [
            'primaryKeyColumn' => ['id'],
            'table'            => 'foo',
            'sql'              => new Sql($this->mockAdapter),
        ];
        $this->setRowGatewayState($rgPropertyValues);
    }

    /**
     * Builds an adapter whose statements record their SQL and parameters in $this->executed.
     *
     * @param list<array<string, mixed>> $rows rows returned by current(), one per executed statement
     */
    private function recordingAdapter(
        array $rows,
        string|int|null $generatedValue = null,
        int $affectedRows = 1,
    ): Adapter {
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('formatParameterName')->willReturn('?');
        $driver->method('getConnection')->willReturn($this->createStub(ConnectionInterface::class));
        $driver->method('createStatement')
            ->willReturnCallback(
                function () use (&$rows, $generatedValue, $affectedRows): StatementInterface {
                    $sql        = '';
                    $parameters = new ParameterContainer();
                    $result     = $this->createStub(ResultInterface::class);
                    $result->method('getAffectedRows')->willReturn($affectedRows);
                    $result->method('getGeneratedValue')->willReturn($generatedValue);
                    $result->method('current')
                        ->willReturnCallback(static function () use (&$rows): mixed {
                            return array_shift($rows) ?? false;
                        });

                    $statement = $this->createStub(StatementInterface::class);
                    $statement->method('getParameterContainer')->willReturn($parameters);
                    $statement->method('setSql')
                        ->willReturnCallback(
                            static function (string $value) use (&$sql, $statement): StatementInterface {
                                $sql = $value;

                                return $statement;
                            },
                        );
                    $statement->method('execute')
                        ->willReturnCallback(
                            function () use (&$sql, $parameters, $result): ResultInterface {
                                $this->executed[] = [$sql, $parameters->getNamedArray()];

                                return $result;
                            },
                        );

                    return $statement;
                },
            );

        return new Adapter($driver, new TrustingSql92Platform());
    }
}
