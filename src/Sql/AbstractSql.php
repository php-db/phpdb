<?php

declare(strict_types=1);

namespace PhpDb\Sql;

use Override;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\ParameterContainer;
use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Adapter\Platform\Sql92 as DefaultAdapterPlatform;
use PhpDb\Sql\Argument\Identifier;
use PhpDb\Sql\Argument\Identifiers;
use PhpDb\Sql\Argument\Literal;
use PhpDb\Sql\Argument\Select as SelectArgument;
use PhpDb\Sql\Argument\Value;
use PhpDb\Sql\Argument\Values;
use PhpDb\Sql\Platform\PlatformDecoratorInterface;
use Stringable;

use function array_key_exists;
use function array_key_first;
use function count;
use function explode;
use function get_object_vars;
use function implode;
use function is_array;
use function is_string;
use function preg_match;
use function preg_replace;
use function rtrim;
use function sprintf;
use function str_replace;
use function strtoupper;
use function vsprintf;

/**
 * @api
 *
 * @psalm-type ParameterSpecification = array<int|string, string>|null
 * @psalm-type Specification = string|array<string, list<ParameterSpecification>>
 * @psalm-type SqlParameterValue = string|int|float|bool|Stringable|null
 * @psalm-type SqlParameters = array<
 *     array-key,
 *     SqlParameterValue|array<array-key, SqlParameterValue|array<array-key, SqlParameterValue>>,
 * >
 * @psalm-type ColumnValue = Select|ExpressionInterface|string|int|float|bool|null
 * @psalm-type ColumnReference = array{
 *     column: ColumnValue,
 *     fromTable?: string,
 *     isIdentifier?: bool,
 * }
 * @psalm-import-type JoinSpecification from Join
 *
 * @mago-expect lint:kan-defect
 * @mago-expect lint:cyclomatic-complexity
 */
abstract class AbstractSql implements SqlInterface
{
    /** A qualified name of word characters only, which is quoted without being read */
    protected const string PLAIN_NAME = '/^\w+(?:\.\w+)*\z/';

    protected SqlInterface|PreparableSqlInterface|null $subject = null;

    /**
     * Specifications for Sql String generation
     *
     * @var array<string, Specification>
     */
    protected array $specifications = [];

    /**
     * Information used during processing
     *
     * @var array{paramPrefix: string, subselectCount: int, expressionCount: int}
     */
    protected array $processInfo = ['paramPrefix' => '', 'subselectCount' => 0, 'expressionCount' => 0];

    /** @var array<string, int> */
    protected array $instanceParameterIndex = [];

    /**
     * {@inheritDoc}
     *
     * @throws Exception\RuntimeException
     */
    #[Override]
    public function getSqlString(?PlatformInterface $adapterPlatform = null): string
    {
        $adapterPlatform ??= new DefaultAdapterPlatform();

        $this->resetRenderState();

        return $this->buildSqlString($adapterPlatform);
    }

    /**
     * Dispatches each specification to its process{Name}() hook, so the method name is built at runtime
     *
     * @throws Exception\RuntimeException
     *
     * @mago-expect analysis:string-member-selector
     */
    protected function buildSqlString(
        PlatformInterface $platform,
        ?DriverInterface $driver = null,
        ?ParameterContainer $parameterContainer = null,
    ): string {
        $this->localizeVariables();

        $sqls = [];

        foreach ($this->specifications as $name => $specification) {
            /** @var SqlParameters|string|null $result */
            $result = $this->{"process{$name}"}(
                $platform,
                $driver,
                $parameterContainer,
            );

            if (is_array($result)) {
                $sqls[$name] = $this->createSqlFromSpecificationAndParameters($specification, $result);
                continue;
            }

            if (null !== $result) {
                $sqls[$name] = $result;
            }
        }

        return rtrim(implode(' ', $sqls), characters: "\n ,");
    }

    /**
     * @param Specification $specifications
     * @param SqlParameters $parameters
     * @throws Exception\RuntimeException
     */
    protected function createSqlFromSpecificationAndParameters(array|string $specifications, array $parameters): string
    {
        if (is_string($specifications)) {
            return vsprintf($specifications, $this->flattenParameterList($parameters));
        }

        [$format, $parameterSpecifications] = $this->matchSpecification($specifications, count($parameters));

        $topParameters = [];
        foreach ($parameters as $position => $parameter) {
            $topParameters[] = $this->renderParameter($parameterSpecifications[$position] ?? null, $parameter);
        }

        return vsprintf($format, $topParameters);
    }

