<?php

use Kirby\Cms\App as Kirby;

beforeEach(function () {
    $this->kirby = KirbyInstance();
});

it('loads the configuration', function () {
    expect($this->kirby->option('beebmx.db.default'))->toBeNull()
        ->and($this->kirby->option('beebmx.db.drivers'))->toHaveKey('sqlite');
});

it('has driver configuration', function () {
    expect($this->kirby->option('beebmx.db.drivers.sqlite'))
        ->not->toBeNull()
        ->and($this->kirby->option('beebmx.db.drivers.sqlite.database'))
        ->toEqual(':memory:');
});

it('registers the plugin options when the options file was already loaded', function () {
    // DatabaseManager loads the example drivers when no default is set, even before Kirby loads the plugins
    require dirname(__DIR__, 2).'/extensions/options.php';

    // Kirby registers plugins once per process, so the current one is restored afterwards
    $swap = fn (?object $plugin): ?object => Closure::bind(static function () use ($plugin): ?object {
        $current = static::$plugins['beebmx/db'] ?? null;
        unset(static::$plugins['beebmx/db']);

        if ($plugin !== null) {
            static::$plugins['beebmx/db'] = $plugin;
        }

        return $current;
    }, null, Kirby::class)();

    $previous = $swap(null);

    try {
        require dirname(__DIR__, 2).'/index.php';

        $options = Kirby::plugin('beebmx/db')->extends()['options'];
    } finally {
        $swap($previous);
    }

    expect($options)->toBeArray()
        ->and($options['drivers'])->toHaveKeys(['sqlite', 'mysql', 'pgsql', 'sqlsrv']);
});
