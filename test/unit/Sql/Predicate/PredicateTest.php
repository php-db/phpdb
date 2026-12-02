<?php

declare(strict_types=1);

namespace PhpDbTest\Sql\Predicate;

use Closure;
use ErrorException;
use PhpDb\Adapter\AdapterInterface;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\Exception\RuntimeException as AdapterRuntimeException;
use PhpDb\Adapter\Platform\Sql92;
use PhpDb\Adapter\StatementContainer;
use PhpDb\Sql\Argument;
use PhpDb\Sql\Argument\Select as ArgumentSelect;
use PhpDb\Sql\ArgumentInterface;
use PhpDb\Sql\Expression;
use PhpDb\Sql\Predicate\Between;
use PhpDb\Sql\Predicate\Exception\InvalidArgumentException;
use PhpDb\Sql\Predicate\Exception\RuntimeException;
use PhpDb\Sql\Predicate\In;
use PhpDb\Sql\Predicate\IsNull;
use PhpDb\Sql\Predicate\Like;
use PhpDb\Sql\Predicate\NotIn;
use PhpDb\Sql\Predicate\Operator;
use PhpDb\Sql\Predicate\Predicate;
use PhpDb\Sql\Predicate\PredicateInterface;
use PhpDb\Sql\Select;
use PhpDbTest\TestAsset\TrustingSql92Platform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionUnionType;

use function array_diff;
use function array_map;
use function sprintf;

