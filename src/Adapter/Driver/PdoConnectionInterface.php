<?php

declare(strict_types=1);

namespace PhpDb\Adapter\Driver;

use PDO;

/**
 * @api
 *
 * @extends ConnectionInterface<PDO>
 */
interface PdoConnectionInterface extends ConnectionInterface
{
    /**
     * Connection parameter keys that the PDO drivers' DSN grammars can carry.
     *
     * mysql and mariadb: host, port, dbname, user, password, unix_socket, charset
     * pgsql: host, port, dbname, user, password, sslmode
     * sqlite: the DSN is a path, it carries no keys
     *
     * A driver redeclares this constant with the keys its own DSN grammar accepts.
     *
     * @var list<'host'|'port'|'dbname'|'user'|'password'|'unix_socket'|'charset'|'sslmode'>
     */
    public const array DSN_KEYS = [
        'host',
        'port',
        'dbname',
        'user',
        'password',
        'unix_socket',
        'charset',
        'sslmode',
    ];

    public function getDsn(): string;
}
