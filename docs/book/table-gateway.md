# Table Gateways

The Table Gateway subcomponent provides an object-oriented representation of
a database table; its methods mirror the most common table operations. In
code, the interface resembles:

## TableGatewayInterface Definition

```php
namespace PhpDb\TableGateway;

use PhpDb\ResultSet\ResultSetInterface;
use PhpDb\Sql\Where;

interface TableGatewayInterface
{
    public function getTable();
    public function select(Where|Closure|array|string $where): ResultSetInterface;
    public function insert(array $set): int;
    public function update(array $set, Where|Closure|array|string $where): int;
    public function delete(Where|Closure|array|string $where): int;
}
```

There are two primary implementations of the `TableGatewayInterface`,
`AbstractTableGateway` and `TableGateway`. The `AbstractTableGateway` is an
abstract basic implementation that provides functionality for `select()`,
`insert()`, `update()`, `delete()`, as well as an additional API for doing
these same kinds of tasks with explicit `PhpDb\Sql` objects: `selectWith()`,
`insertWith()`, `updateWith()`, and `deleteWith()`. In addition,
AbstractTableGateway also implements a "Feature" API, that allows for
expanding the behaviors of the base `TableGateway` implementation without
having to extend the class with this new functionality.  The `TableGateway`
concrete implementation simply adds a sensible constructor to the
`AbstractTableGateway` class so that out-of-the-box, `TableGateway` does not
need to be extended in order to be consumed and utilized to its fullest.

## Quick start

The following example uses `PhpDb\TableGateway\TableGateway`, which defines
the following API:

```php title="TableGateway Class API"
namespace PhpDb\TableGateway;

use PhpDb\Adapter\AdapterInterface;
use PhpDb\ResultSet\ResultSet;
use PhpDb\ResultSet\ResultSetInterface;
use PhpDb\Sql;
use PhpDb\Sql\TableIdentifier;

class TableGateway extends AbstractTableGateway
{
    public $lastInsertValue;
    public $table;
    public $adapter;

    public function __construct(
        TableIdentifier|string $table,
        AdapterInterface $adapter,
        Feature\AbstractFeature|Feature\FeatureSet|
            Feature\AbstractFeature[] $features = null,
        ResultSetInterface $resultSetPrototype = null,
        Sql\Sql $sql = null
    );

    /** Inherited from AbstractTableGateway */

    public function isInitialized(): bool;
    public function initialize(): void;
    public function getTable(): TableIdentifier|array|string;
    public function getAdapter(): AdapterInterface;
    public function getColumns(): array;
    public function getFeatureSet(): ?Feature\FeatureSet;
    public function getResultSetPrototype(): ResultSetInterface;
    public function getSql(): Sql\Sql;
    public function select(
        Sql\Where|Closure|array|string|null $where = null
    ): ResultSetInterface;
    public function selectWith(Sql\Select $select): ResultSetInterface;
    public function insert(array $set): int;
    public function insertWith(Sql\Insert $insert): int;
    public function update(
        array $set,
        Sql\Where|Closure|array|string|null $where = null,
        ?array $joins = null
    ): int;
    public function updateWith(Sql\Update $update): int;
    public function delete(Sql\Where|Closure|array|string $where): int;
    public function deleteWith(Sql\Delete $delete): int;
    public function getLastInsertValue(): int;
}
```

The concrete `TableGateway` object uses constructor injection for getting
dependencies and options into the instance. The table name and an instance of
an `Adapter` are all that is required to create an instance.

Out of the box, this implementation makes no assumptions about table
structure or metadata, and when `select()` is executed, a simple `ResultSet`
object with the populated `Adapter`'s `Result` (the datasource) will be
returned and ready for iteration.

```php title="Basic Select Operations"
use PhpDb\TableGateway\TableGateway;

$projectTable = new TableGateway('project', $adapter);
$rowset = $projectTable->select(['type' => 'PHP']);

echo 'Projects of type PHP: ' . PHP_EOL;
foreach ($rowset as $projectRow) {
    echo $projectRow['name'] . PHP_EOL;
}

// Or, when expecting a single row:
$artistTable = new TableGateway('artist', $adapter);
$rowset      = $artistTable->select(['id' => 2]);
$artistRow   = $rowset->current();

var_dump($artistRow);
```

The `select()` method takes the same arguments as
`PhpDb\Sql\Select::where()`; arguments will be passed to the `Select`
instance used to build the SELECT query. This means the following is
possible:

```php title="Advanced Select with Callback"
use PhpDb\TableGateway\TableGateway;
use PhpDb\Sql\Select;

$artistTable = new TableGateway('artist', $adapter);

// Search for at most 2 artists who's name starts with Brit, ascending:
$rowset = $artistTable->select(function (Select $select) {
    $select->where->like('name', 'Brit%');
    $select->order('name ASC')->limit(2);
});
```

## TableGateway Features

The Features API allows for extending the functionality of the base
`TableGateway` object without having to polymorphically extend the base
class. This allows for a wider array of possible mixing and matching of
features to achieve a particular behavior that needs to be attained to make
the base implementation of `TableGateway` useful for a particular problem.

With the `TableGateway` object, features should be injected through the
constructor. The constructor can take features in 3 different forms:

- as a single `Feature` instance
- as a `FeatureSet` instance
- as an array of `Feature` instances