    /**
     * Flattens expression values, expanding Values arguments
     *
     * @param list<ArgumentInterface> $arguments
     * @return list<ArgumentInterface>
     */
    protected function flattenExpressionValues(array $arguments): array
    {
        $hasValues = false;
        foreach ($arguments as $argument) {
            if (! $argument instanceof Values) {
                continue;
            }

            $hasValues = true;
            break;
        }

        if (! $hasValues) {
            return $arguments;
        }

        $values = [];
        foreach ($arguments as $argument) {
            if (! $argument instanceof Values) {
                $values[] = $argument;
                continue;
            }

            foreach ($argument->getValue() as $v) {
                $values[] = new Value($v);
            }
        }

        return $values;
    }

    /**
     * Substitute values into the numbered placeholders of a string specification
     *
     * @throws Exception\RuntimeException When the named specification is not a format string.
     */
    protected function formatSpecification(string $name, string ...$values): string
    {
        $specification = $this->specifications[$name] ?? null;

        if (! is_string($specification)) {
            throw Exception\RuntimeException::forStringSpecificationRequired($name);
        }

        $placeholders = [];
        $position     = 0;
        foreach ($values as $_) {
            $placeholders[] = '%' . ++$position . '$s';
        }

        return str_replace($placeholders, $values, $specification);
    }

    /**
     * Copies the decorated subject's state onto this decorator, so property names are only known at runtime
     *
     * @mago-expect analysis:string-member-selector
     * @mago-expect analysis:mixed-assignment
     */
    protected function localizeVariables(): void
    {
        if (! $this instanceof PlatformDecoratorInterface || null === $this->subject) {
            return;
        }

        foreach (get_object_vars($this->subject) as $name => $value) {
            $this->{$name} = $value;
        }
    }

    /**
     * @throws Exception\RuntimeException
     */
    protected function processExpression(
        ExpressionInterface $expression,
        PlatformInterface $platform,
        ?DriverInterface $driver = null,
        ?ParameterContainer $parameterContainer = null,
        ?string $namedParameterPrefix = null,
    ): string {
        $expressionData   = $expression->getExpressionData();
        $specification    = $expressionData['spec'];
        $expressionValues = $expressionData['values'];

        if ([] === $expressionValues) {
            return str_replace('%%', replace: '%', subject: $specification);
        }

        $namedParameterPrefix = match (true) {
            null === $namedParameterPrefix || '' === $namedParameterPrefix => $parameterContainer
                ? 'expr' . $this->processInfo['expressionCount']++ . 'Param'
                : '',
            default                                                        => $this->processInfo['paramPrefix']
                . str_replace([' ', "\t", "\n", "\r"], replace: '__', subject: $namedParameterPrefix),
        };

        $this->instanceParameterIndex[$namedParameterPrefix] ??= 1;

        $expressionParamIndex = &$this->instanceParameterIndex[$namedParameterPrefix];
        $expressionValues     = $this->flattenExpressionValues($expressionValues);
        $values               = [];

        foreach ($expressionValues as $vIndex => $argument) {
            $values[] = match (true) {
                $argument instanceof Value          => $parameterContainer instanceof ParameterContainer
                    && $driver instanceof DriverInterface
                        ? $this->processExpressionParameterName(
                            $argument->getValue(),
                            $namedParameterPrefix,
                            $expressionParamIndex,
                            $driver,
                            $parameterContainer,
                        )
                        : $platform->quoteValue((string) $argument->getValue()),
                $argument instanceof Identifier     => $argument->quote($platform),
                $argument instanceof Literal        => $argument->getValue(),
                $argument instanceof Identifiers    => $this->processIdentifiersArgument($argument, $platform),
                $argument instanceof SelectArgument => $this->processExpressionOrSelect(
                    $argument,
                    $namedParameterPrefix,
                    $vIndex,
                    $platform,
                    $driver,
                    $parameterContainer,
                ),
                default => throw Exception\InvalidArgumentException::forUnknownArgumentType(),
            };
        }

        return vsprintf($specification, $values);
    }

