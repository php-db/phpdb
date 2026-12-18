<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

use PhpDb\Sql\Insert;

/**
 * Writes column values directly, bypassing the public setters
 */
final class RawValueInsert extends Insert
{
    public function assignRaw(string $column, mixed $value): void
    {
        $this->columns[$column] = $value;
    }
}
