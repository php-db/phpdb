<?php

declare(strict_types=1);

namespace PhpDb\TableGateway;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\Feature\FeatureInterface;
use PhpDb\ResultSet\ResultSet;
use PhpDb\ResultSet\ResultSetInterface;
use PhpDb\Sql\Sql;
use PhpDb\Sql\TableIdentifier;

use function is_array;

/**
 * @api
 * @psalm-import-type GatewayTable from TableGatewayInterface
 */
class TableGateway extends AbstractTableGateway
{
    /**
     * @param GatewayTable $table
     * @param Feature\FeatureSet|FeatureInterface<TableGatewayInterface>|array<array-key, FeatureInterface<TableGatewayInterface>>|null $features
     * @psalm-param Feature\FeatureSet|FeatureInterface<TableGatewayInterface>|array<array-key, FeatureInterface<TableGatewayInterface>>|null $features
     * @phpstan-param Feature\FeatureSet|FeatureInterface<TableGatewayInterface>|array<array-key, FeatureInterface<TableGatewayInterface>>|null $features
     *
     * @throws Exception\InvalidArgumentException
     * @throws Exception\RuntimeException
     */
    public function __construct(
        TableIdentifier|array|string $table,
        AdapterInterface $adapter,
        Feature\FeatureSet|FeatureInterface|array|null $features = new Feature\FeatureSet(),
        ?ResultSetInterface $resultSetPrototype = new ResultSet(),
        ?Sql $sql = null,
    ) {
        $this->table = $table;

        $this->adapter = $adapter;

        $this->featureSet = match (true) {
            $features instanceof FeatureInterface => new Feature\FeatureSet([$features]),
            is_array($features)                   => new Feature\FeatureSet($features),
            default                               => $features,
        };

        $this->resultSetPrototype = $resultSetPrototype;

        $this->sql = $sql ?? new Sql($this->adapter, $this->table);

        if ($this->sql->getTable() !== $this->table) {
            throw Exception\InvalidArgumentException::forSqlTableMismatch();
        }

        $this->initialize();
    }
}
