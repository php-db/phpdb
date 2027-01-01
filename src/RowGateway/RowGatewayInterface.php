<?php

declare(strict_types=1);

namespace PhpDb\RowGateway;

use PhpDb\ResultSet\RowPrototypeInterface;
use PhpDb\RowGateway\Feature\FeatureSet;
use PhpDb\Sql\AbstractSql;
use PhpDb\Sql\Sql;
use PhpDb\Sql\TableIdentifier;

/**
 * @api
 * @import-type ColumnValue from AbstractSql
 * @psalm-import-type ColumnValue from AbstractSql
 * @phpstan-import-type ColumnValue from AbstractSql
 * @property array<array-key, ColumnValue> $data
 * @property FeatureSet|null $featureSet
 * @property non-empty-list<non-empty-string> $primaryKeyColumn
 * @property array<string, ColumnValue>|null $primaryKeyData
 * @property Sql $sql
 * @property TableIdentifier|string $table
 * @method FeatureSet|null getFeatureSet()
 */
interface RowGatewayInterface extends RowPrototypeInterface
{
    public function delete(): int;

    public function save(): int;
}
