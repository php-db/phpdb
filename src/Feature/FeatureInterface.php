<?php

declare(strict_types=1);

namespace PhpDb\Feature;

use PhpDb\RowGateway\RowGatewayInterface;
use PhpDb\TableGateway\TableGatewayInterface;

/**
 * @template-contravariant T of TableGatewayInterface|RowGatewayInterface
 * @psalm-template-contravariant T of TableGatewayInterface|RowGatewayInterface
 * @phpstan-template-contravariant T of TableGatewayInterface|RowGatewayInterface
 *
 * @api
 */
interface FeatureInterface
{
    /** @return array<string, string[]> */
    public function getMagicMethodSpecifications(): array;

    public function getName(): string;

    /**
     * @param T $gateway
     * @psalm-param T $gateway
     * @phpstan-param T $gateway
     */
    public function setTargetGateway(mixed $gateway): void;
}
