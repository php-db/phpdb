<?php

declare(strict_types=1);

namespace PhpDb\Sql\Dialect;

use Closure;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\ParameterContainer;
use PhpDb\Adapter\Platform\PlatformInterface;
use PhpDb\Sql\AbstractSql;
use PhpDb\Sql\Exception\InvalidArgumentException;
use PhpDb\Sql\ExpressionInterface;
use PhpDb\Sql\Select;

use function ctype_digit;

/**
 * What a dialect renderer needs from the statement being rendered.
 *
 * Each statement builds its own context for each render, so a value rendered through it is named
 * and numbered as that statement names and numbers its own: a renderer working inside a subselect
 * binds under that subselect's parameter prefix.
 *
 * @api
 */
final readonly class RenderContext
{
    /**
     * @internal A statement builds its own context.
     *
     * The two renderers are shared by every context and are called with the statement, so
     * building a context creates nothing but the context.
     *
     * @param Closure(AbstractSql, ExpressionInterface, PlatformInterface, ?DriverInterface, ?ParameterContainer, ?string): string $expressionRenderer
     * @param Closure(AbstractSql, Select, PlatformInterface, ?DriverInterface, ?ParameterContainer): string $subselectRenderer
     *
     * @mago-expect lint:excessive-parameter-list
     */
    public function __construct(
        public PlatformInterface $platform,
        private ?DriverInterface $driver,
        private ?ParameterContainer $parameterContainer,
        private string $parameterPrefix,
        private AbstractSql $statement,
        private Closure $expressionRenderer,
        private Closure $subselectRenderer,
    ) {}

    /**
     * Whether values are bound as parameters of a prepared statement or quoted into the string.
     *
     * @phpstan-assert-if-true !null $this->driver
     * @phpstan-assert-if-true !null $this->parameterContainer
     */
    public function isPrepared(): bool
    {
        return $this->driver instanceof DriverInterface && $this->parameterContainer instanceof ParameterContainer;
    }

    public function quoteIdentifier(string $identifier): string
    {
        return $this->platform->quoteIdentifier($identifier);
    }

    /**
     * Render an expression with the statement's own parameter numbering.
     */
    public function renderExpression(ExpressionInterface $expression, ?string $parameterPrefix = null): string
    {
        return ($this->expressionRenderer)(
            $this->statement,
            $expression,
            $this->platform,
            $this->driver,
            $this->parameterContainer,
            $parameterPrefix,
        );
    }

    /**
     * Render a non-negative integer, such as a limit or an offset.
     *
     * A prepared statement binds it as an integer under the statement's parameter prefix and gets
     * the placeholder back. Otherwise the bare integer is rendered, unquoted.
     *
     * @param int|string $value A numeric string where the value exceeds the integer range.
     * @param string $name      The parameter name, without the statement's prefix.
     * @throws InvalidArgumentException When the value is not a non-negative integer.
     */
    public function renderInteger(int|string $value, string $name): string
    {
        if (! ctype_digit((string) $value)) {
            throw InvalidArgumentException::forNonNegativeIntegerParameter(__METHOD__, $value);
        }

        if ($this->driver instanceof DriverInterface && $this->parameterContainer instanceof ParameterContainer) {
            return $this->bind(
                $this->driver,
                $this->parameterContainer,
                $name,
                $value,
                ParameterContainer::TYPE_INTEGER,
            );
        }

        return (string) $value;
    }

    /**
     * Render a subselect through the same platform, under its own parameter prefix.
     */
    public function renderSubselect(Select $select): string
    {
        return ($this->subselectRenderer)(
            $this->statement,
            $select,
            $this->platform,
            $this->driver,
            $this->parameterContainer,
        );
    }

    /**
     * Render a value.
     *
     * A prepared statement binds it under the statement's parameter prefix and gets the
     * placeholder back. Otherwise the platform quotes it.
     *
     * @param string $name      The parameter name, without the statement's prefix.
     * @param string|null $type One of the ParameterContainer::TYPE_* constants.
     */
    public function renderValue(int|float|string|bool $value, string $name, ?string $type = null): string
    {
        if ($this->driver instanceof DriverInterface && $this->parameterContainer instanceof ParameterContainer) {
            return $this->bind($this->driver, $this->parameterContainer, $name, $value, $type);
        }

        return $this->platform->quoteValue((string) $value);
    }

    private function bind(
        DriverInterface $driver,
        ParameterContainer $parameterContainer,
        string $name,
        int|float|string|bool $value,
        ?string $type,
    ): string {
        $name = $this->parameterPrefix . $name;
        $parameterContainer->offsetSet($name, $value, $type);

        return $driver->formatParameterName($name);
    }
}
