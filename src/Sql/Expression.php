<?php

declare(strict_types=1);

namespace PhpDb\Sql;

use Override;
use PhpDb\Sql\Argument\Select as SelectArgument;
use PhpDb\Sql\Argument\Value;
use PhpDb\Sql\Argument\Values;

use function array_shift;
use function array_slice;
use function array_unique;
use function count;
use function current;
use function explode;
use function func_get_args;
use function func_num_args;
use function in_array;
use function is_array;
use function key;
use function preg_match;
use function preg_match_all;
use function str_replace;
use function substr;

/**
 * @api
 *
 * Refusing the typed parameter form `[value => type]` adds the branches that take the class over the complexity limit;
 * the check belongs where those parameters arrive, so the limit is accepted here rather than split into a helper.
 *
 * @mago-expect lint:cyclomatic-complexity
 *
 * @psalm-type ExpressionParameter = bool|string|float|int|null|list<bool|string|float|int|null>|ExpressionInterface|ArgumentInterface
 */
class Expression extends AbstractExpression
{
    /**
     * @const
     */
    final public const string PLACEHOLDER = '?';

    private const array TYPE_NAMES = ['identifier', 'value', 'literal', 'select'];

    protected string $expression = '';

    /** @var list<ArgumentInterface> */
    protected array $parameters = [];

    /**
     * @todo Update documentation to show how parameters can be specifically typed
     *
     * @param ExpressionParameter|array<array-key, ExpressionParameter> $parameters
     */
    public function __construct(
        string $expression = '',
        bool|string|float|int|array|ArgumentInterface|ExpressionInterface|null $parameters = [],
    ) {
        if ('' !== $expression) {
            $this->setExpression($expression);
        }

        if (func_num_args() > 2) {
            /**
             * Passing parameters as separate arguments is deprecated
             *
             * @var list<ExpressionParameter> $parameters
             */
            $parameters = array_slice(func_get_args(), offset: 1);
        }

        $this->setParameters($parameters);
    }

    public function getExpression(): string
    {
        return $this->expression;
    }

    /**
     * @throws Exception\InvalidArgumentException
     * @throws Exception\RuntimeException
     * @inheritDoc
     */
    #[Override]
    public function getExpressionData(): array
    {
        $parameters      = $this->parameters;
        $parametersCount = count($parameters);
        $specification   = str_replace('%', replace: '%%', subject: $this->expression);

        if (0 === $parametersCount) {
            return [
                'spec'   => $specification,
                'values' => [],
            ];
        }

        $segments      = explode(self::PLACEHOLDER, $specification);
        $specification = array_shift($segments);

        foreach ($segments as $index => $segment) {
            $specification .= $this->placeholderFor($parameters[$index] ?? null, $specification, $segment) . $segment;
        }

        // test number of replacements without considering same variable begin used many times first, which is
        // faster, if the test fails then resort to regex which are slow and used rarely
        if (count($segments) !== $parametersCount) {
            $matches = [];
            preg_match_all('/:\w*/', $specification, $matches);
            if (count(array_unique($matches[0] ?? [])) !== $parametersCount) {
                throw Exception\RuntimeException::forReplacementMismatch();
            }
        }

        return [
            'spec'   => $specification,
            'values' => $parameters,
        ];
    }

    /** @return list<ArgumentInterface> */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * @throws Exception\InvalidArgumentException
     */
    public function setExpression(string $expression): self
    {
        if ('' === $expression) {
            throw Exception\InvalidArgumentException::forEmptyExpression();
        }

        $this->expression = $expression;
        return $this;
    }

    /**
     * @param ExpressionParameter|array<array-key, ExpressionParameter> $parameters
     * @throws Exception\InvalidArgumentException
     */
    public function setParameters(
        bool|string|float|int|array|ExpressionInterface|ArgumentInterface|null $parameters = [],
    ): self {
        if (! is_array($parameters)) {
            $parameters = [$parameters];
        }

        foreach ($parameters as $parameter) {
            $this->parameters[] = match (true) {
                is_array($parameter)                      => new Values($this->validTypedParameter($parameter)),
                $parameter instanceof ExpressionInterface => new SelectArgument($parameter),
                $parameter instanceof ArgumentInterface   => $parameter,
                default                                   => new Value($parameter),
            };
        }

        return $this;
    }

    /**
     * Expression renders the string given to setExpression(), so a
     * specification override would be silently ignored. Use setExpression().
     *
     * @throws Exception\RuntimeException
     */
    #[Override]
    final public function setSpecification(string $specification): static
    {
        throw Exception\RuntimeException::forUnsupportedSpecificationOverride(static::class);
    }

    /**
     * Values are bound one by one, so each needs its own placeholder inside the parentheses around the `?`
     *
     * @throws Exception\InvalidArgumentException
     */
    private function placeholderFor(?ArgumentInterface $parameter, string $before, string $after): string
    {
        if (! $parameter instanceof Values) {
            return '%s';
        }

        if (1 !== preg_match('/\(\s*$/', $before) || 1 !== preg_match('/^\s*\)/', $after)) {
            throw Exception\InvalidArgumentException::forUnenclosedValuesPlaceholder($this->expression);
        }

        return substr($parameter->getSpecification(), offset: 1, length: -1);
    }

    /**
     * Returns an array parameter as the list it binds, refusing the typed form `[value => type]`
     *
     * A single-entry array whose key is not 0 and whose value is a type name has the typed form. Bound as a list
     * it would render the type name, so it fails loudly instead; lists such as `['identifier']` are returned
     * unchanged.
     *
     * @param list<bool|string|float|int|null> $parameter
     * @return list<bool|string|float|int|null>
     * @throws Exception\InvalidArgumentException
     */
    private function validTypedParameter(array $parameter): array
    {
        if (
            1 === count($parameter)
            && 0 !== key($parameter)
            && in_array(current($parameter), self::TYPE_NAMES, strict: true)
        ) {
            throw Exception\InvalidArgumentException::forTypedExpressionParameter(
                (string) key($parameter),
                (string) current($parameter),
            );
        }

        return $parameter;
    }
}
