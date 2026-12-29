<?php

declare(strict_types=1);

namespace PhpDb\TableGateway\Feature;

use PhpDb\Feature\FeatureInterface;
use PhpDb\TableGateway\TableGatewayInterface;

use function method_exists;

/**
 * @api
 */
class FeatureSet
{
    final public const string APPLY_HALT = 'halt';

    protected ?TableGatewayInterface $tableGateway = null;

    /**
     * @var FeatureInterface<TableGatewayInterface>[]
     * @psalm-var FeatureInterface<TableGatewayInterface>[]
     * @phpstan-var FeatureInterface<TableGatewayInterface>[]
     */
    protected array $features = [];

    /** @var array<array-key, mixed> */
    protected array $magicSpecifications = [];

    /**
     * @param FeatureInterface<TableGatewayInterface>[] $features
     * @psalm-param FeatureInterface<TableGatewayInterface>[] $features
     * @phpstan-param FeatureInterface<TableGatewayInterface>[] $features
     */
    public function __construct(array $features = [])
    {
        if ([] !== $features) {
            $this->addFeatures($features);
        }
    }

    /**
     * @param FeatureInterface<TableGatewayInterface> $feature
     * @psalm-param FeatureInterface<TableGatewayInterface> $feature
     * @phpstan-param FeatureInterface<TableGatewayInterface> $feature
     */
    public function addFeature(FeatureInterface $feature): static
    {
        if (null !== $this->tableGateway) {
            $feature->setTargetGateway($this->tableGateway);
        }
        $this->features[] = $feature;
        return $this;
    }

    /**
     * @param FeatureInterface<TableGatewayInterface>[] $features
     * @psalm-param FeatureInterface<TableGatewayInterface>[] $features
     * @phpstan-param FeatureInterface<TableGatewayInterface>[] $features
     */
    public function addFeatures(array $features): static
    {
        foreach ($features as $feature) {
            $this->addFeature($feature);
        }
        return $this;
    }

    /**
     * @param array<array-key, mixed> $args
     *
     * @mago-expect analysis:string-member-selector
     * @mago-expect analysis:mixed-assignment
     */
    public function apply(string $method, array $args): void
    {
        foreach ($this->features as $feature) {
            if (! method_exists($feature, $method)) {
                continue;
            }

            $return = $feature->$method(...$args);
            if (self::APPLY_HALT === $return) {
                break;
            }
        }
    }

    /**
     * Call method of on added feature as though it were a local method
     *
     * @param array<array-key, mixed> $arguments
     *
     * @mago-expect analysis:string-member-selector
     */
    public function callMagicCall(string $method, array $arguments): mixed
    {
        foreach ($this->features as $feature) {
            if (method_exists($feature, $method)) {
                return $feature->$method($arguments);
            }
        }

        return null;
    }

    /**
     * @mago-expect analysis:unused-parameter
     */
    public function callMagicGet(string $property): mixed
    {
        return null;
    }

    /**
     * @mago-expect analysis:unused-parameter
     */
    public function callMagicSet(string $property, mixed $value): mixed
    {
        return null;
    }

    /**
     * Is the method requested available in one of the added features
     */
    public function canCallMagicCall(string $method): bool
    {
        if ([] !== $this->features) {
            foreach ($this->features as $feature) {
                if (method_exists($feature, $method)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @mago-expect analysis:unused-parameter
     */
    public function canCallMagicGet(string $property): bool
    {
        return false;
    }

    /**
     * @mago-expect analysis:unused-parameter
     */
    public function canCallMagicSet(string $property): bool
    {
        return false;
    }

    /**
     * @return FeatureInterface<TableGatewayInterface>|null
     * @psalm-return FeatureInterface<TableGatewayInterface>|null
     * @phpstan-return FeatureInterface<TableGatewayInterface>|null
     */
    public function getFeatureByClassName(string $featureClassName): ?FeatureInterface
    {
        $feature = null;
        foreach ($this->features as $potentialFeature) {
            if (! $potentialFeature instanceof $featureClassName) {
                continue;
            }

            $feature = $potentialFeature;
            break;
        }
        return $feature;
    }

    public function setTableGateway(TableGatewayInterface $tableGateway): static
    {
        $this->tableGateway = $tableGateway;
        foreach ($this->features as $feature) {
            $feature->setTargetGateway($this->tableGateway);
        }
        return $this;
    }
}
