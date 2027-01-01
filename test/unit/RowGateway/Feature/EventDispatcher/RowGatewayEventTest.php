<?php

declare(strict_types=1);

namespace PhpDbTest\RowGateway\Feature\EventDispatcher;

use PhpDb\RowGateway\Feature\EventDispatcher\RowGatewayEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(RowGatewayEvent::class)]
#[CoversMethod(RowGatewayEvent::class, '__construct')]
#[CoversMethod(RowGatewayEvent::class, 'getName')]
#[CoversMethod(RowGatewayEvent::class, 'getParam')]
#[CoversMethod(RowGatewayEvent::class, 'getParams')]
#[CoversMethod(RowGatewayEvent::class, 'getTarget')]
#[CoversMethod(RowGatewayEvent::class, 'setName')]
#[CoversMethod(RowGatewayEvent::class, 'setParam')]
#[CoversMethod(RowGatewayEvent::class, 'setParams')]
#[CoversMethod(RowGatewayEvent::class, 'setTarget')]
final class RowGatewayEventTest extends TestCase
{
    #[Test]
    public function itCanBeMutated(): void
    {
        $target = new stdClass();
        $event  = new RowGatewayEvent();

        $event->setName('postSave');
        $event->setParam('data', ['name' => 'foo']);
        $event->setParams(['rows_affected' => 1]);
        $event->setTarget($target);

        static::assertSame('postSave', $event->getName());
        static::assertSame(['rows_affected' => 1], $event->getParams());
        static::assertSame($target, $event->getTarget());
    }

    #[Test]
    public function itCarriesTheNameTargetAndParamsItWasConstructedWith(): void
    {
        $target = new stdClass();

        $event = new RowGatewayEvent(
            name: 'preDelete',
            target: $target,
            params: ['where' => ['id' => 1]],
        );

        static::assertSame('preDelete', $event->getName());
        static::assertSame($target, $event->getTarget());
        static::assertSame(['where' => ['id' => 1]], $event->getParams());
    }

    #[Test]
    public function itFallsBackToTheClassNameWhenNoNameIsGiven(): void
    {
        $event = new RowGatewayEvent();

        static::assertSame(RowGatewayEvent::class, $event->getName());
        static::assertNull($event->getTarget());
        static::assertSame([], $event->getParams());
    }

    #[Test]
    public function itReadsASingleParamAndFallsBackToTheDefaultWhenItIsMissing(): void
    {
        $event = new RowGatewayEvent(
            params: ['where' => ['id' => 1]],
        );

        static::assertSame(['id' => 1], $event->getParam('where'));
        static::assertSame('default', $event->getParam('missing', 'default'));
        static::assertNull($event->getParam('missing'));
    }
}