A gateway given no features does not create a `FeatureSet`, so its operations
skip feature dispatch entirely. `getFeatureSet()` returns the configured
`FeatureSet`, or `null` when the gateway has none. In a subclass,
`$this->featureSet` is `null` until a feature set is configured, so read it
with `?->` or check the result of `getFeatureSet()` for `null`.

There are a number of features built-in and shipped with laminas-db:

### GlobalAdapterFeature

Use a global/static adapter without injecting it into a `TableGateway`
instance. This is only useful when extending the `AbstractTableGateway`
implementation:

```php
use PhpDb\TableGateway\AbstractTableGateway;
use PhpDb\TableGateway\Feature;

class MyTableGateway extends AbstractTableGateway
{
    public function __construct()
    {
        $this->table      = 'my_table';
        $this->featureSet = new Feature\FeatureSet();
        $this->featureSet->addFeature(new Feature\GlobalAdapterFeature());
        $this->initialize();
    }
}

// elsewhere in code, in a bootstrap
PhpDb\TableGateway\Feature\GlobalAdapterFeature::setStaticAdapter(
    $adapter
);

// in a controller, or model somewhere
$table = new MyTableGateway(); // adapter is statically loaded
```

### PrimaryReplicaFeature

Use a primary adapter for `insert()`, `update()`, and `delete()`, but switch
to a replica adapter for all `select()` operations:

```php
$table = new TableGateway(
    'artist',
    $adapter,
    new Feature\PrimaryReplicaFeature($replicaAdapter)
);
```

### MasterSlaveFeature

> ### Deprecated
>
> `MasterSlaveFeature` is deprecated as of 0.6.0 and will be removed in the next
> major release. Use [PrimaryReplicaFeature](#primaryreplicafeature) instead.

`MasterSlaveFeature` extends `PrimaryReplicaFeature` and retains the original
API; `getSlaveAdapter()` and `getSlaveSql()` proxy to `getReplicaAdapter()` and
`getReplicaSql()` respectively.

### MetadataFeature

Populate `TableGateway` with column information from a `Metadata` object. It
also stores primary key information for the `RowGatewayFeature`:

```php
$table = new TableGateway('artist', $adapter, new Feature\MetadataFeature());
```

### EventFeature

> **Deprecated:** Use [EventDispatcherFeature](event-dispatcher.md) instead. `EventFeature` will
> be removed in the next major release.

Compose a
[laminas-eventmanager](https://github.com/laminas/laminas-eventmanager)
`EventManager` instance and attach listeners to lifecycle events. See the
[section on lifecycle events below](#tablegateway-lifecycle-events) for
details:

```php
$table = new TableGateway(
    'artist',
    $adapter,
    new Feature\EventFeature($eventManagerInstance)
);
```

### RowGatewayFeature

Return `RowGateway` instances when iterating `select()` results:

```php
$table   = new TableGateway('artist', $adapter, new Feature\RowGatewayFeature('id'));
$results = $table->select(['id' => 2]);

$artistRow       = $results->current();
$artistRow->name = 'New Name';
$artistRow->save();
```

## TableGateway LifeCycle Events

When the `EventFeature` is enabled on the `TableGateway` instance, you may
attach to any of the following events, which provide access to the
parameters listed.

- `preInitialize` (no parameters)
- `postInitialize` (no parameters)
- `preSelect`, with the following parameters:
    - `select`, with type `PhpDb\Sql\Select`
- `postSelect`, with the following parameters:
    - `statement`, with type `PhpDb\Adapter\Driver\StatementInterface`
    - `result`, with type `PhpDb\Adapter\Driver\ResultInterface`
    - `resultSet`, with type `PhpDb\ResultSet\ResultSetInterface`
- `preInsert`, with the following parameters:
    - `insert`, with type `PhpDb\Sql\Insert`
- `postInsert`, with the following parameters:
    - `statement` with type `PhpDb\Adapter\Driver\StatementInterface`
    - `result` with type `PhpDb\Adapter\Driver\ResultInterface`
- `preUpdate`, with the following parameters:
    - `update`, with type `PhpDb\Sql\Update`
- `postUpdate`, with the following parameters:
    - `statement`, with type `PhpDb\Adapter\Driver\StatementInterface`
    - `result`, with type `PhpDb\Adapter\Driver\ResultInterface`
- `preDelete`, with the following parameters:
    - `delete`, with type `PhpDb\Sql\Delete`
- `postDelete`, with the following parameters:
    - `statement`, with type `PhpDb\Adapter\Driver\StatementInterface`
    - `result`, with type `PhpDb\Adapter\Driver\ResultInterface`

Listeners receive a
`PhpDb\TableGateway\Feature\EventFeature\TableGatewayEvent` instance as an
argument. Within the listener, you can retrieve a parameter by name from the
event using the following syntax:

```php title="Retrieving Event Parameters"
$parameter = $event->getParam($paramName);
```

As an example, you might attach a listener on the `postInsert` event as
follows:

```php title="Attaching a Listener to postInsert Event"
use PhpDb\Adapter\Driver\ResultInterface;
use PhpDb\TableGateway\Feature\EventFeature\TableGatewayEvent;
use Laminas\EventManager\EventManager;

/** @var EventManager $eventManager */
$eventManager->attach('postInsert', function (TableGatewayEvent $event) {
    /** @var ResultInterface $result */
    $result = $event->getParam('result');
    $generatedId = $result->getGeneratedValue();

    // do something with the generated identifier...
});
```
