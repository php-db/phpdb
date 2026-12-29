<?php

declare(strict_types=1);

namespace PhpDbTest\TableGateway\TestAsset;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\Feature\FeatureInterface;
use PhpDb\TableGateway\TableGateway;
use PhpDb\TableGateway\TableGatewayInterface;

/**
 * Adds a feature to $this->featureSet after the parent constructor, as laminas-db subclasses commonly do.
 */
final class FeatureAddingTableGateway extends TableGateway
{
    /**
     * @param FeatureInterface<TableGatewayInterface> $feature
     * @psalm-param FeatureInterface<TableGatewayInterface> $feature
     * @phpstan-param FeatureInterface<TableGatewayInterface> $feature
     */
    public function __construct(string $table, AdapterInterface $adapter, FeatureInterface $feature)
    {
        parent::__construct($table, $adapter);

        $this->featureSet?->addFeature($feature);
    }
}
