<?php

declare(strict_types=1);

namespace PhpDb\RowGateway\Feature;

use Override;
use PhpDb\Feature\FeatureInterface;
use PhpDb\RowGateway\AbstractRowGateway;
use PhpDb\RowGateway\Exception;
use PhpDb\RowGateway\Exception\RuntimeException;
use PhpDb\RowGateway\RowGatewayInterface;

/**
 * @api
 * @implements FeatureInterface<RowGatewayInterface>
 * @psalm-implements FeatureInterface<RowGatewayInterface>
 * @phpstan-implements FeatureInterface<RowGatewayInterface>
 */
abstract class AbstractFeature extends AbstractRowGateway implements FeatureInterface
{
    protected RowGatewayInterface $rowGateway;

    /** @var array<string, mixed> */
    protected array $sharedData = [];

    /** @return array<string, string[]> */
    #[Override]
    public function getMagicMethodSpecifications(): array
    {
        return [];
    }

    #[Override]
    public function getName(): string
    {
        return static::class;
    }

    /**
     * @throws RuntimeException
     */
    #[Override]
    public function initialize(): void
    {
        throw Exception\RuntimeException::forUncallableMethod();
    }

    #[Override]
    public function setTargetGateway(mixed $gateway): void
    {
        $this->rowGateway = $gateway;
    }
}
