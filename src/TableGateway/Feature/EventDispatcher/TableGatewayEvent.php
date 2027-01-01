<?php

declare(strict_types=1);

namespace PhpDb\TableGateway\Feature\EventDispatcher;

/**
 * The event php-db's table gateway lifecycle hooks are published as.
 *
 * The name is the hook being run (`preSelect`, `postInsert`, ...), taken from
 * {@see \PhpDb\TableGateway\Feature\EventFeatureEventsInterface}; the target is the table gateway
 * the hook belongs to; the params are the arguments the hook received, keyed by
 * {@see EventDispatcherFeature}.
 *
 * @api
 */
final class TableGatewayEvent
{
    /**
     * @param array<array-key, mixed> $params
     */
    public function __construct(
        private ?string $name = null,
        private ?object $target = null,
        private array $params = [],
    ) {}

    public function getName(): string
    {
        return $this->name ?? static::class;
    }

    public function getParam(string $name, mixed $default = null): mixed
    {
        return $this->params[$name] ?? $default;
    }

    /** @return array<array-key, mixed> */
    public function getParams(): array
    {
        return $this->params;
    }

    public function getTarget(): ?object
    {
        return $this->target;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function setParam(string $name, mixed $value): void
    {
        $this->params[$name] = $value;
    }

    /** @param array<array-key, mixed> $params */
    public function setParams(array $params): void
    {
        $this->params = $params;
    }

    public function setTarget(object $target): void
    {
        $this->target = $target;
    }
}
