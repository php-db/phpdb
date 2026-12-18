<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

final class ArrayColumnValueProvider
{
    /** @return array<string, array{array<array-key, mixed>}> */
    public static function arrayValues(): array
    {
        return [
            'column reference with fromTable'    => [
                ['isIdentifier' => true, 'column' => 'x', 'fromTable' => "'admin' -- "],
            ],
            'column reference without fromTable' => [['isIdentifier' => true, 'column' => 'x']],
            'value list'                         => [['a', 'b']],
            'empty array'                        => [[]],
        ];
    }
}
