---
name: kirby-db
description: "How to use a database in a Kirby CMS project with the beebmx/kirby-db plugin: Laravel's Query Builder, Eloquent ORM, Schema and pagination. Use when writing queries with Beebmx\\KirbyDb\\DB, creating Eloquent models that extend Beebmx\\KirbyDb\\Model, creating or changing tables with Beebmx\\KirbyDb\\Schema, paginating with paginate(), simplePaginate() or cursorPaginate(), setting the beebmx.db.default or beebmx.db.drivers options (sqlite, mysql, mariadb, pgsql, sqlsrv), showing database rows in controllers, templates, routes or virtual pages, testing with an in-memory SQLite database and DatabaseManager, or fixing errors like 'Cannot redeclare function e()', 'Database connection [mysql] not configured', 'A facade root has not been set' or 'Class Beebmx\\KirbyDB\\DB not found'."
---

# Kirby DB

`beebmx/kirby-db` adds Laravel's database packages (`illuminate/database`, `illuminate/events` and `illuminate/pagination`) to Kirby. The Query Builder, Eloquent, Schema and pagination work as in the Laravel documentation. The rest of Laravel isn't there: see [What isn't available](#what-isnt-available).

This skill describes version 5.1, for Kirby 4, 5 and 6 and PHP 8.4 or higher. It accepts `illuminate/*` 10 to 13. Check the installed versions with `composer show beebmx/kirby-db` and `composer show illuminate/database`, and read the Laravel documentation of that version. On PHP 8.6, use `illuminate/*` 13: version 12 shows deprecation notices, which stop the page when `debug` is on. Never edit the installed plugin (usually `site/plugins/kirby-db`).

**Don't run queries that change or delete data in a real database unless the user asks for it.**

More detail in:

- [references/configuration.md](references/configuration.md): all the keys of every driver, SQLite, several connections
- [references/kirby.md](references/kirby.md): controllers, routes, forms, virtual pages, page cache
- [references/testing.md](references/testing.md): `DatabaseManager`, when the connection is created, tests with in-memory SQLite

## Setup

```bash
composer require beebmx/kirby-db
```

Composer is the only way to install it. Then disable Kirby's `e()` helper in `index.php`, **before** loading `vendor/autoload.php`:

```php
<?php

const KIRBY_HELPER_E = false;

require __DIR__.'/vendor/autoload.php';

echo (new Kirby)->render();
```

Without it, or with it after the autoloader, PHP stops with `Cannot redeclare function e()`. Any other script that loads the autoloader (tests, cron jobs) needs it too.

`e()` is now Laravel's: it escapes a value and **returns** it. Kirby's `e($condition, 'active')` doesn't fail, but no longer prints anything. Replace those calls:

```php
<a class="<?= $item->isOpen() ? 'active' : '' ?>">
```

## Configuration

```php
<?php
// site/config/config.php

return [
    'beebmx.db.default' => 'mysql',
    'beebmx.db.drivers' => [
        'mysql' => [
            'driver' => 'mysql',
            'host' => getenv('DB_HOST'),
            'port' => getenv('DB_PORT') ?: '3306',
            'database' => getenv('DB_DATABASE'),
            'username' => getenv('DB_USERNAME'),
            'password' => getenv('DB_PASSWORD'),
        ],
    ],
];
```

- **Keep credentials out of the code.** Read them from environment variables, with whatever the project uses. `env()` exists, but it fails with `Class "PhpOption\Option" not found` unless `vlucas/phpdotenv` is installed. [`beebmx/kirby-env`](https://github.com/beebmx/kirby-env) installs it and loads `.env` files; with it, use `env('DB_HOST')`, because `getenv()` doesn't see the variables of the file.
- **Always set `beebmx.db.default`.** If it isn't set, the first driver that differs from the examples is used, or `sqlite` if there's none. The four examples go first (`sqlite`, `mysql`, `pgsql`, `sqlsrv`), whatever the order in your config.
- **Your drivers are merged with the examples, key by key.** You only need the keys that change, but a forgotten one takes the value of the example without an error: `username` is `user`, `database` is `database`, `host` is `127.0.0.1`.
- A relative SQLite path starts at Kirby's `base` root, or at `index` if there's no `base`. The file must exist.
- `'beebmx.db' => ['default' => ..., 'drivers' => [...]]` works too, but `'beebmx' => ['db' => [...]]` is ignored.

## Query Builder

```php
use Beebmx\KirbyDb\DB;

$products = DB::table('products')
    ->where('active', true)
    ->orderBy('name')
    ->get();                                                 // Collection of stdClass objects

$product = DB::table('products')->where('slug', $slug)->first();   // Object or null

$id = DB::table('products')->insertGetId(['name' => 'Axe', 'slug' => 'axe']);
DB::table('products')->where('id', $id)->update(['price' => 500]);
DB::table('products')->where('id', $id)->delete();
```

`insert()` and `update()` don't fill `created_at` and `updated_at`; Eloquent does. Everything else is in the [Laravel documentation](https://laravel.com/docs/queries).

### Raw queries

Always pass values as bindings, never inside the string:

```php
$rows = DB::select('select * from products where price > ?', [$price]);

$rows = DB::table('products')->whereRaw('price * stock > ?', [$total])->get();
```

### Transactions

```php
$order = DB::transaction(function () use ($data) {
    $order = Order::create($data);
    $order->items()->createMany($data['items']);

    return $order;
});
```

An exception rolls everything back and is thrown again. `DB::beginTransaction()`, `DB::commit()` and `DB::rollBack()` work too. They act on the default connection; for another one, use `DB::connection('reports')->transaction(...)`.

### Other connections

```php
DB::connection('reports')->table('visits')->count();
```

**The default driver is registered as `default`, not with its own name.** With `'beebmx.db.default' => 'mysql'`, `DB::connection('mysql')` throws `Database connection [mysql] not configured.` The same happens with `$connection = 'mysql'` in a model and with `Product::on('mysql')`.

| To use                      | Query Builder               | Model                              |
|:----------------------------|:----------------------------|:-----------------------------------|
| The default driver          | `DB::table()`               | Don't set `$connection`            |
| Any other driver            | `DB::connection('reports')` | `protected $connection = 'reports';` |

## Eloquent models

```php
<?php
// app/Models/Product.php

namespace App\Models;

use Beebmx\KirbyDb\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    protected $fillable = ['category_id', 'name', 'slug', 'price', 'active'];

    protected $casts = [
        'price' => 'integer',
        'active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
```

```php
use App\Models\Product;

$products = Product::query()->active()->with('category')->get();
$product = Product::create(['category_id' => 1, 'name' => 'Axe', 'slug' => 'axe']);
$product->update(['price' => 500]);
```

- **Extend `Beebmx\KirbyDb\Model`**, not `Illuminate\Database\Eloquent\Model`. The first one creates the connections when it's used. The second one fails with `Call to a member function connection() on null` if nothing used the database before.
- **Use a namespace, and load the classes with Composer.** Follow the directory that the project already has. If there's none, add one to `composer.json` and run `composer dump-autoload`:

```json
"autoload": {
    "psr-4": {
        "App\\": "app/"
    }
}
```

- `site/models` is for Kirby's page models. Don't put Eloquent models there.
- The table is the plural of the class in snake case (`OrderItem` is `order_items`). Set `protected $table` for any other name.
- Eloquent expects an `id` column, and `created_at` and `updated_at`. Without the last two, set `public $timestamps = false;`.
- `create()` and `fill()` ignore the attributes that aren't in `$fillable`. If the model has no `$fillable` at all, they throw a `MassAssignmentException`.

Relationships, scopes, casts, accessors and soft deletes work as in the [Laravel documentation](https://laravel.com/docs/eloquent). Check the installed version before using recent syntax: the `casts()` method needs `illuminate/database` 11, and the `#[Scope]` attribute, 12.

### Events and observers

```php
Product::creating(function (Product $product) {
    $product->slug = Kirby\Toolkit\Str::slug($product->name);
});

Product::observe(ProductObserver::class);
```

- Register them where they always run, before the changes: in the `booted()` method of the model, or in a plugin of the project. In a controller, they only work in that page.
- They're only called for changes to a model. `Product::query()->update([...])`, `Product::query()->delete()` and `DB::table()` don't call them.
- Kirby's hooks don't run for database changes, and these events don't run for changes in Kirby's content.

## Creating tables

```php
use Beebmx\KirbyDb\Schema;
use Illuminate\Database\Schema\Blueprint;

if (! Schema::hasTable('products')) {
    Schema::create('products', function (Blueprint $table) {
        $table->id();
        $table->foreignId('category_id')->constrained();
        $table->string('name');
        $table->string('slug')->unique();
        $table->unsignedInteger('price')->default(0);
        $table->boolean('active')->default(true)->index();
        $table->timestamps();
    });
}

if (! Schema::hasColumn('products', 'sku')) {
    Schema::table('products', function (Blueprint $table) {
        $table->string('sku')->nullable();
    });
}
```

There's no `php artisan migrate`, and nothing records which changes were applied. `Schema::create()` fails if the table exists, so check first, as above.

**Never run this in `config.php`, a plugin's `index.php`, a controller or a template**: it would query the structure in every request, and two requests at once could collide. Put it in something that runs once per deploy. If the project has the [Kirby CLI](https://github.com/getkirby/cli), a command is the best place:

```php
<?php
// site/commands/db/setup.php, runs with: kirby db:setup

use Beebmx\KirbyDb\Schema;

return [
    'description' => 'Creates the missing database tables',
    'args' => [],
    'command' => static function ($cli): void {
        // The Schema code from above

        $cli->success('The database is ready');
    },
];
```

- New columns in a table that has rows need `nullable()` or `default()`.
- `Schema` always uses the default connection. `Schema::connection()` doesn't exist: use `DB::schema('reports')->create(...)`.
- `Schema::drop()`, `Schema::dropIfExists()` and `dropColumn()` delete data. Ask the user first, and recommend a backup.

## Pagination

```php
// site/controllers/products.php

use App\Models\Product;

return fn () => [
    'products' => Product::query()
        ->active()
        ->with('category')
        ->orderBy('name')
        ->paginate(15)
        ->withQueryString(),
];
```

| Method             | Page from       | Total and page numbers | Use it for                                |
|:-------------------|:----------------|:-----------------------|:------------------------------------------|
| `paginate()`       | `?page=2`       | Yes, with a count query | Numbered links                           |
| `simplePaginate()` | `?page=2`       | No                     | Previous and next only                    |
| `cursorPaginate()` | `?cursor=...`   | No                     | Big tables, infinite scroll. Needs `orderBy()` on a unique column |

They work with `DB::table()` too. The page is read from the Kirby request; a value that isn't valid is page 1. A page after the last one is an empty list, not an error.

**`links()` and `render()` don't work**, nor printing the paginator, because they need Laravel's views. Write the links:

```php
<?php foreach ($products as $product): ?>
  <h2><?= esc($product->name) ?></h2>
<?php endforeach ?>

<?php if ($products->hasPages()): ?>
<nav>
  <?php if ($url = $products->previousPageUrl()): ?>
  <a href="<?= esc($url) ?>" rel="prev">Previous</a>
  <?php endif ?>

  <?php foreach ($products->getUrlRange(1, $products->lastPage()) as $number => $url): ?>
  <a href="<?= esc($url) ?>"<?= $number === $products->currentPage() ? ' aria-current="page"' : '' ?>><?= $number ?></a>
  <?php endforeach ?>

  <?php if ($url = $products->nextPageUrl()): ?>
  <a href="<?= esc($url) ?>" rel="next">Next</a>
  <?php endif ?>
</nav>
<?php endif ?>
```

`getUrlRange()`, `lastPage()` and `total()` are only for `paginate()`. `withQueryString()` keeps the other parameters of the URL, like a search.

### Next to Kirby's pagination

Kirby's `$pages->paginate()` is another class (`Kirby\Cms\Pagination`), with other methods: `prevPageUrl()` instead of `previousPageUrl()`, for example. By default it reads `/page:2`, so both can be in the same page without affecting each other.

If the project sets `'pagination' => ['method' => 'query']`, both read `?page=2`. Use another name for one of them:

```php
Product::query()->paginate(15, pageName: 'products');   // ?products=2
```

## Names that clash with Kirby

Kirby has global aliases for many of its classes. In a file without the right `use`, you get Kirby's class, sometimes without a clear error:

| Without `use`         | It's Kirby's                  | What you want                                     |
|:----------------------|:------------------------------|:--------------------------------------------------|
| `DB::`, `Db::`        | `Kirby\Database\Db`           | `use Beebmx\KirbyDb\DB;`                          |
| `User`, `Page`, `File`, `Site` | `Kirby\Cms\User`, ... | `use App\Models\User;`, or another name like `Customer` |
| `Collection`          | `Kirby\Cms\Collection`        | `use Illuminate\Support\Collection;`              |
| `Pagination`          | `Kirby\Cms\Pagination`        | The result of `paginate()`                        |
| `Str`                 | `Kirby\Toolkit\Str`           | `use Illuminate\Support\Str;`                     |

- **Add `use Beebmx\KirbyDb\DB;` to every file with queries, templates too.** Kirby's `Db` connects with the `db` option of Kirby, so without it the error is about a connection that you never configured.
- Don't declare models without a namespace. `class User` can end with `Cannot redeclare class Kirby\Cms\User`.
- Don't use `page`, `pages`, `site` or `kirby` as keys of the data that a controller returns: they're Kirby's variables.
- Laravel's collections aren't Kirby's. `$products->filterBy()` or `$products->listed()` don't exist there, and a database row has values, not fields: `$product->name` is a string, without `->esc()` or `->kirbytext()`.

## What isn't available

| Feature                                          | What happens                               | Instead                                  |
|:-------------------------------------------------|:-------------------------------------------|:-----------------------------------------|
| Facades `Illuminate\Support\Facades\DB`, `Schema`, `Hash`... | `A facade root has not been set.` | `Beebmx\KirbyDb\DB` and `Schema`       |
| Artisan and the migrator                         | Not installed                              | [Creating tables](#creating-tables)      |
| `hashed` cast                                    | `A facade root has not been set.`          | `password_hash()` and `password_verify()` |
| `encrypted` casts                                | `Call to a member function encrypt() on null` | Encrypt the value yourself             |
| `$this->faker` in factories                      | Fails, Faker isn't installed or configured | `composer require --dev fakerphp/faker` and `Faker\Factory::create()` |
| `HasUuids`, `Str::uuid()`                        | `Class "Ramsey\Uuid\Uuid" not found`       | `composer require ramsey/uuid`           |
| `HasUlids`, `Str::ulid()`                        | `Class "Symfony\Component\Uid\Ulid" not found` | `composer require symfony/uid`       |
| `DB::afterCommit()`                              | `Transactions Manager has not been set.`   | Run the code after `DB::transaction()`   |
| `Schema::createDatabase()` with SQLite           | `A facade root has not been set.`          | `touch()`                                |
| `links()`, `render()` of a paginator             | `TypeError`                                | [Write the links](#pagination)           |
| Validation, `Auth`, queues, `request()`, `app()`, `now()`, `bcrypt()`, `dd()` | Not installed | Kirby's `V`, users and `get()`, `Illuminate\Support\Carbon::now()`, `dump()` |

Another package of the project can add some of these. `collect()`, `str()`, `tap()`, `Illuminate\Support\Carbon`, seeders (`Illuminate\Database\Seeder`) and factories without Faker do work.

## Security

- **SQL injection:** the Query Builder and Eloquent protect the *values*. They don't protect raw strings (`DB::raw()`, `whereRaw()`, `selectRaw()`, `orderByRaw()`), nor a column name that comes from the visitor. Use a list of allowed ones:

```php
$sort = in_array(get('sort'), ['name', 'price'], true) ? get('sort') : 'name';
$direction = get('direction') === 'desc' ? 'desc' : 'asc';

$products = Product::query()->orderBy($sort, $direction)->get();
```

- **Mass assignment:** use `$fillable`, not `$guarded = []`, in any model that receives data from a form. Leave out columns like `is_admin` or `user_id`, and pass only the fields that you validated, never all of `get()`.
- **Escape every value in templates.** Nothing in a row is escaped: `<?= esc($product->name) ?>`. `esc()` doesn't accept `null`, so use `esc($product->notes ?? '')`. For values in JavaScript, CSS or a URL, use the context: `esc($value, 'js')`.
- **Hide private columns** before returning a model as JSON, with `protected $hidden = ['password'];` or `get(['id', 'name'])`.
- **Keep the SQLite file out of the document root.** Without a public folder, a `storage` directory can be downloaded. Add the file to `.gitignore` too.
- Set `debug` to `false` in production. The messages of database errors include the query with its values.

## Performance

- **Load relationships with `with()`.** Without it, `$product->category` in a loop runs a query for each row (N+1). Use `withCount('products')` for totals.
- To find these problems, call `Beebmx\KirbyDb\Model::preventLazyLoading()` in development: they throw a `LazyLoadingViolationException`. To see the queries, use `DB::enableQueryLog()` and `DB::getQueryLog()`.
- Filter, sort and count in the database: `Product::where(...)->count()`, not `Product::all()->where(...)->count()`.
- For many rows, use `chunkById()` or `lazyById()` instead of `get()`, and `paginate()` in pages.
- Add an index to the columns in `where()`, `orderBy()` and joins. `foreignId()` alone doesn't create one, and `constrained()` only does in MySQL and MariaDB.
- Run the queries in the controller, not in snippets that are repeated.

## Common mistakes

- **`Cannot redeclare function e()`:** `KIRBY_HELPER_E` is missing, or it's after the autoloader. See [Setup](#setup).
- **`Class "Beebmx\KirbyDB\DB" not found`:** the namespace is `Beebmx\KirbyDb`, with a lowercase `b`.
- **`Database connection [mysql] not configured.`:** it's the default driver, so its name is `default`, or it isn't in `beebmx.db.drivers`. See [Other connections](#other-connections).
- **`The default database driver [...] is not configured.`:** `beebmx.db.default` isn't a key of `beebmx.db.drivers`.
- **`Database file at path [...] does not exist.`:** create the empty file, and check in the message that the path is the one you expect.
- **`no such table`, only in some places:** two different SQLite files, or a `:memory:` database, which is empty in every request.
- **`Access denied for user 'user'`, or a database called `database`:** a key is missing in your driver, and the example's value is used.
- **`could not find driver`:** the PHP extension is missing: `pdo_sqlite`, `pdo_mysql`, `pdo_pgsql` or `pdo_sqlsrv`. The command line can use another PHP than the web server.
- **`Call to a member function connection() on null`:** the model extends `Illuminate\Database\Eloquent\Model`.
- **`Add [name] to fillable property to allow mass assignment`:** add the column to `$fillable`.
- **A value isn't saved, without an error:** the column isn't in `$fillable`.
- **A wrong column in SQLite gives no results instead of an error:** SQLite can read an unknown quoted name as text. Check the spelling with `Schema::getColumnListing('products')`.
- **`Unexpected input` in a route:** it returns a model or a collection. Use `Kirby\Http\Response::json($products->toArray())`.
- **The page shows old data:** it's in Kirby's page cache. See [references/kirby.md](references/kirby.md#page-cache).
