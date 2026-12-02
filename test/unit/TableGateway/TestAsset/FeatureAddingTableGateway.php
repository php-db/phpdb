<?php

declare(strict_types=1);

namespace PhpDbTest\TableGateway\TestAsset;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\TableGateway\Feature\FeatureInterface;
use PhpDb\TableGateway\TableGateway;

/**
 * Adds a feature to $this->featureSet after the parent constructor, as laminas-db subclasses commonly do.
 */
final class FeatureAddingTableGateway extends TableGateway
{
    public function __construct(string $table, AdapterInterface $adapter, FeatureInterface $feature)
    {
        parent::__construct($table, $adapter);

        $this->featureSet?->addFeature($feature);
    }
}
