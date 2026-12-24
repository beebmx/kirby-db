# Using the database in Kirby

## Controllers and templates

Query in the controller, and leave only the output in the template:

```php
<?php
// site/controllers/product.php

use App\Models\Product;

return function ($page) {
    return [
        'related' => Product::query()
            ->active()
            ->with('category')
            ->where('slug', '!=', $page->slug())
            ->limit(4)
            ->get(),
    ];
};
```

```php
<?php // site/templates/product.php ?>
<?php foreach ($related as $product): ?>
  <li><?= esc($product->name) ?> (<?= esc($product->category->name) ?>)</li>
<?php endforeach ?>
```

- Page fields and content are Kirby fields; database rows are plain values. For Markdown in a column, use `kirbytext($product->description)`, only if you trust who writes it.
- Dates with a cast are `Carbon` objects: `$product->published_at?->format('d/m/Y')`. `created_at` and `updated_at` already are.
- `$products->isEmpty()` and `$products->isNotEmpty()` work, as in Kirby.

## Routes

```php
use App\Models\Product;
use Kirby\Http\Response;

return [
    'routes' => [
        [
            'pattern' => 'products.json',
            'action' => fn () => Response::json(
                Product::query()->active()->get(['id', 'name', 'price'])->toArray()
            ),
        ],
    ],
];
```

- Returning a model or a collection throws `Unexpected input`. Convert it with `toArray()`.
- Returning an array directly works, but an **empty** one is a 404 in Kirby. `Response::json()` returns `[]`.
- `findOrFail()` throws a `ModelNotFoundException`, which Kirby shows as a 500 error. For a 404, use `first()` and check the result:

```php
'pattern' => 'products/(:any)/stock',
'action' => function (string $slug) {
    $product = Product::where('slug', $slug)->first();

    if ($product === null) {
        return Response::json(['message' => 'Not found'], 404);
    }

    return Response::json(['stock' => $product->stock]);
},
```

## Forms

Laravel's validation isn't installed. Use Kirby's `csrf()` and `invalid()`:

```php
<?php
// site/controllers/contact.php

use App\Models\Message;

return function ($page, $kirby) {
    $errors = [];

    if ($kirby->request()->is('POST')) {
        $data = [
            'email' => trim((string) get('email')),
            'body' => trim((string) get('body')),
        ];

        if (csrf(get('csrf')) !== true) {
            $errors['csrf'] = 'The form expired, please send it again';
        } else {
            $errors = invalid($data, [
                'email' => ['required', 'email'],
                'body' => ['required', 'maxLength' => 2000],
            ], [
                'email' => 'Enter a valid email',
                'body' => 'Enter a message of up to 2000 characters',
            ]);
        }

        if ($errors === []) {
            Message::create($data);

            go($page->url().'?sent=1');
        }
    }

    return ['errors' => $errors];
};
```

The form needs `<input type="hidden" name="csrf" value="<?= csrf() ?>">`.

For columns that can't be repeated, a check before saving isn't enough: add `unique()` to the column and catch `Illuminate\Database\UniqueConstraintViolationException`.

## Virtual pages

A page model can turn rows into Kirby pages, each with its URL and template:

```php
<?php
// site/models/catalog.php

use App\Models\Product;
use Kirby\Cms\Page;
use Kirby\Cms\Pages;

class CatalogPage extends Page
{
    public function children(): Pages
    {
        return $this->children ??= Pages::factory(
            Product::query()->active()->get()->map(fn (Product $product) => [
                'slug' => $product->slug,
                'num' => 0,
                'template' => 'product',
                'model' => 'product',
                'content' => [
                    'title' => $product->name,
                    'price' => $product->price,
                    'uuid' => 'product-'.$product->id,
                ],
            ])->all(),
            $this
        );
    }
}
```

- `->all()` is needed: `Pages::factory()` expects an array.
- `$this->children ??=` avoids repeating the query.
- `num` makes the page listed. Without it, it's unlisted.
- The content is now Kirby fields: in the template, `$page->title()->esc()` and `$page->price()->toInt()`.
- `uuid` must be the same in every request, so take it from the `id`.
- **All the rows are loaded** for each visit to the page or to any of its children, and by `$site->index()`. With thousands of rows, use a route that finds one row and returns `Page::factory([...])`, and paginate the list with `paginate()`.
- Treat them as read-only: a change in the Panel isn't saved to the database. Kirby's guide [Content from a database](https://getkirby.com/docs/guide/virtual-content/content-from-database) has more examples, but with Kirby's own `Db`: replace those calls with `Beebmx\KirbyDb\DB`.

Name the Eloquent model and the page model differently, or import with an alias: `use App\Models\Product as ProductRecord;`.

## Page cache

With `'cache' => ['pages' => true]`, Kirby saves the HTML of the page, and a change in the database doesn't clear it. Requests with a query (`?page=2`) are never cached. Either don't cache the pages that use the database:

```php
'cache' => [
    'pages' => [
        'active' => true,
        'ignore' => fn ($page) => $page->intendedTemplate()->name() === 'catalog',
    ],
],
```

or clear the cache when a model changes:

```php
// In the Eloquent model
protected static function booted(): void
{
    static::saved(fn () => kirby()->cache('pages')->flush());
    static::deleted(fn () => kirby()->cache('pages')->flush());
}
```

## Dates and time zones

`created_at` and `updated_at` are saved in PHP's time zone (`date_default_timezone_get()`). If the web server and the command line have different ones, the dates won't match. Set it in one place, for both.
