<?php

declare(strict_types=1);

namespace PhpDbTest\Adapter;

use Closure;
use Override;
use PhpDb\Adapter\Exception\InvalidArgumentException;
use PhpDb\Adapter\ParameterContainer;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[CoversMethod(ParameterContainer::class, 'offsetExists')]
#[CoversMethod(ParameterContainer::class, 'offsetGet')]
#[CoversMethod(ParameterContainer::class, 'offsetSet')]
#[CoversMethod(ParameterContainer::class, 'offsetUnset')]
#[CoversMethod(ParameterContainer::class, 'setFromArray')]
#[CoversMethod(ParameterContainer::class, 'offsetSetMaxLength')]
#[CoversMethod(ParameterContainer::class, 'offsetGetMaxLength')]
#[CoversMethod(ParameterContainer::class, 'offsetHasMaxLength')]
#[CoversMethod(ParameterContainer::class, 'offsetUnsetMaxLength')]
#[CoversMethod(ParameterContainer::class, 'getMaxLengthIterator')]
#[CoversMethod(ParameterContainer::class, 'offsetSetErrata')]
#[CoversMethod(ParameterContainer::class, 'offsetGetErrata')]
#[CoversMethod(ParameterContainer::class, 'offsetHasErrata')]
#[CoversMethod(ParameterContainer::class, 'offsetUnsetErrata')]
#[CoversMethod(ParameterContainer::class, 'getErrataIterator')]
#[CoversMethod(ParameterContainer::class, 'getNamedArray')]
#[CoversMethod(ParameterContainer::class, 'count')]
#[CoversMethod(ParameterContainer::class, 'current')]
#[CoversMethod(ParameterContainer::class, 'next')]
#[CoversMethod(ParameterContainer::class, 'key')]
#[CoversMethod(ParameterContainer::class, 'valid')]
#[CoversMethod(ParameterContainer::class, 'rewind')]
#[CoversMethod(ParameterContainer::class, '__construct')]
#[CoversMethod(ParameterContainer::class, 'offsetSetReference')]
#[CoversMethod(ParameterContainer::class, 'getPositionalArray')]
#[CoversMethod(ParameterContainer::class, 'nameAt')]
#[CoversMethod(ParameterContainer::class, 'requireName')]
#[CoversMethod(ParameterContainer::class, 'requireDataName')]
#[Group('unit')]
final class ParameterContainerTest extends TestCase
{
    protected ParameterContainer $parameterContainer;

    /** @return array<string, array{Closure(ParameterContainer): mixed, mixed}> */
    public static function arrayAccessNamedOffsetProvider(): array
    {
        return [
            'offsetExists' => [
                static fn(ParameterContainer $c): bool => $c->offsetExists(
                    offset: 'foo',
                ),
                true,
            ],
            'offsetGet'    => [
                static fn(ParameterContainer $c): mixed => $c->offsetGet(
                    offset: 'foo',
                ),
                'bar',
            ],
            'offsetSet'    => [
                static function (ParameterContainer $c): mixed {
                    $c->offsetSet(
                        offset: 'baz',
                        value: 'qux',
                    );

                    return $c->offsetGet('baz');
                },
                'qux',
            ],
            'offsetUnset'  => [
                static function (ParameterContainer $c): bool {
                    $c->offsetUnset(
                        offset: 'foo',
                    );

                    return $c->offsetExists('foo');
                },
                false,
            ],
        ];
    }

    /** @return array<string, array{Closure(ParameterContainer): mixed}> */
    public static function unknownPositionProvider(): array
    {
        return [
            'get errata'       => [static fn(ParameterContainer $c): mixed => $c->offsetGetErrata(5)],
            'get max length'   => [static fn(ParameterContainer $c): mixed => $c->offsetGetMaxLength(5)],
            'set errata'       => [
                static function (ParameterContainer $c): void {
                    $c->offsetSetErrata(5, ParameterContainer::TYPE_INTEGER);
                },
            ],
            'set max length'   => [
                static function (ParameterContainer $c): void {
                    $c->offsetSetMaxLength(5, 10);
                },
            ],
            'unset errata'     => [
                static function (ParameterContainer $c): void {
                    $c->offsetUnsetErrata(5);
                },
            ],
            'unset max length' => [
                static function (ParameterContainer $c): void {
                    $c->offsetUnsetMaxLength(5);
                },
            ],
        ];
    }

