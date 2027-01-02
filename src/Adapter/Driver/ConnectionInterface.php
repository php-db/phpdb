<?php

declare(strict_types=1);

namespace PhpDb\Adapter\Driver;

use PhpDb\Adapter\SchemaAwareInterface;

/**
 * @api
 *
 * @template TResource of object|resource = object|resource The native connection handle
 *
 * @type ConnectionParameters = array{
 *     dsn?: non-empty-string, driver?: non-empty-string, path?: string,
 *     host?: string, hostname?: string, port?: int|string,
 *     dbname?: string, database?: string, db?: string, schema?: string,
 *     username?: string, user?: string,
 *     password?: string|null, passwd?: string|null, pw?: string|null,
 *     charset?: string, unix_socket?: string, socket?: string,
 *     version?: string, sslmode?: string,
 *     use_ssl?: bool|int, ca_cert?: string, ca_path?: string, cipher?: string,
 *     client_cert?: string, client_key?: string,
 *     driver_options?: array<int|non-empty-string, bool|float|int|string|null>,
 *     ...<array-key, mixed>
 * }
 * @phpstan-type ConnectionParameters = array{
 *     dsn?: non-empty-string, driver?: non-empty-string, path?: string,
 *     host?: string, hostname?: string, port?: int|string,
 *     dbname?: string, database?: string, db?: string, schema?: string,
 *     username?: string, user?: string,
 *     password?: string|null, passwd?: string|null, pw?: string|null,
 *     charset?: string, unix_socket?: string, socket?: string,
 *     version?: string, sslmode?: string,
 *     use_ssl?: bool|int, ca_cert?: string, ca_path?: string, cipher?: string,
 *     client_cert?: string, client_key?: string,
 *     driver_options?: array<int|non-empty-string, bool|float|int|string|null>,
 *     ...<array-key, mixed>
 * }
 * @psalm-type ConnectionParameters = array{
 *     dsn?: non-empty-string, driver?: non-empty-string, path?: string,
 *     host?: string, hostname?: string, port?: int|string,
 *     dbname?: string, database?: string, db?: string, schema?: string,
 *     username?: string, user?: string,
 *     password?: string|null, passwd?: string|null, pw?: string|null,
 *     charset?: string, unix_socket?: string, socket?: string,
 *     version?: string, sslmode?: string,
 *     use_ssl?: bool|int, ca_cert?: string, ca_path?: string, cipher?: string,
 *     client_cert?: string, client_key?: string,
 *     driver_options?: array<int|non-empty-string, bool|float|int|string|null>,
 *     ...<array-key, mixed>
 * }
 */
interface ConnectionInterface extends SchemaAwareInterface
{
    public function beginTransaction(): self;

    public function commit(): self;

    public function connect(): self;

    public function disconnect(): self;

    public function execute(string $sql): ?ResultInterface;

    /** @return ConnectionParameters */
    public function getConnectionParameters(): array;

    /**
     * Get last generated id
     *
     * $name Ignored (this is not ignored for PDO), imagine that...
     */
    public function getLastGeneratedValue(?string $name = null): string|int|false|null;

    /**
     * Get resource
     *
     * @return TResource|null
     */
    public function getResource(): mixed;

    /** Checks whether the connection is in transaction state. */
    public function inTransaction(): bool;

    public function isConnected(): bool;

    public function rollback(): self;

    /** @param ConnectionParameters $connectionParameters */
    public function setConnectionParameters(array $connectionParameters): self;
}
