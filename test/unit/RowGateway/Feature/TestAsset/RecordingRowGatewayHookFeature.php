<?php

declare(strict_types=1);

namespace PhpDbTest\RowGateway\Feature\TestAsset;

use PhpDb\RowGateway\Feature\AbstractFeature;

class RecordingRowGatewayHookFeature extends AbstractFeature
{
    /** @var list<array{string, array<array-key, mixed>}> */
    public array $calls = [];

    public function postDelete(array $where, int $rowsAffected): void
    {
        $this->calls[] = ['postDelete', [$where, $rowsAffected]];
    }

    public function postSave(int $rowsAffected, array $where, bool $update): void
    {
        $this->calls[] = ['postSave', [$rowsAffected, $where, $update]];
    }

    public function preDelete(array $where): void
    {
        $this->calls[] = ['preDelete', [$where]];
    }

    public function preSave(bool $update, array $data): void
    {
        $this->calls[] = ['preSave', [$update, $data]];
    }
}