    /**
     * Render each expression in a list against the platform
     *
     * @param array<array-key, ExpressionInterface> $expressions
     * @return list<string>
     * @throws Exception\RuntimeException
     */
    protected function processExpressionList(array $expressions, PlatformInterface $platform): array
    {
        $sqls = [];
        foreach ($expressions as $expression) {
            $sqls[] = $this->processExpression($expression, $platform);
        }

        return $sqls;
    }

    /**
     * @throws Exception\RuntimeException
     *
     * @mago-expect lint:excessive-parameter-list
     */
    protected function processExpressionOrSelect(
        ArgumentInterface $argument,
        string $namedParameterPrefix,
        int $vIndex,
        PlatformInterface $platform,
        ?DriverInterface $driver = null,
        ?ParameterContainer $parameterContainer = null,
    ): string {
        $value = $argument->getValue();

        return match (true) {
            $value instanceof Select => "({$this->processSubSelect($value, $platform, $driver, $parameterContainer)})",
            $value instanceof ExpressionInterface => $this->processExpression(
                $value,
                $platform,
                $driver,
                $parameterContainer,
                "{$namedParameterPrefix}{$vIndex}subpart",
            ),
            default                               => throw Exception\InvalidArgumentException::forInvalidArgumentType(),
        };
    }

    protected function processExpressionParameterName(
        int|float|string|bool|null $value,
        string $namedParameterPrefix,
        int &$expressionParamIndex,
        DriverInterface $driver,
        ParameterContainer $parameterContainer,
    ): string {
        $name = $namedParameterPrefix . $expressionParamIndex++;
        $parameterContainer->offsetSet($name, $value);

        return $driver->formatParameterName($name);
    }

    protected function processIdentifiersArgument(
        Identifiers $argument,
        PlatformInterface $platform,
    ): string {
        $processedIdentifiers = [];

        foreach ($argument->getIdentifiers() as $identifier) {
            $processedIdentifiers[] = $identifier->quote($platform);
        }

        return implode(', ', $processedIdentifiers);
    }

