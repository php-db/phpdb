<?php

declare(strict_types=1);

namespace PhpDbTest\TableGateway\Feature\EventDispatcher;

use PhpDb\TableGateway\Feature\EventDispatcher\TableGatewayEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(TableGatewayEvent::class)]
#[CoversMethod(TableGatewayEvent::class, '__construct')]
#[CoversMethod(TableGatewayEvent::class, 'getName')]
#[CoversMethod(TableGatewayEvent::class, 'getParam')]
#[CoversMethod(TableGatewayEvent::class, 'getParams')]
#[CoversMethod(TableGatewayEvent::class, 'getTarget')]
#[CoversMethod(TableGatewayEvent::class, 'setName')]
#[CoversMethod(TableGatewayEvent::class, 'setParam')]
#[CoversMethod(TableGatewayEvent::class, 'setParams')]
#[CoversMethod(TableGatewayEvent::class, 'setTarget')]
final class TableGatewayEventTest extends TestCase
{
    #[Test]
    public function itCanBeMutated(): void
    {
        $target = new stdClass();
        $event  = new TableGatewayEvent();

        $event->setName('postInsert');
        $event->setParam('insert', 'an insert');
        $event->setParams(['result' => 'a result']);
        $event->setTarget($target);

        static::assertSame('postInsert', $event->getName());
        static::assertSame(['result' => 'a result'], $event->getParams());
        static::assertSame($target, $event->getTarget());
    }

    #[Test]
    public function itCarriesTheNameTargetAndParamsItWasConstructedWith(): void
    {
        $target = new stdClass();

        $event = new TableGatewayEvent(
            name: 'preSelect',
            target: $target,
            params: ['select' => 'a select'],
        );

        static::assertSame('preSelect', $event->getName());
        static::assertSame($target, $event->getTarget());
        static::assertSame(['select' => 'a select'], $event->getParams());
    }

    #[Test]
    public function itFallsBackToTheClassNameWhenNoNameIsGiven(): void
    {
        $event = new TableGatewayEvent();

        static::assertSame(TableGatewayEvent::class, $event->getName());
        static::assertNull($event->getTarget());
        static::assertSame([], $event->getParams());
    }

    #[Test]
    public function itReadsASingleParamAndFallsBackToTheDefaultWhenItIsMissing(): void
    {
        $event = new TableGatewayEvent(
            params: ['select' => 'a select'],
        );

        static::assertSame('a select', $event->getParam('select'));
        static::assertSame('default', $event->getParam('missing', 'default'));
        static::assertNull($event->getParam('missing'));
    }
}
