<?php

declare(strict_types=1);

namespace PhpDb\RowGateway;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\Feature\FeatureInterface;
use PhpDb\RowGateway\Feature\FeatureSet;
use PhpDb\Sql\Sql;
use PhpDb\Sql\TableIdentifier;

use function is_array;
use function is_string;

/**
 * @api
 */
class RowGateway extends AbstractRowGateway
{
    /**
     * Constructor
     *
     * @param list<string>|string|null $primaryKeyColumn
     * @psalm-param list<string>|string|null $primaryKeyColumn
     * @phpstan-param list<string>|string|null $primaryKeyColumn
     * @param FeatureSet|FeatureInterface<RowGatewayInterface>|array<array-key, FeatureInterface<RowGatewayInterface>>|null $features
     * @psalm-param FeatureSet|FeatureInterface<RowGatewayInterface>|array<array-key, FeatureInterface<RowGatewayInterface>>|null $features
     * @phpstan-param FeatureSet|FeatureInterface<RowGatewayInterface>|array<array-key, FeatureInterface<RowGatewayInterface>>|null $features
     *
     * @throws Exception\InvalidArgumentException
     * @throws Exception\RuntimeException
     */
    public function __construct(
        array|string|null $primaryKeyColumn,
        TableIdentifier|string $table,
        Sql|AdapterInterface $adapterOrSql,
        FeatureSet|FeatureInterface|array|null $features = null,
    ) {
        // setup primary key
        if (is_string($primaryKeyColumn)) {
            $primaryKeyColumn = '' === $primaryKeyColumn ? null : [$primaryKeyColumn];
        }
        $this->primaryKeyColumn = $primaryKeyColumn;

        // set table
        $this->table = $table;

        // set Sql object
        $this->sql = $adapterOrSql instanceof Sql ? $adapterOrSql : new Sql($adapterOrSql, $this->table);

        if ($this->sql->getTable() !== $this->table) {
            throw Exception\InvalidArgumentException::forSqlTableMismatch();
        }

        $this->featureSet = match (true) {
            $features instanceof FeatureInterface => new FeatureSet([$features]),
            is_array($features)                   => new FeatureSet($features),
            default                               => $features,
        };

        $this->initialize();
    }
}