#[Group('unit')]
final class PredicateTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function comparisonMethodProvider(): array
    {
        return [
            'equalTo'              => ['equalTo', Operator::OPERATOR_EQUAL_TO],
            'notEqualTo'           => ['notEqualTo', Operator::OPERATOR_NOT_EQUAL_TO],
            'lessThan'             => ['lessThan', Operator::OPERATOR_LESS_THAN],
            'lessThanOrEqualTo'    => ['lessThanOrEqualTo', Operator::OPERATOR_LESS_THAN_OR_EQUAL_TO],
            'greaterThan'          => ['greaterThan', Operator::OPERATOR_GREATER_THAN],
            'greaterThanOrEqualTo' => ['greaterThanOrEqualTo', Operator::OPERATOR_GREATER_THAN_OR_EQUAL_TO],
        ];
    }

    /** @return array<string, array{string, int, class-string, int}> */
    public static function fluentParameterProvider(): array
    {
        return [
            'between identifier'        => ['between', 0, Between::class, 0],
            'between minimum'           => ['between', 1, Between::class, 1],
            'between maximum'           => ['between', 2, Between::class, 2],
            'notBetween identifier'     => ['notBetween', 0, Between::class, 0],
            'equalTo left'              => ['equalTo', 0, Operator::class, 0],
            'equalTo right'             => ['equalTo', 1, Operator::class, 2],
            'notEqualTo left'           => ['notEqualTo', 0, Operator::class, 0],
            'greaterThan left'          => ['greaterThan', 0, Operator::class, 0],
            'greaterThanOrEqualTo left' => ['greaterThanOrEqualTo', 0, Operator::class, 0],
            'lessThan left'             => ['lessThan', 0, Operator::class, 0],
            'lessThanOrEqualTo left'    => ['lessThanOrEqualTo', 0, Operator::class, 0],
            'in identifier'             => ['in', 0, In::class, 0],
            'in value set'              => ['in', 1, In::class, 1],
            'notIn identifier'          => ['notIn', 0, In::class, 0],
            'notIn value set'           => ['notIn', 1, In::class, 1],
            'isNull identifier'         => ['isNull', 0, IsNull::class, 0],
            'isNotNull identifier'      => ['isNotNull', 0, IsNull::class, 0],
            'like identifier'           => ['like', 0, Like::class, 0],
            'like pattern'              => ['like', 1, Like::class, 1],
            'notLike identifier'        => ['notLike', 0, Like::class, 0],
        ];
    }

    /** @return array<string, array{Closure(Predicate, Select|ArgumentInterface): Predicate, class-string<In>, string}> */
    public static function fluentSetMethodProvider(): array
    {
        return [
            'in'    => [
                static fn(Predicate $predicate, Select|ArgumentInterface $valueSet): Predicate => $predicate->in(
                    'a',
                    $valueSet,
                ),
                In::class,
                'IN',
            ],
            'notIn' => [
                static fn(Predicate $predicate, Select|ArgumentInterface $valueSet): Predicate => $predicate->notIn(
                    'a',
                    $valueSet,
                ),
                NotIn::class,
                'NOT IN',
            ],
        ];
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function magicCombinationProvider(): array
    {
        return [
            'lower-case or'  => ['or', Predicate::OP_AND, '%s IS NULL OR %s IS NULL'],
            'upper-case OR'  => ['OR', Predicate::OP_AND, '%s IS NULL OR %s IS NULL'],
            'lower-case and' => ['and', Predicate::OP_OR, '%s IS NULL AND %s IS NULL'],
            'upper-case AND' => ['AND', Predicate::OP_OR, '%s IS NULL AND %s IS NULL'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function mixedCaseMagicPropertyProvider(): array
    {
        return [
            'Or'     => ['Or'],
            'aND'    => ['aND'],
            'Nest'   => ['Nest'],
            'unNest' => ['unNest'],
        ];
    }

    /**
     * @throws ErrorException
     */
    /** @return list<string> */
    private static function typeNames(ReflectionParameter $parameter): array
    {
        $type  = $parameter->getType();
        $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

        return array_map(
            static fn(?ReflectionNamedType $named): string => $named?->getName() ?? 'mixed',
            $types,
        );
    }

    #[Test]
    public function betweenCreatesBetweenPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->between('foo.bar', 1, 10);

        $identifier = Argument::identifier('foo.bar');
        $minValue   = Argument::value(1);
        $maxValue   = Argument::value(10);

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s BETWEEN %s AND %s', $expressionData['spec']);
        static::assertCount(3, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($minValue, $expressionData['values'][1]);
        static::assertEquals($maxValue, $expressionData['values'][2]);
    }

    #[Test]
    public function betweenCreatesNotBetweenPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->notBetween('foo.bar', 1, 10);

        $identifier = Argument::identifier('foo.bar');
        $minValue   = Argument::value(1);
        $maxValue   = Argument::value(10);

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s NOT BETWEEN %s AND %s', $expressionData['spec']);
        static::assertCount(3, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($minValue, $expressionData['values'][1]);
        static::assertEquals($maxValue, $expressionData['values'][2]);
    }

    #[Test]
    public function canChainPredicateFactoriesBetweenOperators(): void
    {
        $predicate = new Predicate();
        $predicate->isNull('foo.bar')->or->isNotNull('bar.baz')
            ->and->equalTo('baz.bat', 'foo');

        $identifier1 = Argument::identifier('foo.bar');
        $identifier2 = Argument::identifier('bar.baz');
        $identifier3 = Argument::identifier('baz.bat');
        $expression3 = Argument::value('foo');

        $expressionData = $predicate->getExpressionData();

        // 3 predicates: IsNull, IsNotNull, Operator = 4 values (1+1+2)
        static::assertCount(4, $expressionData['values']);
        // Verify combined spec
        static::assertSame('%s IS NULL OR %s IS NOT NULL AND %s = %s', $expressionData['spec']);
        static::assertEquals($identifier1, $expressionData['values'][0]);
        static::assertEquals($identifier2, $expressionData['values'][1]);
        static::assertEquals($identifier3, $expressionData['values'][2]);
        static::assertEquals($expression3, $expressionData['values'][3]);
    }

    #[Test]
    public function canNestPredicates(): void
    {
        $predicate = new Predicate();
        $predicate->isNull('foo.bar')
            ->nest()
            ->isNotNull('bar.baz')
            ->and
            ->equalTo('baz.bat', 'foo')
            ->unnest();

        $identifier1 = Argument::identifier('foo.bar');
        $identifier2 = Argument::identifier('bar.baz');
        $identifier3 = Argument::identifier('baz.bat');
        $expression3 = Argument::value('foo');

        $expressionData = $predicate->getExpressionData();

        // 3 predicates: IsNull + nested(IsNotNull, Operator) = 4 values
        static::assertCount(4, $expressionData['values']);
        // Verify combined spec with nested brackets
        static::assertSame('%s IS NULL AND (%s IS NOT NULL AND %s = %s)', $expressionData['spec']);
        static::assertEquals($identifier1, $expressionData['values'][0]);
        static::assertEquals($identifier2, $expressionData['values'][1]);
        static::assertEquals($identifier3, $expressionData['values'][2]);
        static::assertEquals($expression3, $expressionData['values'][3]);
    }

    #[Test]
    #[DataProvider('comparisonMethodProvider')]
    public function comparisonAcceptsTwoArguments(string $method, string $operator): void
    {
        $predicate = new Predicate();
        $predicate->{$method}('a', 'b');

        $expressionData = $predicate->getExpressionData();

        static::assertSame("%s {$operator} %s", $expressionData['spec']);
        static::assertEquals(
            [Argument::identifier('a'), Argument::value('b')],
            $expressionData['values'],
        );
    }

    #[Test]
    #[DataProvider('comparisonMethodProvider')]
    public function comparisonRejectsLeftOperandTypeAlone(string $method): void
    {
        $predicate = new Predicate();

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(
            InvalidArgumentException::REMOVED_OPERAND_TYPES,
            Predicate::class . '::' . $method,
        ));
        $predicate->{$method}('a', 'b', 'identifier');
    }

    #[Test]
    #[DataProvider('comparisonMethodProvider')]
    public function comparisonRejectsOperandTypes(string $method): void
    {
        $predicate = new Predicate();

        self::expectException(InvalidArgumentException::class);
        self::expectExceptionMessage(sprintf(
            InvalidArgumentException::REMOVED_OPERAND_TYPES,
            Predicate::class . '::' . $method,
        ));
        $predicate->{$method}('a', 'b', 'identifier', 'identifier');
    }

    #[Test]
    public function equalToCreatesOperatorPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->equalTo('foo.bar', 'bar');

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::value('bar');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s = %s', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    #[TestDox('Unit test: Test expression() is chainable and returns proper values')]
    public function expression(): void
    {
        $predicate = new Predicate();
        $value     = Argument::value(0);

        // is chainable
        static::assertSame($predicate, $predicate->expression('foo = ?', 0));
        $expressionData = $predicate->getExpressionData();
        // with parameter
        static::assertSame('foo = %s', $expressionData['spec']);
        static::assertEquals([$value], $expressionData['values']);
    }

    #[Test]
    #[TestDox('Unit test: Test expression() allows null $parameters')]
    public function expressionNullParameters(): void
    {
        $predicate = new Predicate();

        $predicate->expression('foo = bar');

        $predicates = $predicate->getPredicates();

        $expression = $predicates[0][1] ?? null;
        static::assertInstanceOf(Expression::class, $expression);
        static::assertEquals([], $expression->getParameters());
    }

    /**
     * @param class-string $predicateClass
     */
    #[Test]
    #[DataProvider('fluentParameterProvider')]
    public function fluentMethodAcceptsOnlyTypesItsPredicateAccepts(
        string $method,
        int $position,
        string $predicateClass,
        int $constructorPosition,
    ): void {
        $fluent      = (new ReflectionMethod(Predicate::class, $method))->getParameters()[$position];
        $constructor = (new ReflectionMethod($predicateClass, '__construct'))->getParameters()[$constructorPosition];

        static::assertSame([], array_diff(self::typeNames($fluent), self::typeNames($constructor)));
    }

    /**
     * @param Closure(Predicate, Select|ArgumentInterface): Predicate $addPredicate
     * @param class-string<In> $predicateClass
     */
    #[Test]
    #[DataProvider('fluentSetMethodProvider')]
    public function fluentSetMethodPreparesBareSelectLikeArgumentSelect(
        Closure $addPredicate,
        string $predicateClass,
        string $operator,
    ): void {
        $bare    = $this->prepare($this->selectWhere($addPredicate, $this->makeSubSelect()));
        $wrapped = $this->prepare($this->selectWhere($addPredicate, new ArgumentSelect($this->makeSubSelect())));

        static::assertSame(
            [$bare->getSql(), $bare->getParameterContainer()?->getNamedArray()],
            [$wrapped->getSql(), $wrapped->getParameterContainer()?->getNamedArray()],
        );
    }

    /**
     * @param Closure(Predicate, Select|ArgumentInterface): Predicate $addPredicate
     * @param class-string<In> $predicateClass
     */
    #[Test]
    #[DataProvider('fluentSetMethodProvider')]
    public function fluentSetMethodPreparesBareSelectWithSubSelectParameters(
        Closure $addPredicate,
        string $predicateClass,
        string $operator,
    ): void {
        $statement = $this->prepare($this->selectWhere($addPredicate, $this->makeSubSelect()));

        static::assertSame(
            [
                sprintf(
                    'SELECT "t".* FROM "t" WHERE "a" %s (SELECT "u"."id" AS "id" FROM "u" WHERE "active" = :subselect1where1)',
                    $operator,
                ),
                ['subselect1where1' => 1],
            ],
            [$statement->getSql(), $statement->getParameterContainer()?->getNamedArray()],
        );
    }

    /**
     * @param Closure(Predicate, Select|ArgumentInterface): Predicate $addPredicate
     * @param class-string<In> $predicateClass
     */
    #[Test]
    #[DataProvider('fluentSetMethodProvider')]
    public function fluentSetMethodRendersBareSelectAsSubQuery(
        Closure $addPredicate,
        string $predicateClass,
        string $operator,
    ): void {
        $select = $this->selectWhere($addPredicate, $this->makeSubSelect());

        static::assertSame(
            sprintf(
                'SELECT "t".* FROM "t" WHERE "a" %s (SELECT "u"."id" AS "id" FROM "u" WHERE "active" = \'1\')',
                $operator,
            ),
            $select->getSqlString(new TrustingSql92Platform()),
        );
    }

    /**
     * @param Closure(Predicate, Select|ArgumentInterface): Predicate $addPredicate
     * @param class-string<In> $predicateClass
     */
    #[Test]
    #[DataProvider('fluentSetMethodProvider')]
    public function fluentSetMethodRendersBareSelectLikeArgumentSelect(
        Closure $addPredicate,
        string $predicateClass,
        string $operator,
    ): void {
        $platform = new TrustingSql92Platform();

        static::assertSame(
            $this->selectWhere($addPredicate, new ArgumentSelect($this->makeSubSelect()))->getSqlString($platform),
            $this->selectWhere($addPredicate, $this->makeSubSelect())->getSqlString($platform),
        );
    }

    /**
     * @param Closure(Predicate, Select|ArgumentInterface): Predicate $addPredicate
     * @param class-string<In> $predicateClass
     */
    #[Test]
    #[DataProvider('fluentSetMethodProvider')]
    public function fluentSetMethodWrapsBareSelectInArgumentSelect(
        Closure $addPredicate,
        string $predicateClass,
        string $operator,
    ): void {
        $subSelect = $this->makeSubSelect();
        $added     = $addPredicate(new Predicate(), $subSelect)->getPredicates()[0][1];

        static::assertInstanceOf($predicateClass, $added);
        static::assertEquals(new ArgumentSelect($subSelect), $added->getValueSet());
        static::assertSame($subSelect, $added->getValueSet()?->getValue());
    }

    #[Test]
    public function greaterThanCreatesOperatorPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->greaterThan('foo.bar', 'bar');

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::value('bar');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s > %s', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    public function greaterThanOrEqualToCreatesOperatorPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->greaterThanOrEqualTo('foo.bar', 'bar');

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::value('bar');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s >= %s', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    public function inCreatesInPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->in('foo.bar', ['foo', 'bar']);

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::values(['foo', 'bar']);

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s IN (%s, %s)', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    public function isNotNullCreatesIsNotNullPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->isNotNull('foo.bar');

        $identifier = Argument::identifier('foo.bar');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s IS NOT NULL', $expressionData['spec']);
        static::assertCount(1, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
    }

    #[Test]
    public function isNullCreatesIsNullPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->isNull('foo.bar');

        $identifier = Argument::identifier('foo.bar');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s IS NULL', $expressionData['spec']);
        static::assertCount(1, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
    }

    #[Test]
    public function lessThanCreatesOperatorPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->lessThan('foo.bar', 'bar');

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::value('bar');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s < %s', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    public function lessThanOrEqualToCreatesOperatorPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->lessThanOrEqualTo('foo.bar', 'bar');

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::value('bar');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s <= %s', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    public function likeCreatesLikePredicate(): void
    {
        $predicate = new Predicate();
        $predicate->like('foo.bar', 'bar%');

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::value('bar%');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s LIKE %s', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    #[TestDox('Unit test: Test literal() is chainable, returns proper values, and is backwards compatible with 2.0.*')]
    public function literal(): void
    {
        $predicate = new Predicate();

        // is chainable
        static::assertSame($predicate, $predicate->literal('foo = bar'));

        $expressionData = $predicate->getExpressionData();

        // with parameter
        static::assertSame('foo = bar', $expressionData['spec']);
        static::assertEquals([], $expressionData['values']);

        // test literal() is backwards-compatible, and works with with parameters
        $predicate = new Predicate();
        $predicate->expression('foo = ?', 'bar');

        $expression     = Argument::value('bar');
        $expressionData = $predicate->getExpressionData();

        // with parameter
        static::assertSame('foo = %s', $expressionData['spec']);
        static::assertEquals([$expression], $expressionData['values']);

        // test literal() is backwards-compatible, and works with with parameters, even 0 which tests as false
        $predicate = new Predicate();
        $predicate->expression('foo = ?', 0);

        $expression     = Argument::value(0);
        $expressionData = $predicate->getExpressionData();

        // with parameter
        static::assertSame('foo = %s', $expressionData['spec']);
        static::assertEquals([$expression], $expressionData['values']);
    }

    #[Test]
    public function literalCreatesLiteralPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->literal('foo.bar = ?');

        $expressionData = $predicate->getExpressionData();

        static::assertCount(0, $expressionData['values']);
        static::assertSame('foo.bar = ?', $expressionData['spec']);
    }

    #[Test]
    public function magicCombinationAppliesOnlyToTheNextPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->isNull('a')->OR->isNull('b')->isNull('c');

        static::assertSame('%s IS NULL OR %s IS NULL AND %s IS NULL', $predicate->getExpressionData()['spec']);
    }

    #[Test]
    #[DataProvider('magicCombinationProvider')]
    public function magicCombinationPropertyAcceptsLowerOrUpperCase(
        string $property,
        string $defaultCombination,
        string $expectedSpec,
    ): void {
        $predicate = new Predicate(null, $defaultCombination);
        $predicate->isNull('a')->{$property}->isNull('b');

        static::assertSame($expectedSpec, $predicate->getExpressionData()['spec']);
    }

    #[Test]
    public function magicGetNestReturnsNestedPredicate(): void
    {
        $predicate = new Predicate();

        $nested = $predicate->nest;

        static::assertInstanceOf(Predicate::class, $nested);
        static::assertNotSame($predicate, $nested);
    }

    #[Test]
    #[DataProvider('mixedCaseMagicPropertyProvider')]
    public function magicGetThrowsForMixedCaseName(string $name): void
    {
        $predicate = new Predicate();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(InvalidArgumentException::MIXED_CASE_MAGIC_PROPERTY, $name));
        $predicate->__get($name);
    }

    #[Test]
    public function magicGetUnknownPropertyReturnsSamePredicate(): void
    {
        $predicate = new Predicate();

        static::assertSame($predicate, $predicate->__get('unknown'));
    }

    #[Test]
    public function magicGetUnnestReturnsParentPredicate(): void
    {
        $predicate = new Predicate();

        $nested = $predicate->nest;
        $parent = $nested->unnest;

        static::assertSame($predicate, $parent);
    }

    #[Test]
    public function magicGetUpperCaseNestAndUnnestReturnToParent(): void
    {
        $predicate = new Predicate();
        $nested    = $predicate->NEST;

        static::assertNotSame($predicate, $nested);
        static::assertSame($predicate, $nested->UNNEST);
    }

    #[Test]
    public function notEqualToCreatesOperatorPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->notEqualTo('foo.bar', 'bar');

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::value('bar');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s != %s', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    public function notInCreatesNotInPredicate(): void
    {
        $predicate = new Predicate();
        $predicate->notIn('foo.bar', ['foo', 'bar']);

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::values(['foo', 'bar']);

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s NOT IN (%s, %s)', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    public function notLikeCreatesLikePredicate(): void
    {
        $predicate = new Predicate();
        $predicate->notLike('foo.bar', 'bar%');

        $identifier = Argument::identifier('foo.bar');
        $expression = Argument::value('bar%');

        $expressionData = $predicate->getExpressionData();

        static::assertSame('%s NOT LIKE %s', $expressionData['spec']);
        static::assertCount(2, $expressionData['values']);
        static::assertEquals($identifier, $expressionData['values'][0]);
        static::assertEquals($expression, $expressionData['values'][1]);
    }

    #[Test]
    public function predicateMethodAddsCustomPredicateInterface(): void
    {
        $predicate = new Predicate();
        $mock      = $this->createMock(PredicateInterface::class);

        $result = $predicate->predicate($mock);

        static::assertSame($predicate, $result);
        static::assertCount(1, $predicate);
    }

    #[Test]
    public function unnestReturnsThePredicateGivenToSetUnnest(): void
    {
        $parent    = new Predicate();
        $predicate = new Predicate();
        $predicate->setUnnest($parent);

        static::assertSame($parent, $predicate->unnest());
    }

    #[Test]
    public function unnestThrowsWhenNotNested(): void
    {
        $predicate = new Predicate();

        self::expectException(RuntimeException::class);
        self::expectExceptionMessage(RuntimeException::NOT_NESTED);
        $predicate->unnest();
    }

    /**
     * removed throws ErrorException to fix phpstan issue
     */
    /**
     * @throws ErrorException
     */
    #[Test]
    public function willBindSqlParametersToExpressionsWithGivenParameter(): void
    {
        $where = new Predicate();

        $where->expression('some_expression(?)', null);

        $actual = $this->makeSqlString($where);

        static::assertSame(
            'SELECT "a_table".* FROM "a_table" WHERE (some_expression(\'\'))',
            $actual,
        );
    }

    /**
     * @throws ErrorException
     */
    #[Test]
    public function willBindSqlParametersToExpressionsWithGivenStringParameter(): void
    {
        $where = new Predicate();

        $where->expression('some_expression(?)', 'a string');

        $actual = $this->makeSqlString($where);

        static::assertSame(
            'SELECT "a_table".* FROM "a_table" WHERE (some_expression(\'a string\'))',
            $actual,
        );
    }

    /**
     * @throws ErrorException
     */
    private function makeSqlString(Predicate $where): string
    {
        $select = new Select('a_table');

        $select->where($where);

        // this is still faster than connecting to a real DB for this kind of test.
        // we are using unsafe SQL quoting on purpose here: this raises warnings in production.
        // ErrorHandler::start(E_USER_NOTICE);

        // try {
        //     $string = $select->getSqlString(new Sql92());
        // } finally {
        //     ErrorHandler::stop();
        // }
        self::expectException(AdapterRuntimeException::class);
        return $select->getSqlString(new Sql92());
    }

    private function makeSubSelect(): Select
    {
        return (new Select('u'))->columns(['id'])->where(['active' => 1]);
    }

    private function prepare(Select $select): StatementContainer
    {
        $driver = $this->createStub(DriverInterface::class);
        $driver->method('formatParameterName')->willReturnCallback(static fn(string $name): string => ":{$name}");

        $adapter = $this->createStub(AdapterInterface::class);
        $adapter->method('getDriver')->willReturn($driver);
        $adapter->method('getPlatform')->willReturn(new TrustingSql92Platform());

        $statement = new StatementContainer();
        $select->prepareStatement($adapter, $statement);

        return $statement;
    }

    /** @param Closure(Predicate, Select|ArgumentInterface): Predicate $addPredicate */
    private function selectWhere(Closure $addPredicate, Select|ArgumentInterface $valueSet): Select
    {
        $select = new Select('t');
        $addPredicate($select->where, $valueSet);

        return $select;
    }
}
