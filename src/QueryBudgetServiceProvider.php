<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the configuration, the `query-budget` middleware alias and the query listener.
 */
final class QueryBudgetServiceProvider extends ServiceProvider
{
    /**
     * Merges the configuration and binds the request counters.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/Config/query-budget.php', 'query-budget');
        $this->app->singleton(QueryBudget::class, static fn(): QueryBudget => new QueryBudget());
    }

    /**
     * Publishes the configuration, adds the middleware alias and listens to queries when enabled.
     */
    public function boot(): void
    {
        $this->publishes(
            [__DIR__ . '/Config/query-budget.php' => $this->app->configPath('query-budget.php')],
            'query-budget-config',
        );
        $this->app->make(Router::class)->aliasMiddleware('query-budget', EnforceQueryBudget::class);

        $enabled = $this->app->make(Repository::class)->get('query-budget.enabled', true);
        if (false !== $enabled) {
            $this->app->make(QueryBudget::class)->listen($this->app->make(Dispatcher::class));
        }
    }
}
