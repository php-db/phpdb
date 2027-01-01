<?php

declare(strict_types=1);

namespace PhpDb\RowGateway\Feature;

use Override;
use PhpDb\Feature\FeatureInterface;
use PhpDb\RowGateway\Feature\EventDispatcher\RowGatewayEvent;
use PhpDb\RowGateway\RowGatewayInterface;
use PhpDb\Sql\AbstractSql;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Publishes the RowGateway lifecycle hooks to a PSR-14 event dispatcher.
 *
 * @api
 * @implements FeatureInterface<RowGatewayInterface>
 * @psalm-implements FeatureInterface<RowGatewayInterface>
 * @phpstan-implements FeatureInterface<RowGatewayInterface>
 * @psalm-import-type ColumnValue from AbstractSql
 */
final class EventDispatcherFeature implements FeatureInterface
{
    final public const string EVENT_PRE_INITIALIZE  = 'preInitialize';
    final public const string EVENT_POST_INITIALIZE = 'postInitialize';

    final public const string EVENT_PRE_SAVE  = 'preSave';
    final public const string EVENT_POST_SAVE = 'postSave';

    final public const string EVENT_PRE_DELETE  = 'preDelete';
    final public const string EVENT_POST_DELETE = 'postDelete';

    private RowGatewayInterface $rowGateway;

    public function __construct(
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * Retrieve the composed event dispatcher instance.
     */
    public function getEventDispatcher(): EventDispatcherInterface
    {
        return $this->eventDispatcher;
    }

    /** @return array<string, string[]> */
    #[Override]
    public function getMagicMethodSpecifications(): array
    {
        return [];
    }

    #[Override]
    public function getName(): string
    {
        return static::class;
    }

    /** @param array<string, ColumnValue> $where */
    public function postDelete(array $where, int $rowsAffected): void
    {
        $this->dispatch(
            name: static::EVENT_POST_DELETE,
            params: [
                'where'         => $where,
                'rows_affected' => $rowsAffected,
            ],
        );
    }

    public function postInitialize(): void
    {
        $this->dispatch(
            name: static::EVENT_POST_INITIALIZE,
        );
    }

    /** @param array<string, ColumnValue> $where */
    public function postSave(int $rowsAffected, array $where, bool $update): void
    {
        $this->dispatch(
            name: static::EVENT_POST_SAVE,
            params: [
                'rows_affected' => $rowsAffected,
                'where'         => $where,
                'update'        => $update,
            ],
        );
    }

    /**
     * @param array<string, ColumnValue> $where
     */
    public function preDelete(array $where): void
    {
        $this->dispatch(
            name: static::EVENT_PRE_DELETE,
            params: ['where' => $where],
        );
    }

    public function preInitialize(): void
    {
        $this->dispatch(
            name: static::EVENT_PRE_INITIALIZE,
        );
    }

    /**
     * @param array<array-key, ColumnValue> $data
     */
    public function preSave(bool $update, array $data): void
    {
        $this->dispatch(
            name: static::EVENT_PRE_SAVE,
            params: [
                'update' => $update,
                'data'   => $data,
            ],
        );
    }

    #[Override]
    public function setTargetGateway(mixed $gateway): void
    {
        $this->rowGateway = $gateway;
    }

    /**
     * @param array<array-key, mixed> $params
     */
    private function dispatch(string $name, array $params = []): void
    {
        $this->eventDispatcher->dispatch(
            new RowGatewayEvent(
                name: $name,
                target: $this->rowGateway,
                params: $params,
            ),
        );
    }
}
