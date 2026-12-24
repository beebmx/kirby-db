# Connections and tests

## When the connection is created

1. The first use of `DB`, `Schema` or a model that extends `Beebmx\KirbyDb\Model` calls `DatabaseManager::boot()`. It reads the options of Kirby and registers all the drivers. A Kirby instance must exist.
2. Each database is connected with its first query, not before. A page without queries never connects, and a wrong password only fails when it's used.
3. The same instance is used until the end of the request.

You never need to call `boot()` in a project, except to use a plain `Illuminate\Database\Eloquent\Model` from another package before any query.

## `DatabaseManager`

| Method                                      | Description                                                       |
|:--------------------------------------------|:------------------------------------------------------------------|
| `DatabaseManager::boot()`                   | Creates the shared instance if there's none, and returns it       |
| `DatabaseManager::instance()`               | The shared instance, or `null` if it wasn't created               |
| `DatabaseManager::setInstance($manager)`    | Replaces it. With `null`, the next query creates it again from the options |
| `$manager->getCapsule()`                    | Laravel's `Illuminate\Database\Capsule\Manager`                   |
| `$manager->getDefault()`                    | Name of the default driver, like `mysql`                          |

```php
new DatabaseManager(array $drivers, ?string $default = null, ?string $basePath = null);
```

- **Always pass a new manager to `setInstance()`.** Creating one already changes the connection of `DB` and the models, but `DatabaseManager::instance()` would still return the previous one.
- The drivers you pass aren't merged with the examples, so write all their keys. Relative SQLite paths only change if you pass `$basePath`.
- `DB::getCapsuleInstance()` returns the capsule too, or `null` if nothing was used yet.

In a process that runs for a long time, close a connection with:

```php
DatabaseManager::boot()->getCapsule()->getDatabaseManager()->purge('default');
```

The next query connects again.

## Tests with an in-memory database

Never run the tests with the database of the project. Replace the instance before each test:

```php
use App\Models\Product;
use Beebmx\KirbyDb\DatabaseManager;
use Beebmx\KirbyDb\Schema;
use Illuminate\Database\Schema\Blueprint;

function useTestingDatabase(): void
{
    Product::clearBootedModels();

    DatabaseManager::setInstance(new DatabaseManager(
        drivers: [
            'testing' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'foreign_key_constraints' => true,
            ],
        ],
        default: 'testing',
    ));

    Schema::create('products', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- Each new manager starts with an empty database, so there's nothing to clean. Create the tables with the same code as the project: move it to a class or function that both the command and the tests call.
- **A new manager has no model events.** `clearBootedModels()` makes the models run `booted()` again, which registers theirs. It clears all the models, whichever you call it on. Events registered anywhere else must be registered again.
- `paginate()` needs a Kirby instance, because it reads the page from the request:

```php
new Kirby([
    'roots' => ['index' => '/dev/null'],
    'request' => ['url' => 'https://example.com/products', 'query' => ['page' => '2']],
]);
```

- If a model has `$connection = 'reports'`, add a `reports` driver to the manager.
- `:memory:` databases aren't shared: each driver has its own.
- SQLite is less strict than the other databases with types and lengths. If the project uses raw SQL of MySQL or PostgreSQL, test it with a testing database of that type too.

### `Cannot redeclare function e()` in tests

The test runner loads Composer's autoloader before your files, so defining `KIRBY_HELPER_E` in the bootstrap file is too late. Define it in a file loaded before everything:

```php
<?php
// tests/constants.php

const KIRBY_HELPER_E = false;
```

```json
"scripts": {
    "test": "@php -d auto_prepend_file=tests/constants.php vendor/bin/pest"
}
```

Some development packages declare `dump()` too. If the error is `Cannot redeclare function dump()`, add `const KIRBY_HELPER_DUMP = false;`.
