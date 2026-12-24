# Configuration

| Option              | Default                | Description                                      |
|:--------------------|:-----------------------|:-------------------------------------------------|
| `beebmx.db.default` | `null`                 | Name of the default driver, a key of `drivers`   |
| `beebmx.db.drivers` | The examples below     | Array of connections. The key is the name        |

`driver` is the type of database (`sqlite`, `mysql`, `mariadb`, `pgsql`, `sqlsrv`), and the key of the array is only a name. A project can have `shop` and `reports`, both with `'driver' => 'mysql'`.

The options are read once, with the first query of the request. Changing them later has no effect.

## How the drivers are merged

Kirby merges your drivers with these examples, key by key:

| Key           | `sqlite`                           | `mysql`              | `pgsql`     | `sqlsrv`    |
|:--------------|:-----------------------------------|:---------------------|:------------|:------------|
| `driver`      | `sqlite`                           | `mysql`              | `pgsql`     | `sqlsrv`    |
| `host`        |                                    | `127.0.0.1`          | `127.0.0.1` | `localhost` |
| `port`        |                                    | `3306`               | `5432`      | `1433`      |
| `database`    | `storage/database/database.sqlite` | `database`           | `database`  | `database`  |
| `username`    |                                    | `user`               | `user`      | `user`      |
| `password`    |                                    | `''`                 | `''`        | `''`        |
| `prefix`      | `''`                               | `''`                 | `''`        | `''`        |
| `charset`     |                                    | `utf8mb4`            | `utf8`      | `utf8`      |
| `collation`   |                                    | `utf8mb4_unicode_ci` |             |             |
| `unix_socket` |                                    | `''`                 |             |             |
| `strict`      |                                    | `true`               |             |             |
| `engine`      |                                    | `null`               |             |             |
| `schema`      |                                    |                      | `public`    |             |
| `sslmode`     |                                    |                      | `prefer`    |             |

- The four are always in `option('beebmx.db.drivers')`, even if you only set one. They don't connect to anything until they're used.
- **Only the drivers with these four names are merged.** With another name (`shop`, `mariadb`), write all the keys, including `driver`. Without `driver`, the error is `Undefined array key "driver"`.
- A file for a host, like `config.example.com.php`, is merged with `config.php` in the same way.

## The default driver

If `beebmx.db.default` isn't set:

1. The first driver that isn't identical to its example is used. The order is `sqlite`, `mysql`, `pgsql`, `sqlsrv`, and then the others.
2. If they're all identical, `sqlite` is used.

So a config with `mysql` and `sqlite` uses `sqlite`, even if `mysql` is written first, and a `mysql` driver with exactly the example's values uses `sqlite` too. Set the option to avoid both.

If the option has a name that isn't in `drivers`, the first query throws an `InvalidArgumentException`.

## SQLite

```php
'beebmx.db.default' => 'sqlite',
'beebmx.db.drivers' => [
    'sqlite' => [
        'driver' => 'sqlite',
        'database' => 'storage/database.sqlite',
        'foreign_key_constraints' => true,
    ],
],
```

- **A relative path** starts at Kirby's `base` root. That root only exists if the project defines it in `index.php` (`new Kirby(['roots' => ['base' => ...]])`); without it, the path starts at `index`, where `index.php` is. With a public folder and no `base` root, the file would be public: define `base`, or use an absolute path.
- Absolute paths, `:memory:` and `file:` URIs aren't changed.
- **The file must exist**, even empty. Create it once with `touch storage/database.sqlite`. The web server needs to write in the file **and in its directory**.
- **Foreign keys aren't checked by default.** Set `foreign_key_constraints` to `true`, or `constrained()` and `cascadeOnDelete()` do nothing.
- With many writes at once (`database is locked`), add `'busy_timeout' => 5000` and `'journal_mode' => 'wal'`. They need `illuminate/database` 11 or higher.

## MySQL and MariaDB

- `mariadb` is a driver since `illuminate/database` 11. It isn't in the examples, so write all the keys. In version 10, use `mysql`.
- With `unix_socket`, `host` and `port` aren't used.
- Pass PDO options, like a certificate, in `'options' => [...]`.

## PostgreSQL

- `schema` is the schema where the tables are. `search_path` is Laravel's name for the same, and wins if both are set.
- Set `sslmode` to `require` or `verify-full` if the server is in another network.

## SQL Server

`'encrypt' => 'yes'` and `'trust_server_certificate' => true` are the keys for encrypted connections. Only trust the certificate without checking it in development.

## URL

Any driver accepts a `url`, and its parts replace the other keys:

```php
'shop' => [
    'driver' => 'mysql',
    'url' => getenv('DATABASE_URL'),   // mysql://user:password@host:3306/shop
],
```

## Several connections

```php
'beebmx.db.default' => 'shop',
'beebmx.db.drivers' => [
    'shop' => ['driver' => 'mysql', /* ... */],
    'reports' => ['driver' => 'pgsql', /* ... */],
],
```

```php
DB::table('orders')->get();                          // shop
DB::connection('reports')->table('visits')->get();   // reports
DB::schema('reports')->hasTable('visits');
Order::on('reports')->get();
```

`DB::connection('shop')` fails, because the default driver is registered as `default`. `DB::connection()` and `DB::connection('default')` return it. If you change `beebmx.db.default`, search the project for `connection(`, `$connection`, `on(` and `schema(`: the name of the new default stops working, and the old one starts to.

A transaction only covers its own connection.
