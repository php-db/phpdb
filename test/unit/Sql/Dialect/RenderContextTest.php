<?php

declare(strict_types=1);

namespace PhpDbTest\Sql\Dialect;

use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\ParameterContainer;
use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Sql\Dialect\RenderContext;
use PhpDb\Sql\Exception\InvalidArgumentException;
use PhpDb\Sql\Expression;
use PhpDb\Sql\ExpressionInterface;
use PhpDb\Sql\Select;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function in_array;

#[Group('unit')]
#[CoversClass(RenderContext::class)]
final class RenderContextTest extends TestCase
{
    /** @return array<string, array{int|string}> */
    public static function notANonNegativeIntegerProvider(): array
    {
        return [
            'negative integer' => [-1],
            'decimal string'   => ['1.5'],
            'signed string'    => ['+5'],
            'words'            => ['5; DROP TABLE users'],
            'empty string'     => [''],
        ];
    }

    /** @return array<string, array{list<'driver'|'container'>}> */
    public static function notPreparedProvider(): array
    {
        return [
            'driver only'              => [['driver']],
            'parameter container only' => [['container']],
            'neither'                  => [[]],
        ];
    }

    /** @param list<'driver'|'container'> $collaborators */
    #[Test]
    #[DataProvider('notPreparedProvider')]
    public function isNotPreparedWithoutBothADriverAndAParameterContainer(array $collaborators): void
    {
        $context = $this->context(
            driver: in_array('driver', $collaborators, strict: true) ? $this->driver() : null,
            parameterContainer: in_array('container', $collaborators, strict: true) ? new ParameterContainer() : null,
        );

        static::assertFalse($context->isPrepared());
    }

    #[Test]
    public function isPreparedWithBothADriverAndAParameterContainer(): void
    {
        static::assertTrue($this->context($this->driver(), new ParameterContainer())->isPrepared());
    }

    #[Test]
    public function quoteIdentifierQuotesThroughThePlatform(): void
    {
        static::assertSame('[name]', $this->context()->quoteIdentifier('name'));
    }

    #[Test]
    public function renderExpressionHandsTheStatementItsOwnRenderState(): void
    {
        $platform   = $this->platform();
        $driver     = $this->driver();
        $container  = new ParameterContainer();
        $expression = new Expression('NOW()');
        $received   = [];

        $context = new RenderContext(
            $platform,
            $driver,
            $container,
            '',
            static function (
                ExpressionInterface $expression,
                PlatformInterface $platform,
                ?DriverInterface $driver,
                ?ParameterContainer $parameterContainer,
                ?string $parameterPrefix,
            ) use (&$received): string {
                $received = [$expression, $platform, $driver, $parameterContainer, $parameterPrefix];

                return 'rendered expression';
            },
            static fn(): string => '',
        );

        static::assertSame(
            ['rendered expression', [$expression, $platform, $driver, $container, 'order']],
            [$context->renderExpression($expression, 'order'), $received],
        );
    }

    #[Test]
    public function renderIntegerAcceptsANumericStringBeyondTheIntegerRange(): void
    {
        static::assertSame(
            '18446744073709551615',
            $this->context()->renderInteger('18446744073709551615', 'limit'),
        );
    }

    #[Test]
    public function renderIntegerBindsAnIntegerUnderTheStatementPrefixWhenPrepared(): void
    {
        $container = new ParameterContainer();
        $context   = $this->context($this->driver(), $container, 'subselect1');

        $placeholder = $context->renderInteger(10, 'limit');

        static::assertSame(
            [':subselect1limit', ['subselect1limit' => 10], ParameterContainer::TYPE_INTEGER],
            [$placeholder, $container->getNamedArray(), $container->offsetGetErrata('subselect1limit')],
        );
    }

    #[Test]
    public function renderIntegerDoesNotBindWithoutAParameterContainer(): void
    {
        static::assertSame('10', $this->context(driver: $this->driver())->renderInteger(10, 'limit'));
    }

    #[Test]
    #[DataProvider('notANonNegativeIntegerProvider')]
    public function renderIntegerRejectsAnythingButANonNegativeInteger(int|string $value): void
    {
        $context = $this->context();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('expects a non-negative integer');
        $context->renderInteger($value, 'limit');
    }

    #[Test]
    public function renderIntegerRendersTheBareIntegerWhenNotPrepared(): void
    {
        static::assertSame('10', $this->context()->renderInteger(10, 'limit'));
    }

    #[Test]
    public function renderSubselectHandsTheStatementItsOwnRenderState(): void
    {
        $platform  = $this->platform();
        $driver    = $this->driver();
        $container = new ParameterContainer();
        $subselect = new Select('foo');
        $received  = [];

        $context = new RenderContext(
            $platform,
            $driver,
            $container,
            '',
            static fn(): string => '',
            static function (
                Select $select,
                PlatformInterface $platform,
                ?DriverInterface $driver,
                ?ParameterContainer $parameterContainer,
            ) use (&$received): string {
                $received = [$select, $platform, $driver, $parameterContainer];

                return 'rendered subselect';
            },
        );

        static::assertSame(
            ['rendered subselect', [$subselect, $platform, $driver, $container]],
            [$context->renderSubselect($subselect), $received],
        );
    }

    #[Test]
    public function renderValueBindsUnderTheStatementPrefixWhenPrepared(): void
    {
        $container = new ParameterContainer();
        $context   = $this->context($this->driver(), $container, 'subselect1');

        $placeholder = $context->renderValue('PG', 'rating', ParameterContainer::TYPE_STRING);

        static::assertSame(
            [':subselect1rating', ['subselect1rating' => 'PG'], ParameterContainer::TYPE_STRING],
            [$placeholder, $container->getNamedArray(), $container->offsetGetErrata('subselect1rating')],
        );
    }

    #[Test]
    public function renderValueDoesNotBindWithoutADriver(): void
    {
        $container = new ParameterContainer();

        $this->context(parameterContainer: $container)->renderValue('PG', 'rating');

        static::assertSame([], $container->getNamedArray());
    }

    #[Test]
    public function renderValueQuotesThroughThePlatformWhenNotPrepared(): void
    {
        static::assertSame('<PG>', $this->context()->renderValue('PG', 'rating'));
    }

    private function context(
        ?DriverInterface $driver = null,
        ?ParameterContainer $parameterContainer = null,
        string $parameterPrefix = '',
    ): RenderContext {
        return new RenderContext(
            $this->platform(),
            $driver,
            $parameterContainer,
            $parameterPrefix,
            static fn(): string => '',
            static fn(): string => '',
        );
    }

    private function driver(): DriverInterface
    {
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('formatParameterName')->willReturnCallback(static fn(string $name): string => ":{$name}");

        return $driver;
    }

    private function platform(): PlatformInterface
    {
        $platform = $this->createStub(PlatformInterface::class);
        $platform->method('quoteIdentifier')->willReturnCallback(static fn(string $name): string => "[{$name}]");
        $platform->method('quoteValue')->willReturnCallback(static fn(string $value): string => "<{$value}>");

        return $platform;
    }
}