    #[Test]
    #[DataProvider('arrayAccessNamedOffsetProvider')]
    public function arrayAccessMethodsTakeTheOffsetNamedArgument(Closure $operation, mixed $expected): void
    {
        static::assertSame($expected, $operation($this->parameterContainer));
    }

    #[Test]
    public function constructorWithDataPopulatesContainer(): void
    {
        $container = new ParameterContainer(['a' => 1, 'b' => 2]);

        static::assertSame(2, $container->count());
        static::assertSame(1, $container->offsetGet('a'));
        static::assertSame(2, $container->offsetGet('b'));
    }

    #[Test]
    #[TestDox('unit test: Test count() returns the proper count')]
    public function countsStoredParameters(): void
    {
        static::assertSame(1, $this->parameterContainer->count());
    }

    #[Test]
    #[TestDox('unit test: Test current() returns the current element when used as an iterator')]
    public function current(): void
    {
        $value = $this->parameterContainer->current();
        static::assertSame('bar', $value);
    }

    #[Test]
    #[TestDox('unit test: Test getErrataIterator() will return an iterator for the errata data')]
    public function getErrataIterator(): void
    {
        $this->parameterContainer->offsetSetErrata('foo', ParameterContainer::TYPE_INTEGER);
        $data = $this->parameterContainer->getErrataIterator();
        static::assertInstanceOf('ArrayIterator', $data);
    }

    #[Test]
    #[TestDox('unit test: Test getMaxLengthIterator() will return an iterator for the errata data')]
    public function getMaxLengthIterator(): void
    {
        $this->parameterContainer->offsetSetMaxLength('foo', 100);
        $data = $this->parameterContainer->getMaxLengthIterator();
        static::assertInstanceOf('ArrayIterator', $data);
    }

    #[Test]
    #[TestDox('unit test: Test getNamedArray()')]
    public function getNamedArray(): void
    {
        $data = $this->parameterContainer->getNamedArray();
        static::assertEquals(['foo' => 'bar'], $data);
    }

    #[Test]
    public function getPositionalArrayReturnsValues(): void
    {
        $container = new ParameterContainer(['a' => 1, 'b' => 2, 'c' => 3]);

        static::assertSame([1, 2, 3], $container->getPositionalArray());
    }

    #[Test]
    #[TestDox("unit test: Test key() returns the name of the current item's name")]
    public function key(): void
    {
        static::assertSame('foo', $this->parameterContainer->key());
    }

    #[Test]
    #[TestDox('unit test: Test next() increases the pointer when used as an iterator')]
    public function next(): void
    {
        $this->parameterContainer['bar'] = 'baz';
        $this->parameterContainer->next();
        static::assertSame('baz', $this->parameterContainer->current());
    }

    // @mago-expect lint:no-isset
    #[Test]
    #[TestDox('unit test: Test offsetExists() returns proper values via method call and isset()')]
    public function offsetExists(): void
    {
        static::assertTrue($this->parameterContainer->offsetExists('foo'));
        static::assertTrue(isset($this->parameterContainer['foo']));
        static::assertFalse($this->parameterContainer->offsetExists('bar'));
        static::assertFalse(isset($this->parameterContainer['bar']));
    }

    #[Test]
    public function offsetExistsIsFalseForANullValue(): void
    {
        $container = new ParameterContainer(['foo' => null]);

        static::assertFalse($container->offsetExists('foo'));
    }

    #[Test]
    #[TestDox('unit test: Test offsetGet() returns proper values via method call and array access')]
    public function offsetGet(): void
    {
        static::assertSame('bar', $this->parameterContainer->offsetGet('foo'));
        static::assertSame('bar', $this->parameterContainer['foo']);

        static::assertNull($this->parameterContainer->offsetGet('bar'));

        // @todo determine what should come back here
    }

    #[Test]
    #[TestDox('unit test: Test offsetGetErrata() return persisted errata data, if it exists')]
    public function offsetGetErrata(): void
    {
        $this->parameterContainer->offsetSetErrata('foo', ParameterContainer::TYPE_INTEGER);
        static::assertEquals(ParameterContainer::TYPE_INTEGER, $this->parameterContainer->offsetGetErrata('foo'));
    }

