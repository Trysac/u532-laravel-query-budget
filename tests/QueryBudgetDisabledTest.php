<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget\Tests;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\DB;
use Trysac\LaravelQueryBudget\QueryBudget;

/**
 * Tests that a disabled package registers no query listener.
 *
 * @internal
 */
final class QueryBudgetDisabledTest extends TestCase
{
    public function testNoQueryListenerIsRegisteredWhenDisabled(): void
    {
        $budget = app(QueryBudget::class);
        self::assertFalse($budget->isListening());
        DB::select('select 1');
        self::assertSame(0, $budget->count());
    }

    public function testRoutesWorkWithoutCounting(): void
    {
        $this->capture();
        $this->get('/four')->assertOk();
        self::assertSame([], $this->dispatched);
    }

    /**
     * @param \Illuminate\Foundation\Application $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->make(Repository::class)->set('query-budget.enabled', false);
    }
}
