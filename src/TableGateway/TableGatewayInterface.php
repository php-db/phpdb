<?php

declare(strict_types=1);

namespace PhpDb\TableGateway;

use Closure;
use PhpDb\Adapter\AdapterInterface;
use PhpDb\ResultSet\ResultSetInterface;
use PhpDb\Sql\AbstractSql;
use PhpDb\Sql\ExpressionInterface;
use PhpDb\Sql\Predicate\PredicateSet;
use PhpDb\Sql\Sql;
use PhpDb\Sql\TableIdentifier;
use PhpDb\Sql\Where;
use PhpDb\TableGateway\Feature\FeatureSet;

/**
 * @api
 * @psalm-import-type ColumnValue from AbstractSql
 * @psalm-import-type PredicateValue from PredicateSet
 * @psalm-type GatewayTable = TableIdentifier|array<string, TableIdentifier|string>|string
 * @psalm-type GatewayWhere = Where|Closure|array<array-key, PredicateValue>|string
 * @property AdapterInterface|null $adapter
 * @property array<array-key, ExpressionInterface|string> $columns
 * @property FeatureSet|null $featureSet
 * @property string|int|false|null $lastInsertValue
 * @property ResultSetInterface|null $resultSetPrototype
 * @property Sql|null $sql
 * @property GatewayTable|null $table
 * @method AdapterInterface getAdapter()
 */
interface TableGatewayInterface
{
    /** @param GatewayWhere $where */
    public function delete(Where|Closure|array|string $where): int;

    /** @return GatewayTable */
    public function getTable(): TableIdentifier|array|string;

    /**
     * @param array<string, ColumnValue> $set
     */
    public function insert(array $set): int;

    /** @param GatewayWhere|null $where */
    public function select(Where|Closure|array|string|null $where = null): ResultSetInterface;

    /**
     * @param array<string, ColumnValue> $set
     * @param GatewayWhere               $where
     */
    public function update(array $set, Where|Closure|array|string $where): int;
}
