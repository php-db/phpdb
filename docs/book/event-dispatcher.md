# Event dispatcher features

php-db provides a PSR-14 event dispatcher feature for each gateway:

- `PhpDb\TableGateway\Feature\EventDispatcherFeature` publishes table gateway lifecycle hooks.
- `PhpDb\RowGateway\Feature\EventDispatcherFeature` publishes row gateway lifecycle hooks.

The table gateway feature is the PSR-14 counterpart to php-db's laminas-based `EventFeature`:
same hook contract, different transport. It implements
`PhpDb\TableGateway\Feature\EventFeatureEventsInterface`, so a table gateway accepts it exactly
where `EventFeature` is accepted, and it extends `AbstractFeature`, so it can be combined with
other features in a `FeatureSet`.

## Requirements

Both features accept a `Psr\EventDispatcher\EventDispatcherInterface`, so a PSR-14 dispatcher
implementation must be installed. For example, install `phly/phly-event-dispatcher`:

```bash
composer require phly/phly-event-dispatcher
```

## Table gateway usage

Pass the feature to the gateway constructor:

```php
use PhpDb\TableGateway\Feature\EventDispatcherFeature;
use PhpDb\TableGateway\TableGateway;
use Psr\EventDispatcher\EventDispatcherInterface;

$feature = new EventDispatcherFeature(eventDispatcher: $dispatcher);

$gateway = new TableGateway(
    table   : 'session',
    adapter : $adapter,
    features: $feature,
);
```

To combine it with other features, pass a `FeatureSet` or an array of features to the gateway:

```php
$gateway = new TableGateway('session', $adapter, [$otherFeature, $feature]);
```

Every hook publishes a new `PhpDb\TableGateway\Feature\EventDispatcher\TableGatewayEvent`:

```php
use PhpDb\TableGateway\Feature\EventDispatcher\TableGatewayEvent;

final class SessionWriteLogger
{
    public function __invoke(TableGatewayEvent $event): void
    {
        if ('postInsert' !== $event->getName()) {
            return;
        }

        $insert  = $event->getParam('insert');   // PhpDb\Sql\Insert
        $result  = $event->getParam('result');   // PhpDb\Adapter\Driver\ResultInterface
        $gateway = $event->getTarget();          // PhpDb\TableGateway\TableGatewayInterface
    }
}
```

### Table gateway hooks

The event name is the hook being run, taken from `EventFeatureEventsInterface`. The target is the
table gateway the hook belongs to.

| Hook | Event name | Params |
|---|---|---|
| `preInitialize()` | `preInitialize` | none |
| `postInitialize()` | `postInitialize` | none |
| `preSelect(Select $select)` | `preSelect` | `select` |
| `postSelect(StatementInterface $statement, ResultInterface $result, ResultSetInterface $resultSet)` | `postSelect` | `statement`, `result`, `result_set` |
| `preInsert(Insert $insert)` | `preInsert` | `insert` |
| `postInsert(StatementInterface $statement, ResultInterface $result)` | `postInsert` | `statement`, `result` |
| `preUpdate(Update $update)` | `preUpdate` | `update` |
| `postUpdate(StatementInterface $statement, ResultInterface $result)` | `postUpdate` | `statement`, `result` |
| `preDelete(Delete $delete)` | `preDelete` | `delete` |
| `postDelete(StatementInterface $statement, ResultInterface $result)` | `postDelete` | `statement`, `result` |

The param keys match the ones php-db's `EventFeature` uses, so a listener written for one feature
reads the same keys from the other. Read them with `getParam($name)` or `getParams()`.

## Row gateway usage

`PhpDb\RowGateway\Feature\EventDispatcherFeature` implements the shared
`PhpDb\Feature\FeatureInterface`, so it can be combined with other row gateway features in a
`FeatureSet`. Pass the feature to the row gateway constructor:

```php
use PhpDb\RowGateway\Feature\EventDispatcherFeature;
use PhpDb\RowGateway\RowGateway;

$feature = new EventDispatcherFeature(eventDispatcher: $dispatcher);

$gateway = new RowGateway(
    primaryKeyColumn: 'id',
    table           : 'artist',
    adapterOrSql    : $adapter,
    features        : $feature,
);
```

To combine it with other features, pass a `FeatureSet` or an array of features:

```php
$gateway = new RowGateway('id', 'artist', $adapter, [$otherFeature, $feature]);
```

Every hook publishes a new `PhpDb\RowGateway\Feature\EventDispatcher\RowGatewayEvent`:

```php
use PhpDb\RowGateway\Feature\EventDispatcherFeature;
use PhpDb\RowGateway\Feature\EventDispatcher\RowGatewayEvent;

final class RowWriteLogger
{
    public function __invoke(RowGatewayEvent $event): void
    {
        if (EventDispatcherFeature::EVENT_POST_SAVE !== $event->getName()) {
            return;
        }

        $rowsAffected = $event->getParam('rows_affected'); // int
        $where        = $event->getParam('where');         // array<string, ColumnValue>
        $update       = $event->getParam('update');        // bool
        $gateway      = $event->getTarget();                // PhpDb\RowGateway\RowGatewayInterface
    }
}
```

### Row gateway hooks

The event name is the hook being run, taken from the constants on
`PhpDb\RowGateway\Feature\EventDispatcherFeature`. The target is the row gateway the hook belongs
to.

| Hook | Event name | Params |
|---|---|---|
| `preInitialize()` | `preInitialize` | none |
| `postInitialize()` | `postInitialize` | none |
| `preSave(bool $update, array $data)` | `preSave` | `update`, `data` |
| `postSave(int $rowsAffected, array $where, bool $update)` | `postSave` | `rows_affected`, `where`, `update` |
| `preDelete(array $where)` | `preDelete` | `where` |
| `postDelete(array $where, int $rowsAffected)` | `postDelete` | `where`, `rows_affected` |

`update` is `true` when the row already exists in the database and `false` for an insert. `data`
is the row data about to be written, `where` is keyed by the primary key columns, and
`rows_affected` is the statement's affected row count. Read the params with `getParam($name)` or
`getParams()`.

## Notes

Each feature publishes a fresh event per hook rather than mutating one shared instance, so a
listener may keep the event it receives. `TableGatewayEvent` and `RowGatewayEvent` are mutable:
`setName()`, `setParams()` and `setTarget()` are available on each event. A dispatch of either
event class with no name reports the class name.

The gateway is available as the event target because the feature's `setTargetGateway()` method is
called by the feature set when the feature is attached. Building the feature and reading a target
before attaching it is a programming error, not a supported state.
