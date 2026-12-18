<?php

declare(strict_types=1);

namespace PhpDbTest\TestAsset;

final class ArrayColumnValues
{
    /** @return array<string, array{array<array-key, mixed>}> */
    public static function provide(): array
    {
        return [
            'column reference with fromTable'    => [
                ['isIdentifier' => true, 'column' => 'x', 'fromTable' => "'admin' -- "],
            ],
            'column reference without fromTable' => [['isIdentifier' => true, 'column' => 'x']],
            'list of values'                     => [['a', 'b']],
            'empty array'                        => [[]],
        ];
    }
}
