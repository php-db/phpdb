<?php

declare(strict_types=1);

namespace PhpDb\Adapter\Driver;

use PDO;
use PhpDb\Adapter\Exception;

/**
 * @api
 *
 * @extends ConnectionInterface<PDO>
 */
interface PdoConnectionInterface extends ConnectionInterface
{
    public function getDsn(): string;

    /**
     * Validate a DSN for this driver and return it unchanged.
     *
     * Only the driver knows its own scheme and its own required keys, so the check belongs here
     * rather than in the adapter.
     *
     * @throws Exception\InvalidConnectionParametersException When the DSN is not usable by this driver.
     */
    public function validateDsn(string $dsn): string;
}
