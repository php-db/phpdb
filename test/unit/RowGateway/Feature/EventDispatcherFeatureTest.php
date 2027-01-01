<?php

declare(strict_types=1);

namespace PhpDbTest\RowGateway\Feature;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\RowGateway\Feature\EventDispatcher\RowGatewayEvent;
use PhpDb\RowGateway\Feature\EventDispatcherFeature;
use PhpDb\RowGateway\RowGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_map;
use function array_unique;
use function spl_object_id;

#[CoversClass(EventDispatcherFeature::class)]
#[CoversMethod(EventDispatcherFeature::class, '__construct')]
#[CoversMethod(EventDispatcherFeature::class, 'getEventDispatcher')]
#[CoversMethod(EventDispatcherFeature::class, 'getMagicMethodSpecifications')]
#[CoversMethod(EventDispatcherFeature::class, 'getName')]
#[CoversMethod(EventDispatcherFeature::class, 'setTargetGateway')]
#[CoversMethod(EventDispatcherFeature::class, 'preInitialize')]
#[CoversMethod(EventDispatcherFeature::class, 'postInitialize')]
#[CoversMethod(EventDispatcherFeature::class, 'preSave')]
#[CoversMethod(EventDispatcherFeature::class, 'postSave')]
#[CoversMethod(EventDispatcherFeature::class, 'preDelete')]
#[CoversMethod(EventDispatcherFeature::class, 'postDelete')]
final class EventDispatcherFeatureTest extends TestCase
{
    /** @var list<RowGatewayEvent> */
    private array $dispatched = [];

    #[Test]
    public function itCarriesTheHooksArgumentsAsEventParams(): void
    {
        $feature = $this->feature($this->rowGateway());

        $feature->preInitialize();
        $feature->postInitialize();
        $feature->preSave(false, ['name' => 'foo']);
        $feature->postSave(1, ['id' => 42], false);
        $feature->preDelete(['id' => 1]);
        $feature->postDelete(['id' => 1], 1);

        static::assertSame(
            [
                [],
                [],
                ['update' => false, 'data' => ['name' => 'foo']],
                ['rows_affected' => 1, 'where' => ['id' => 42], 'update' => false],
                ['where' => ['id' => 1]],
                ['where' => ['id' => 1], 'rows_affected' => 1],
            ],
            array_map(static fn(RowGatewayEvent $event): array => $event->getParams(), $this->dispatched),
        );
    }

    #[Test]
    public function itDispatchesTheInitializeHooksWhenGivenToAConcreteRowGateway(): void
    {
        $feature = $this->feature();

        $gateway = new RowGateway('id', 'foo', $this->createStub(AdapterInterface::class), $feature);

        static::assertSame(
            [
                EventDispatcherFeature::EVENT_PRE_INITIALIZE,
                EventDispatcherFeature::EVENT_POST_INITIALIZE,
            ],
            array_map(static fn(RowGatewayEvent $event): string => $event->getName(), $this->dispatched),
        );
        foreach ($this->dispatched as $event) {
            static::assertSame($gateway, $event->getTarget());
        }
    }

    #[Test]
    public function itExposesTheComposedDispatcher(): void
    {
        $dispatcher = $this->createStub(EventDispatcherInterface::class);

        static::assertSame(
            $dispatcher,
            (new EventDispatcherFeature(
                eventDispatcher: $dispatcher,
            ))->getEventDispatcher(),
        );
    }

    #[Test]
    public function itIdentifiesItselfWithoutMagicMethodSpecifications(): void
    {
        $feature = new EventDispatcherFeature(
            eventDispatcher: $this->createStub(EventDispatcherInterface::class),
        );

        static::assertSame(EventDispatcherFeature::class, $feature->getName());
        static::assertSame([], $feature->getMagicMethodSpecifications());
    }

    #[Test]
    public function itPublishesAFreshEventInstancePerHook(): void
    {
        $this->runEveryHook();

        static::assertCount(6, $this->dispatched);
        static::assertCount(
            6,
            array_unique(array_map(spl_object_id(...), $this->dispatched)),
        );
    }

    #[Test]
    public function itPublishesOneEventPerLifecycleHookUnderThatHooksName(): void
    {
        $this->runEveryHook();

        static::assertSame(
            [
                EventDispatcherFeature::EVENT_PRE_INITIALIZE,
                EventDispatcherFeature::EVENT_POST_INITIALIZE,
                EventDispatcherFeature::EVENT_PRE_SAVE,
                EventDispatcherFeature::EVENT_POST_SAVE,
                EventDispatcherFeature::EVENT_PRE_DELETE,
                EventDispatcherFeature::EVENT_POST_DELETE,
            ],
            array_map(static fn(RowGatewayEvent $event): string => $event->getName(), $this->dispatched),
        );
    }

    #[Test]
    public function itTargetsEveryPublishedEventAtTheRowGateway(): void
    {
        $gateway = $this->runEveryHook();

        static::assertCount(6, $this->dispatched);
        foreach ($this->dispatched as $event) {
            static::assertSame($gateway, $event->getTarget());
        }
    }

    /**
     * Builds a feature whose dispatcher records every event it is handed.
     */
    private function feature(?RowGateway $gateway = null): EventDispatcherFeature
    {
        $dispatcher = $this->createStub(EventDispatcherInterface::class);
        $dispatcher->method('dispatch')
            ->willReturnCallback(
                function (object $event): object {
                    if ($event instanceof RowGatewayEvent) {
                        $this->dispatched[] = $event;
                    }

                    return $event;
                },
            );

        $feature = new EventDispatcherFeature(
            eventDispatcher: $dispatcher,
        );
        if (null !== $gateway) {
            $feature->setTargetGateway($gateway);
        }

        return $feature;
    }

    private function rowGateway(): RowGateway
    {
        return new RowGateway('id', 'foo', $this->createStub(AdapterInterface::class));
    }

    /**
     * Drives every lifecycle hook, and returns the gateway they were driven against.
     */
    private function runEveryHook(): RowGateway
    {
        $gateway = $this->rowGateway();
        $feature = $this->feature($gateway);

        $feature->preInitialize();
        $feature->postInitialize();
        $feature->preSave(true, ['id' => 1, 'name' => 'foo']);
        $feature->postSave(1, ['id' => 1], true);
        $feature->preDelete(['id' => 1]);
        $feature->postDelete(['id' => 1], 1);

        return $gateway;
    }
}