    /**
     * @return null|array{0: array<int, list<string>>} Null if no joins present, array of JOIN statements otherwise
     * @throws Exception\RuntimeException
     */
    protected function processJoin(
        ?Join $joins,
        PlatformInterface $platform,
        ?DriverInterface $driver = null,
        ?ParameterContainer $parameterContainer = null,
    ): ?array {
        if (null === $joins || $joins->count() === 0) {
            return null;
        }

        $joinSpecArgArray = [];
        foreach ($joins->getJoins() as $j => $join) {
            $joinAs   = null;
            $joinName = $join['name'];
            if (is_array($joinName)) {
                $alias    = array_key_first($joinName);
                $joinAs   = $platform->quoteIdentifier($alias);
                $joinName = $joinName[$alias] ?? '';
            }

            $joinName = match (true) {
                $joinName instanceof Expression      => $joinName->getExpression(),
                $joinName instanceof TableIdentifier => $this->quoteJoinTableIdentifier($joinName, $platform),
                $joinName instanceof Select          => "({$this->processSubSelect(
                    $joinName,
                    $platform,
                    $driver,
                    $parameterContainer,
                )})",
                default                              => self::quoteName($joinName, $platform),
            };

            $joinSpecArgArray[$j] = [
                strtoupper($join['type']),
                $this->renderTable($joinName, $joinAs),
            ];

            $joinSpecArgArray[$j][] = $join['on'] instanceof ExpressionInterface
                ? $this->processExpression(
                    $join['on'],
                    $platform,
                    $driver,
                    $parameterContainer,
                    'join' . ($j + 1) . 'part',
                )
                : (new Identifier($join['on']))->quote($platform);
        }

        return [$joinSpecArgArray];
    }

    /**
     * @throws Exception\RuntimeException
     */
    protected function processSubSelect(
        Select $subselect,
        PlatformInterface $platform,
        ?DriverInterface $driver = null,
        ?ParameterContainer $parameterContainer = null,
    ): string {
        $decorator = $subselect;
        if ($this instanceof PlatformDecoratorInterface) {
            $decorator = clone $this;
            $decorator->setSubject($subselect);
        }

        if ($parameterContainer instanceof ParameterContainer) {
            $processInfoContext = $decorator instanceof PlatformDecoratorInterface ? $subselect : $decorator;
            $this->processInfo['subselectCount']++;
            $processInfoContext->processInfo = [
                'paramPrefix'     => "subselect{$this->processInfo['subselectCount']}",
                'subselectCount'  => $this->processInfo['subselectCount'],
                'expressionCount' => $this->processInfo['expressionCount'],
            ];
            $processInfoContext->instanceParameterIndex = [];

            $sql                                  = $decorator->buildSqlString($platform, $driver, $parameterContainer);
            $this->processInfo['subselectCount']  = $decorator->processInfo['subselectCount'];
            $this->processInfo['expressionCount'] = $decorator->processInfo['expressionCount'];

            return $sql;
        }

        return $decorator->buildSqlString($platform, $driver, $parameterContainer);
    }

    /**
     * Quote a name given as a string, without reading it when it is a plain qualified name
     *
     * @throws Exception\InvalidArgumentException When the name is empty, has an empty qualifier part, or
     *     opens a quote it never closes.
     */
    protected static function quoteName(string $name, PlatformInterface $platform): string
    {
        return 1 === preg_match(self::PLAIN_NAME, $name)
            ? $platform->quoteIdentifierChain(explode('.', $name))
            : (new Identifier($name))->quote($platform);
    }

    /**
     * Render table with alias in from/join parts
     *
     * @todo move TableIdentifier concatenation here
     */
    protected function renderTable(string $table, ?string $alias = null): string
    {
        return $alias ? "{$table} AS {$alias}" : $table;
    }

    /**
     * Clear the parameter naming state left by a previous render
     *
     * Called by the top-level render entry points so that rendering the same object again produces
     * the same SQL and parameter names. A platform decorator also clears its subject, whose state it
     * copies at the start of each render.
     */
    protected function resetRenderState(): void
    {
        $this->processInfo            = ['paramPrefix' => '', 'subselectCount' => 0, 'expressionCount' => 0];
        $this->instanceParameterIndex = [];

        if ($this instanceof PlatformDecoratorInterface && $this->subject instanceof self) {
            $this->subject->resetRenderState();
        }
    }

    /**
     * @param ColumnReference|ColumnValue $column
     * @throws Exception\RuntimeException
     */
    protected function resolveColumnValue(
        Select|array|string|int|float|bool|ExpressionInterface|null $column,
        PlatformInterface $platform,
        ?DriverInterface $driver = null,
        ?ParameterContainer $parameterContainer = null,
        ?string $namedParameterPrefix = null,
    ): string {
        $namedParameterPrefix = $namedParameterPrefix
            ? $this->processInfo['paramPrefix'] . $namedParameterPrefix
            : $namedParameterPrefix;
        $isIdentifier = false;
        $fromTable    = '';
        if (is_array($column)) {
            $isIdentifier = $column['isIdentifier'] ?? false;
            $fromTable    = $column['fromTable'] ?? '';
            $column       = $column['column'];
        }

        if ($column instanceof ExpressionInterface) {
            return $this->processExpression($column, $platform, $driver, $parameterContainer, $namedParameterPrefix);
        }

        if ($column instanceof Select) {
            return "({$this->processSubSelect($column, $platform, $driver, $parameterContainer)})";
        }

        if (null === $column) {
            return 'NULL';
        }

        if (! $isIdentifier) {
            return $platform->quoteValue((string) $column);
        }

        $column = (string) $column;
        if (1 === preg_match(self::PLAIN_NAME, $column)) {
            return $fromTable . $platform->quoteIdentifierChain(explode('.', $column));
        }

        $identifier = new Identifier($column);

        return ($identifier->isChain() ? $fromTable : '') . $identifier->quote($platform);
    }

    /**
     * Map column names to valid named-placeholder names
     *
     * Names made only of word characters are kept; any other name has each other character
     * replaced by an underscore and is suffixed until it collides with no other name.
     *
     * @param list<string> $columns
     * @return array<string, string>
     */
    protected function resolveParameterNames(array $columns): array
    {
        $used = [];
        foreach ($columns as $column) {
            if (preg_match('/^[a-zA-Z0-9_]+$/', $column) !== 1) {
                continue;
            }

            $used[$column] = true;
        }

        $names = [];
        foreach ($columns as $column) {
            if (array_key_exists($column, $used)) {
                $names[$column] = $column;
                continue;
            }

            $base   = (string) preg_replace('/[^a-zA-Z0-9_]/', replacement: '_', subject: $column);
            $name   = $base;
            $suffix = 0;
            while (array_key_exists($name, $used)) {
                $suffix++;
                $name = "{$base}_{$suffix}";
            }

            $used[$name]    = true;
            $names[$column] = $name;
        }

        return $names;
    }

    /**
     * @return ($table is null ? null : string)
     * @throws Exception\RuntimeException
     */
    protected function resolveTable(
        Select|string|TableIdentifier|null $table,
        PlatformInterface $platform,
        ?DriverInterface $driver = null,
        ?ParameterContainer $parameterContainer = null,
    ): ?string {
        $schema = null;
        if ($table instanceof TableIdentifier) {
            [$table, $schema] = $table->getTableAndSchema();
        }

        if ($table instanceof Select) {
            return "({$this->processSubSelect($table, $platform, $driver, $parameterContainer)})";
        }

        if (! $table) {
            return $table;
        }

        if ($schema) {
            return $platform->quoteIdentifierChain([$schema, $table]);
        }

        return self::quoteName($table, $platform);
    }

    /**
     * @param array<array-key, SqlParameterValue|array<array-key, mixed>> $values
     * @return list<string>
     * @throws Exception\RuntimeException When a value is a nested list rather than a scalar.
     */
    private function flattenParameterList(array $values): array
    {
        $strings = [];
        foreach ($values as $value) {
            if (is_array($value)) {
                throw Exception\RuntimeException::forUnsupportedParameterCountOf(count($value));
            }

            $strings[] = $this->stringifyParameter($value);
        }

        return $strings;
    }

    /**
     * @param array<int|string, string> $parameterSpecification
     * @param array<array-key, SqlParameterValue|array<array-key, mixed>> $values
     * @throws Exception\RuntimeException When no format accepts the number of values.
     */
    private function formatParameterList(array $parameterSpecification, array $values): string
    {
        $count  = count($values);
        $format = $parameterSpecification[$count] ?? throw Exception\RuntimeException::forUnsupportedParameterCountOf(
            $count,
        );

        return vsprintf($format, $this->flattenParameterList($values));
    }

    /**
     * @param array<string, list<ParameterSpecification>> $specifications
     * @return array{string, list<ParameterSpecification>}
     * @throws Exception\RuntimeException When no specification takes the number of parameters given.
     */
    private function matchSpecification(array $specifications, int $parameterCount): array
    {
        foreach ($specifications as $format => $parameterSpecifications) {
            if (count($parameterSpecifications) === $parameterCount) {
                return [$format, $parameterSpecifications];
            }
        }

        throw Exception\RuntimeException::forUnsupportedParameterCount();
    }

    private function quoteJoinTableIdentifier(TableIdentifier $identifier, PlatformInterface $platform): string
    {
        [$table, $schema] = $identifier->getTableAndSchema();

        return $platform->quoteIdentifierChain($schema ? [$schema, $table] : [$table]);
    }

    /**
     * @param ParameterSpecification $parameterSpecification
     * @param SqlParameterValue|array<array-key, SqlParameterValue|array<array-key, SqlParameterValue>> $parameter
     * @throws Exception\RuntimeException
     */
    private function renderParameter(
        ?array $parameterSpecification,
        string|int|float|bool|Stringable|array|null $parameter,
    ): string {
        if (null === $parameterSpecification) {
            return is_array($parameter)
                ? throw Exception\RuntimeException::forUnsupportedParameterCountOf(count($parameter))
                : $this->stringifyParameter($parameter);
        }

        $parameters = is_array($parameter) ? $parameter : [$parameter];

        $combinedBy = $parameterSpecification['combinedby'] ?? null;
        if (null === $combinedBy) {
            return $this->formatParameterList($parameterSpecification, $parameters);
        }

        $rendered = [];
        foreach ($parameters as $values) {
            $rendered[] = $this->formatParameterList(
                $parameterSpecification,
                is_array($values) ? $values : [$values],
            );
        }

        return implode($combinedBy, $rendered);
    }

    /**
     * Converts a scalar clause parameter to the text vsprintf's %s conversion would produce.
     */
    private function stringifyParameter(string|int|float|bool|Stringable|null $value): string
    {
        return is_string($value) ? $value : sprintf('%s', $value);
    }
}
