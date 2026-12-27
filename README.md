# laravel-query-budget

Sets a database query budget per Laravel request, detects repeated queries and reports or fails when a route goes over its limit.

A page that made 8 queries makes 200 after a small change, and nobody sees it until production is slow. This package counts the queries of each request to a route that uses its middleware, compares them with the budget of the route and says which statement repeats.

## Install

The package is not published on Packagist yet; install it from the repository:

```bash
composer config repositories.query-budget vcs https://github.com/Trysac/u532-laravel-query-budget
composer require trysac/u532-laravel-query-budget:dev-main
```

The service provider `Trysac\LaravelQueryBudget\QueryBudgetServiceProvider` is discovered automatically by Laravel from `extra.laravel.providers` in `composer.json`; no manual registration is needed. Publish the configuration with `php artisan vendor:publish --tag=query-budget-config`.

Requires PHP 8.4 or later and Laravel 13.

## Usage

```php
Route::get('/posts', PostController::class)->middleware('query-budget:20')->name('posts');
Route::get('/report', ReportController::class)->middleware('query-budget:50,200'); // 50 queries, 200 ms

// In a test:
QueryBudget::assertMax(2, fn () => $this->get('/posts'));
```

## Public API

- Middleware `query-budget:{limit},{maxTimeMs}`, class `Trysac\LaravelQueryBudget\EnforceQueryBudget`. Both parameters are optional non-negative integers; the count limit defaults to `default_limit` and the time limit to `max_time_ms`.
- `QueryBudget::assertMax(int $max, callable $callback)` runs the callback and throws `QueryBudgetExceededException` when it runs more than `$max` queries.
- `QueryBudgetExceeded` event: `limit`, `count`, `route`, `timeMs`, `maxTimeMs`, `reasons`, `groups`.
- `QueryGroup`: `statement`, `count`, `repeated`.

Configuration (`config/query-budget.php`):

| Key | Default | Meaning |
|---|---|---|
| `enabled` | `true` | When `false` no query listener is registered and the middleware does nothing. |
| `mode` | `log` | `log` writes one warning, `throw` raises `QueryBudgetExceededException`, `header` adds `X-Query-Count` to the response. |
| `default_limit` | `50` | Count limit when the middleware has no parameter. |
| `max_time_ms` | `null` | Total query time limit in milliseconds; `null` means no time limit. |
| `repeat_threshold` | `5` | A statement run at least this many times is marked as repeated. |

`default_limit`, `max_time_ms` and `repeat_threshold` take a non-negative integer or a string of digits, as `env()` returns. Any other value throws `InvalidQueryBudgetException` on the next measured request.

A request over its count or time limit dispatches one `QueryBudgetExceeded` event. Statements are grouped by their SQL with placeholders; bindings are never stored, logged, dispatched or sent in a header. At most 1000 distinct statements are kept, and each is stored up to 500 characters.

Errors derive from `QueryBudgetException` and expose `errorCode()`: `invalid_query_budget` (`InvalidQueryBudgetException`, invalid parameter, mode or configuration) and `query_budget_exceeded` (`QueryBudgetExceededException`).

Queue workers are not measured. Automatic query fixes and a web panel are not provided.

## Security

See [docs/SECURITY.md](docs/SECURITY.md) for the threat model and its limits.

## How to verify

```bash
composer install
php vendor/bin/phpunit
php scripts/check.php
```

The tests run the real framework through Orchestra Testbench on in-memory SQLite with Laravel 13. MySQL and PostgreSQL were not tested.

## License

MIT
