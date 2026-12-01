<?php

declare(strict_types=1);

namespace PhpDbTest\Sql;

use PhpDb\Sql\Argument;
use PhpDb\Sql\Argument\Identifier;
use PhpDb\Sql\Argument\Literal;
use PhpDb\Sql\Argument\Value;
use PhpDb\Sql\Argument\Values;
use PhpDb\Sql\ArgumentInterface;
use PhpDb\Sql\Exception\InvalidArgumentException;
use PhpDb\Sql\Exception\RuntimeException;
use PhpDb\Sql\Expression;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TypeError;

use function sprintf;

/**
 * This is a unit testing test case.
 * A unit here is a method, there will be at least one test per method
 *
 * Expression is a value object with no dependencies/collaborators, therefore, no fixure needed
 */
#[CoversMethod(Expression::class, '__construct')]
#[CoversMethod(Expression::class, 'setExpression')]
#[CoversMethod(Expression::class, 'getExpression')]
#[CoversMethod(Expression::class, 'setParameters')]
#[CoversMethod(Expression::class, 'getParameters')]
#[CoversMethod(Expression::class, 'getExpressionData')]
#[CoversMethod(Expression::class, 'placeholderFor')]
#[CoversMethod(Expression::class, 'validTypedParameter')]
#[CoversMethod(Expression::class, 'setSpecification')]
#[Group('unit')]
final class ExpressionTest extends TestCase
{
    /** @return array<string, array{string, list<mixed>, string}> */
    public static function arrayParameterSpecificationProvider(): array
    {
        return [
            'array of three values'          => ['a IN (?)', [[1, 2, 3]], 'a IN (%s, %s, %s)'],
            'empty array'                    => ['a IN (?)', [[]], 'a IN (NULL)'],
            'array between other parameters' => [
                '? IN (?) AND ? = ?',
                [Argument::identifier('a'), [1, 2], Argument::identifier('b'), 4],
                '%s IN (%s, %s) AND %s = %s',
            ],
            'values argument'                => ['a IN (?)', [Argument::values([1, 2])], 'a IN (%s, %s)'],
            'whitespace inside parentheses'  => ['a IN ( ? )', [[1, 2]], 'a IN ( %s, %s )'],
        ];
    }

    /** @psalm-return array<array-key, array{0: mixed}> */
    public static function falsyExpressionParametersProvider(): array
    {
        return [
            [''],
            ['0'],
            [0],
            [0.0],
            [false],
        ];
    }

    /** @return array<string, array{array<array-key, mixed>, string, string}> */
    public static function typedParameterProvider(): array
    {
        return [
            'string key identifier'  => [['a' => 'identifier'], 'a', 'identifier'],
            'string key value'       => [['a' => 'value'], 'a', 'value'],
            'string key literal'     => [['a' => 'literal'], 'a', 'literal'],
            'string key select'      => [['a' => 'select'], 'a', 'select'],
            'integer key identifier' => [[5 => 'identifier'], '5', 'identifier'],
            'integer key value'      => [[5 => 'value'], '5', 'value'],
            'integer key literal'    => [[5 => 'literal'], '5', 'literal'],
            'integer key select'     => [[5 => 'select'], '5', 'select'],
        ];
    }

    /** @return array<string, array{string, list<mixed>}> */
    public static function unenclosedArrayParameterProvider(): array
    {
        return [
            'array'                    => ['a IN ?', [[1, 2, 3]]],
            'empty array'              => ['a IN ?', [[]]],
            'values argument'          => ['a IN ?', [Argument::values([1, 2])]],
            'opening parenthesis only' => ['a IN (?', [[1, 2]]],
            'closing parenthesis only' => ['a IN ?)', [[1, 2]]],
            'parenthesis around more'  => ['a IN (?, ?)', [[1, 2], 3]],
        ];
    }

    /** @return array<string, array{mixed, ArgumentInterface}> */
    public static function untypedParameterProvider(): array
    {
        return [
            'plain list'                => [[1, 2, 3], new Values([1, 2, 3])],
            'list holding a type name'  => [['identifier'], new Values(['identifier'])],
            'list with gapped keys'     => [[1 => 'x', 2 => 'y'], new Values(['x', 'y'])],
            'single entry, not a type'  => [['a' => 'b'], new Values(['b'])],
            'two entries holding types' => [['a' => 'identifier', 'b' => 'value'], new Values(['identifier', 'value'])],
            'string scalar of a type name' => ['identifier', new Value('identifier')],
            'integer scalar'               => [5, new Value(5)],
            'identifier argument'          => [Argument::identifier('a'), Argument::identifier('a')],
            'value argument'               => [Argument::value('a'), Argument::value('a')],
            'literal argument'             => [Argument::literal('NOW()'), Argument::literal('NOW()')],
        ];
    }

