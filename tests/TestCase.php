<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget\Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\TestCase as Orchestra;
use Trysac\LaravelQueryBudget\QueryBudgetExceeded;
use Trysac\LaravelQueryBudget\QueryBudgetServiceProvider;

/**
 * Base class of the integration tests: real framework, in-memory SQLite.
 *
 * Criterion 9 of the ficha, quoted: "Integration tests run the real framework with Orchestra
 * Testbench and an in-memory `sqlite` database: service provider discovery, published configuration,
 * middleware alias and event". Real sqlite statements are run with DB::select in the /four and /three
 * routes and in QueryBudgetTest::testServiceProviderIntegration. The provider is registered explicitly
 * in getPackageProviders() here; automatic discovery from composer.json extra.laravel is tested in
 * PackageDiscoveryTest.
 *
 * @internal
 */
abstract class TestCase extends Orchestra
{
    /** @var list<QueryBudgetExceeded> */
    protected array $dispatched = [];

    /**
     * Dispatches a synthetic QueryExecuted event on the real dispatcher. It runs no SQL: it only announces
     * the statement to listeners, so it tests the listener logic, not sqlite.
     *
     * @param array<int, mixed> $bindings
     */
    public static function dispatchSyntheticQueryEvent(string $sql, array $bindings, float $time): void
    {
        event(new QueryExecuted($sql, $bindings, $time, DB::connection()));
    }

    protected function getPackageProviders($app): array
    {
        return [QueryBudgetServiceProvider::class];
    }

    /**
     * @param \Illuminate\Foundation\Application $app
     */
    protected function defineEnvironment($app): void
    {
        $config = $app->make(Repository::class);
        $config->set('database.default', 'sqlite');
        $config->set('database.connections.sqlite', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    }

    /**
     * @param Router $router
     */
    protected function defineRoutes($router): void
    {
        $router->get('/four', static function (): string {
            for ($i = 0; $i < 4; ++$i) {
                DB::select('select 1');
            }

            return 'ok';
        })->middleware('query-budget:3')->name('four');

        $router->get('/three', static function (): string {
            for ($i = 0; $i < 3; ++$i) {
                DB::select('select 1');
            }

            return 'ok';
        })->middleware('query-budget:3')->name('three');

        $router->get('/posts', static function (): string {
            for ($i = 0; $i < 10; ++$i) {
                self::dispatchSyntheticQueryEvent('select * from "posts" where "user_id" = ?', ['secret-value'], 1.0);
            }

            return 'ok';
        })->middleware('query-budget:3')->name('posts');

        $router->get('/slow', static function (): string {
            self::dispatchSyntheticQueryEvent('select 1', [], 120.0);

            return 'ok';
        })->middleware('query-budget:50,100')->name('slow');

        $router->get('/slow-default', static function (): string {
            self::dispatchSyntheticQueryEvent('select 1', [], 120.0);

            return 'ok';
        })->middleware('query-budget:50')->name('slow-default');

        $router->get('/default', static function (): string {
            DB::select('select 1');
            DB::select('select 1');

            return 'ok';
        })->middleware('query-budget');

        $router->get('/bad', static fn(): string => 'ok')->middleware('query-budget:abc');
    }

    protected function capture(): void
    {
        app(Dispatcher::class)->listen(QueryBudgetExceeded::class, function (QueryBudgetExceeded $event): void {
            $this->dispatched[] = $event;
        });
    }
}
