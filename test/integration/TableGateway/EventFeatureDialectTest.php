<?php

declare(strict_types=1);

namespace PhpDbIntegrationTest\TableGateway;

use Laminas\EventManager\EventManager;
use PhpDb\Adapter\Adapter;
use PhpDb\Adapter\Driver\DriverInterface;
use PhpDb\Adapter\Driver\ResultInterface;
use PhpDb\Adapter\Driver\StatementInterface;
use PhpDb\Adapter\ParameterContainer;
use PhpDb\ResultSet\ResultSetInterface;
use PhpDb\Sql\Select;
use PhpDb\TableGateway\Feature\EventFeature;
use PhpDb\TableGateway\Feature\EventFeature\TableGatewayEvent;
use PhpDb\TableGateway\Feature\EventFeatureEventsInterface;
use PhpDb\TableGateway\TableGateway;
use PhpDbTest\TestAsset\CallbackClauseRenderer;
use PhpDbTest\TestAsset\DialectPlatform;
use PhpDbTest\TestAsset\MappedDialect;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A table gateway select, through its events, to the SQL the driver is handed.
 */
#[Group('integration')]
#[CoversNothing]
final class EventFeatureDialectTest extends TestCase
{
    #[Test]
    public function aSelectChangedByAPreSelectListenerIsTheOneRenderedThroughTheDialect(): void
    {
        $sql       = null;
        $statement = $this->createStub(StatementInterface::class);
        $statement->method('getParameterContainer')->willReturn(new ParameterContainer());
        $statement->method('execute')->willReturn($this->createStub(ResultInterface::class));
        $statement->method('setSql')
            ->willReturnCallback(
                static function (?string $rendered) use (&$sql, $statement): StatementInterface {
                    $sql = $rendered;

                    return $statement;
                },
            );

        $driver = $this->createStub(DriverInterface::class);
        $driver->method('createStatement')->willReturn($statement);
        $driver->method('formatParameterName')->willReturnCallback(static fn(string $name): string => ":{$name}");

        $platform = new DialectPlatform(new MappedDialect([
            Select::class => [
                Select::LIMIT => new CallbackClauseRenderer(
                    static fn(Select $select): ?string => null === $select->getLimit() && null !== $select->getOffset()
                        ? 'LIMIT ALL'
                        : null,
                ),
            ],
        ]));

        $listened     = null;
        $eventManager = new EventManager();
        $eventManager->attach(
            EventFeatureEventsInterface::EVENT_PRE_SELECT,
            static function (TableGatewayEvent $event) use (&$listened): void {
                /** @var Select $select */
                $select   = $event->getParam('select');
                $listened = $select->offset(5);
            },
        );

        $gateway = new TableGateway(
            'film',
            new Adapter($driver, $platform, $this->createStub(ResultSetInterface::class)),
            new EventFeature($eventManager),
            $this->createStub(ResultSetInterface::class),
        );

        $gateway->select();

        static::assertSame(
            [Select::class, 'SELECT "film".* FROM "film" LIMIT ALL OFFSET :offset'],
            [$listened::class, $sql],
        );
    }
}
