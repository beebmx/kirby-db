<?php

use Kirby\Cms\App as Kirby;

@include_once __DIR__.'/vendor/autoload.php';

Kirby::plugin('beebmx/db', [
    'options' => require __DIR__.'/extensions/options.php',
]);