    #[Test]
    #[DataProvider('typedParameterProvider')]
    public function constructorRejectsTypedParameter(array $parameter, string $key, string $type): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(InvalidArgumentException::TYPED_EXPRESSION_PARAMETER, $key, $type));

        new Expression('UPPER(?)', [$parameter]);
    }

    #[Test]
    #[DataProvider('falsyExpressionParametersProvider')]
    public function constructorWithFalsyValidParameters(mixed $falsyParameter): void
    {
        $expression = new Expression('?', $falsyParameter);
        $falsyValue = Argument::value($falsyParameter);

        $expressionData = $expression->getExpressionData();

        static::assertEquals([$falsyValue], $expressionData['values']);
    }

    #[Test]
    public function constructorWithInvalidParameter(): void
    {
        self::expectException(TypeError::class);
        new Expression('?', (object) []);
    }

    #[Test]
    public function constructorWithLiteralZero(): void
    {
        $expression = new Expression('0');
        static::assertSame('0', $expression->getExpression());
    }

    #[Test]
    public function constructorWithMultipleArguments(): void
    {
        $expression = new Expression('? + ? - ?', 1, 2, 3);

        $expressionData = $expression->getExpressionData();

        static::assertSame('%s + %s - %s', $expressionData['spec']);
        static::assertEquals(
            [
                Argument::value(1),
                Argument::value(2),
                Argument::value(3),
            ],
            $expressionData['values'],
        );
    }

    #[Test]
    public function getExpressionData(): void
    {
        $expression = new Expression(
            'X SAME AS ? AND Y = ? BUT LITERALLY ?',
            [
                new Argument\Identifier('foo'),
                new Argument\Value(5),
                new Argument\Literal('FUNC(FF%X)'),
            ],
        );

        $expressionData = $expression->getExpressionData();

        static::assertSame('X SAME AS %s AND Y = %s BUT LITERALLY %s', $expressionData['spec']);
        static::assertEquals(
            [
                new Identifier('foo'),
                new Value(5),
                new Literal('FUNC(FF%X)'),
            ],
            $expressionData['values'],
        );
    }

    /**
     * @param list<mixed> $parameters
     */
    #[Test]
    #[Group('unit')]
    #[DataProvider('arrayParameterSpecificationProvider')]
    public function getExpressionDataGivesEachArrayValueItsOwnPlaceholder(
        string $expression,
        array $parameters,
        string $expectedSpecification,
    ): void {
        $expressionData = (new Expression($expression, $parameters))->getExpressionData();

        static::assertSame($expectedSpecification, $expressionData['spec']);
    }

    /**
     * @param list<mixed> $parameters
     */
    #[Test]
    #[Group('unit')]
    #[DataProvider('unenclosedArrayParameterProvider')]
    public function getExpressionDataRejectsArrayPlaceholderOutsideParentheses(
        string $expression,
        array $parameters,
    ): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(InvalidArgumentException::UNENCLOSED_VALUES_PLACEHOLDER, $expression));

        (new Expression($expression, $parameters))->getExpressionData();
    }

    #[Test]
    public function getExpressionDataThrowsExceptionWhenParameterCountMismatch(): void
    {
        $expression = new Expression('? AND ?', [1]); // Two placeholders but only one parameter

        self::expectException(RuntimeException::class);
        self::expectExceptionMessage(
            'The number of replacements in the expression does not match the number of parameters',
        );
        $expression->getExpressionData();
    }

    #[Test]
    public function getExpressionDataUsesRegexWhenPlaceholderCountMismatches(): void
    {
        $expression = new Expression('uf.user_id = :user_id OR uf.friend_id = :user_id', ['user_id' => 1]);

        $expressionData = $expression->getExpressionData();

        static::assertSame(
            'uf.user_id = :user_id OR uf.friend_id = :user_id',
            $expressionData['spec'],
        );
        static::assertCount(1, $expressionData['values']);
    }

    #[Test]
    public function getExpressionDataWillEscapePercent(): void
    {
        $expression = new Expression('X LIKE "foo%"');

        $expressionData = $expression->getExpressionData();

        static::assertSame('X LIKE "foo%%"', $expressionData['spec']);
    }

    #[Test]
    #[Group('7407')]
    public function getExpressionPreservesPercentageSignInFromUnixtime(): void
    {
        $expressionString = 'FROM_UNIXTIME(date, "%Y-%m")';
        $expression       = new Expression($expressionString);

        static::assertSame($expressionString, $expression->getExpression());
    }

    #[Test]
    public function numberOfReplacementsConsidersWhenSameVariableIsUsedManyTimes(): void
    {
        $expression = new Expression('uf.user_id = :user_id OR uf.friend_id = :user_id', ['user_id' => 1]);
        $value      = new Value(1);

        $expressionData = $expression->getExpressionData();

        static::assertSame(
            'uf.user_id = :user_id OR uf.friend_id = :user_id',
            $expressionData['spec'],
        );
        static::assertEquals([$value], $expressionData['values']);
    }

    #[Test]
    public function numberOfReplacementsForExpressionWithParameters(): void
    {
        $expression = new Expression(':a + :b', ['a' => 1, 'b' => 2]);
        $value1     = Argument::value(1);
        $value2     = Argument::value(2);

        $expressionData = $expression->getExpressionData();

        static::assertSame(':a + :b', $expressionData['spec']);
        static::assertEquals([$value1, $value2], $expressionData['values']);
    }

    #[Test]
    public function setExpression(): void
    {
        $expression = new Expression();

        // First mutation
        $result = $expression->setExpression('Foo Bar');

        // Verify fluent interface
        static::assertSame($expression, $result);

        // Verify the first mutation occurred
        static::assertSame('Foo Bar', $expression->getExpression());

        // Second mutation to verify mutability
        $expression->setExpression('Baz Qux');

        // Verify the instance was actually mutated
        static::assertSame('Baz Qux', $expression->getExpression());
    }

    #[Test]
    public function setExpressionException(): void
    {
        $expression = new Expression();
        self::expectException(TypeError::class);
        /** @noinspection PhpStrictTypeCheckingInspection */
        $expression->setExpression(null);

        $expression = new Expression();
        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(InvalidArgumentException::EMPTY_EXPRESSION);
        $expression->setExpression('');
    }

    #[Test]
    public function setExpressionThrowsOnEmptyString(): void
    {
        $expression = new Expression();

        self::expectException(InvalidArgumentException::class);
        $expression->setExpression('');
    }

    #[Test]
    public function setParameters(): void
    {
        $expression = new Expression();

        // First mutation
        $result = $expression->setParameters('foo');

        // Verify fluent interface
        static::assertSame($expression, $result);

        // Verify the first mutation occurred
        static::assertEquals([new Value('foo')], $expression->getParameters());

        // Second mutation to verify mutability (setParameters appends)
        $expression->setParameters('bar');

        // Verify the instance was actually mutated (now has both parameters)
        static::assertEquals([new Value('foo'), new Value('bar')], $expression->getParameters());
    }

    #[Test]
    #[DataProvider('untypedParameterProvider')]
    public function setParametersKeepsUntypedParameters(
        mixed $parameter,
        ArgumentInterface $expected,
    ): void {
        $expression = (new Expression())->setParameters([$parameter]);

        static::assertEquals([$expected], $expression->getParameters());
    }

    #[Test]
    #[DataProvider('typedParameterProvider')]
    public function setParametersRejectsTypedParameter(array $parameter, string $key, string $type): void
    {
        $expression = new Expression('UPPER(?)');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(InvalidArgumentException::TYPED_EXPRESSION_PARAMETER, $key, $type));

        $expression->setParameters([$parameter]);
    }

    #[Test]
    public function setParametersWrapsArrayInValuesArgument(): void
    {
        $expression = new Expression('? IN (?)', [Argument::identifier('id'), [1, 2, 3]]);

        $data = $expression->getExpressionData();

        static::assertCount(2, $data['values']);
        static::assertInstanceOf(Argument\Values::class, $data['values'][1]);
    }

    #[Test]
    public function setSpecificationIsRejectedInFavourOfSetExpression(): void
    {
        $expression = new Expression('LOWER(?) = ?', ['x', 'y']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            sprintf(RuntimeException::UNSUPPORTED_SPECIFICATION_OVERRIDE, Expression::class),
        );

        $expression->setSpecification('IGNORED %s %s');
    }
}