    #[Test]
    public function offsetGetErrataByPositionalIndex(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetErrata('foo', ParameterContainer::TYPE_INTEGER);

        static::assertSame(ParameterContainer::TYPE_INTEGER, $container->offsetGetErrata(0));
    }

    #[Test]
    public function offsetGetErrataReturnsNullWhenTheParameterHasNoErrata(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);

        static::assertNull($container->offsetGetErrata('foo'));
    }

    #[Test]
    public function offsetGetErrataThrowsWhenNameDoesNotExist(): void
    {
        $container = new ParameterContainer();

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::MISSING_DATA);

        $container->offsetGetErrata('nonexistent');
    }

    #[Test]
    public function offsetGetMaxLengthByPositionalIndex(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetMaxLength('foo', 50);

        static::assertSame(50, $container->offsetGetMaxLength(0));
    }

    #[Test]
    public function offsetGetMaxLengthReturnsNullWhenTheParameterHasNoMaxLength(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);

        static::assertNull($container->offsetGetMaxLength('foo'));
    }

    #[Test]
    public function offsetGetMaxLengthThrowsWhenNameDoesNotExist(): void
    {
        $container = new ParameterContainer();

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::MISSING_DATA);

        $container->offsetGetMaxLength('nonexistent');
    }

    #[Test]
    public function offsetGetResolvesAColonPrefixedNameThroughTheNameMapping(): void
    {
        $container = new ParameterContainer();
        $container->offsetSet('c_0', ':alias');
        $container->offsetSet('c_0', 'value');

        static::assertSame('value', $container->offsetGet(':alias'));
    }

    #[Test]
    public function offsetGetReturnsNullForAMappedNameWhoseParameterIsNotSet(): void
    {
        $container = new ParameterContainer();
        $container->offsetSet('c_0', ':alias');
        $container->offsetUnset('c_0');

        static::assertNull($container->offsetGet('alias'));
    }

    #[Test]
    public function offsetGetReturnsNullForAnIntegerNameThatIsNotSet(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);

        static::assertNull($container->offsetGet(5));
    }

    #[Test]
    #[TestDox('unit test: Test offsetHasErrata() will check if errata exists for a particular key')]
    public function offsetHasErrata(): void
    {
        $this->parameterContainer->offsetSetErrata('foo', ParameterContainer::TYPE_INTEGER);
        static::assertTrue($this->parameterContainer->offsetHasErrata('foo'));
    }

    #[Test]
    public function offsetHasErrataByPositionalIndex(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetErrata('foo', ParameterContainer::TYPE_STRING);

        static::assertTrue($container->offsetHasErrata(0));
    }

    #[Test]
    public function offsetHasErrataIsFalseForAnUnknownPosition(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetErrata('foo', ParameterContainer::TYPE_INTEGER);

        static::assertFalse($container->offsetHasErrata(5));
    }

    #[Test]
    #[TestDox('unit test: Test offsetHasMaxLength() will check if errata exists for a particular key')]
    public function offsetHasMaxLength(): void
    {
        $this->parameterContainer->offsetSetMaxLength('foo', 100);
        static::assertTrue($this->parameterContainer->offsetHasMaxLength('foo'));
    }

    #[Test]
    public function offsetHasMaxLengthByPositionalIndex(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetMaxLength('foo', 50);

        static::assertTrue($container->offsetHasMaxLength(0));
    }

    #[Test]
    public function offsetHasMaxLengthIsFalseForAnUnknownPosition(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetMaxLength('foo', 10);

        static::assertFalse($container->offsetHasMaxLength(5));
    }

    #[Test]
    #[TestDox('unit test: Test offsetSet() works via method call and array access')]
    public function offsetSet(): void
    {
        $this->parameterContainer->offsetSet('boo', 'baz');
        static::assertSame('baz', $this->parameterContainer->offsetGet('boo'));

        $this->parameterContainer->offsetSet('1', 'book', ParameterContainer::TYPE_STRING, 4);
        static::assertEquals(
            ['foo' => 'bar', 'boo' => 'baz', '1' => 'book'],
            $this->parameterContainer->getNamedArray(),
        );

        static::assertSame('string', $this->parameterContainer->offsetGetErrata('1'));
        static::assertSame(4, $this->parameterContainer->offsetGetMaxLength('1'));

        // test that setting an index applies to correct named parameter
        $this->parameterContainer[0] = 'Zero';
        $this->parameterContainer[1] = 'One';
        static::assertEquals(
            ['foo' => 'Zero', 'boo' => 'One', '1' => 'book'],
            $this->parameterContainer->getNamedArray(),
        );
        static::assertEquals(
            [0 => 'Zero', 1 => 'One', 2 => 'book'],
            $this->parameterContainer->getPositionalArray(),
        );

        // test no-index applies
        $this->parameterContainer['buffer'] = 'A buffer Element';
        $this->parameterContainer[]         = 'Second To Last';
        $this->parameterContainer[]         = 'Last';
        static::assertEquals(
            [
                'foo'    => 'Zero',
                'boo'    => 'One',
                '1'      => 'book',
                'buffer' => 'A buffer Element',
                '4'      => 'Second To Last',
                '5'      => 'Last',
            ],
            $this->parameterContainer->getNamedArray(),
        );
        static::assertEquals(
            [0 => 'Zero', 1 => 'One', 2 => 'book', 3 => 'A buffer Element', 4 => 'Second To Last', 5 => 'Last'],
            $this->parameterContainer->getPositionalArray(),
        );
    }

    #[Test]
    #[TestDox('
        unit test: Test offsetSetMaxLength() will persist errata data
        unit test: Test offsetGetMaxLength() return persisted errata data, if it exists
    ')]
    public function offsetSetAndGetMaxLength(): void
    {
        $this->parameterContainer->offsetSetMaxLength('foo', 100);
        static::assertSame(100, $this->parameterContainer->offsetGetMaxLength('foo'));
    }

    #[Test]
    public function offsetSetAtAKnownPositionDoesNotAddAPosition(): void
    {
        $container = new ParameterContainer(['a' => 'one']);
        $container->offsetSet(0, 'two');
        $container->offsetSet(1, 'three');

        static::assertSame(['a' => 'two', 1 => 'three'], $container->getNamedArray());
    }

    #[Test]
    #[TestDox('unit test: Test offsetSetErrata() will persist errata data')]
    public function offsetSetErrata(): void
    {
        $this->parameterContainer->offsetSetErrata('foo', ParameterContainer::TYPE_INTEGER);
        static::assertEquals(ParameterContainer::TYPE_INTEGER, $this->parameterContainer->offsetGetErrata('foo'));
    }

    #[Test]
    public function offsetSetErrataByPositionalIndex(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetErrata(0, ParameterContainer::TYPE_STRING);

        static::assertSame(ParameterContainer::TYPE_STRING, $container->offsetGetErrata('foo'));
    }

    #[Test]
    public function offsetSetMaxLengthByPositionalIndex(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetMaxLength(0, 50);

        static::assertSame(50, $container->offsetGetMaxLength('foo'));
    }

    #[Test]
    public function offsetSetReferenceCreatesReference(): void
    {
        $container = new ParameterContainer(['source' => 'original']);
        $container->offsetSetReference('alias', 'source');

        static::assertSame('original', $container->offsetGet('alias'));
    }

    #[Test]
    public function offsetSetThrowsOnInvalidKeyType(): void
    {
        $container = new ParameterContainer();

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::INVALID_KEY_TYPE);

        $container->offsetSet(1.5, 'value');
    }

    #[Test]
    public function offsetSetWithIntNotInPositionsCastsToString(): void
    {
        $container = new ParameterContainer();
        $container->offsetSet(5, 'value');

        static::assertSame('value', $container->offsetGet('5'));
    }

    #[Test]
    public function offsetSetWithNameMappingMatchForNonColonName(): void
    {
        $container = new ParameterContainer();
        $container->offsetSet('c_0', ':myparam');
        $container->offsetSet('myparam', 'updated');

        static::assertSame('updated', $container->offsetGet('c_0'));
    }

    #[Test]
    #[TestDox('unit test: Test offsetUnset() works via method call and array access')]
    public function offsetUnset(): void
    {
        $this->parameterContainer->offsetSet('boo', 'baz');
        static::assertTrue($this->parameterContainer->offsetExists('boo'));

        $this->parameterContainer->offsetUnset('boo');
        static::assertFalse($this->parameterContainer->offsetExists('boo'));
    }

    #[Test]
    public function offsetUnsetByPositionalIndex(): void
    {
        $container = new ParameterContainer(['a' => 'one', 'b' => 'two']);
        $container->offsetUnset(0);

        static::assertFalse($container->offsetExists('a'));
        static::assertTrue($container->offsetExists('b'));
    }

    #[Test]
    #[TestDox('unit test: Test offsetUnsetErrata() will unset data for a particular key')]
    public function offsetUnsetErrata(): void
    {
        $this->parameterContainer->offsetSetErrata('foo', ParameterContainer::TYPE_INTEGER);
        $this->parameterContainer->offsetUnsetErrata('foo');
        static::assertNull($this->parameterContainer->offsetGetErrata('foo'));
    }

    #[Test]
    public function offsetUnsetErrataByPositionalIndex(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetErrata('foo', ParameterContainer::TYPE_STRING);
        $container->offsetUnsetErrata(0);

        static::assertNull($container->offsetGetErrata('foo'));
    }

    #[Test]
    public function offsetUnsetErrataThrowsWhenNameDoesNotExist(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::MISSING_DATA);

        $container->offsetUnsetErrata('foo');
    }

    #[Test]
    public function offsetUnsetKeepsThePositionOfTheName(): void
    {
        $container = new ParameterContainer(['a' => 'one', 'b' => 'two']);
        $container->offsetUnset(0);
        $container->offsetSet(0, 'again');

        static::assertSame(['b' => 'two', 'a' => 'again'], $container->getNamedArray());
    }

    #[Test]
    #[TestDox('unit test: Test offsetUnsetMaxLength() will unset data for a particular key')]
    public function offsetUnsetMaxLength(): void
    {
        $this->parameterContainer->offsetSetMaxLength('foo', 100);
        $this->parameterContainer->offsetUnsetMaxLength('foo');
        static::assertNull($this->parameterContainer->offsetGetMaxLength('foo'));
    }

    #[Test]
    public function offsetUnsetMaxLengthByPositionalIndex(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);
        $container->offsetSetMaxLength('foo', 50);
        $container->offsetUnsetMaxLength(0);

        static::assertNull($container->offsetGetMaxLength('foo'));
    }

    #[Test]
    public function offsetUnsetMaxLengthThrowsWhenNameDoesNotExist(): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::MISSING_DATA);

        $container->offsetUnsetMaxLength('foo');
    }

    /** @param Closure(ParameterContainer): mixed $call */
    #[Test]
    #[DataProvider('unknownPositionProvider')]
    public function rejectsAnIntegerNameThatIsNotAPosition(Closure $call): void
    {
        $container = new ParameterContainer(['foo' => 'bar']);

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::MISSING_DATA);

        $call($container);
    }

    #[Test]
    #[TestDox('unit test: Test rewind() resets the iterators pointer')]
    public function rewind(): void
    {
        $this->parameterContainer->offsetSet('bar', 'baz');
        $this->parameterContainer->next();
        static::assertSame('bar', $this->parameterContainer->key());
        $this->parameterContainer->rewind();
        static::assertSame('foo', $this->parameterContainer->key());
    }

    #[Test]
    #[TestDox('unit test: Test setFromArray() will populate the container')]
    public function setFromArray(): void
    {
        $this->parameterContainer->setFromArray(['bar' => 'baz']);
        static::assertSame('baz', $this->parameterContainer['bar']);
    }

    /**
     * Handle statement parameters - https://github.com/laminas/laminas-db/issues/47
     *
     * @see Insert::procesInsert as example
     */
    #[Test]
    public function setFromArrayNamed(): void
    {
        $this->parameterContainer->offsetSet('c_0', ':myparam');
        $this->parameterContainer->setFromArray([':myparam' => 'baz']);
        static::assertSame('baz', $this->parameterContainer['c_0']);
        static::assertSame('baz', $this->parameterContainer[':myparam']);
    }

    #[Test]
    #[TestDox('unit test: Test valid() returns whether the iterators current position is valid')]
    public function valid(): void
    {
        static::assertTrue($this->parameterContainer->valid());
        $this->parameterContainer->next();
        static::assertFalse($this->parameterContainer->valid());
    }

    /**
     * Sets up the fixture, for example, opens a network connection.
     * This method is called before a test is executed.
     */
    #[Override]
    protected function setUp(): void
    {
        $this->parameterContainer = new ParameterContainer(['foo' => 'bar']);
    }
}
