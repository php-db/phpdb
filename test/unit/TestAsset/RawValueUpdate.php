<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

use Laminas\Stdlib\PriorityList;
use PhpDb\Sql\Update;

/**
 * Writes SET values directly, bypassing the public setters
 */
final class RawValueUpdate extends Update
{
    public function assignRaw(string $column, mixed $value): void
    {
        $this->set ??= new PriorityList();
        $this->set->insert($column, $value);
    }
}
