<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget\Tests;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Trysac\LaravelQueryBudget\EnforceQueryBudget;
use Trysac\LaravelQueryBudget\InvalidQueryBudgetException;
use Trysac\LaravelQueryBudget\QueryBudget;
use Trysac\LaravelQueryBudget\QueryBudgetExceeded;
use Trysac\LaravelQueryBudget\QueryBudgetExceededException;
use Trysac\LaravelQueryBudget\QueryBudgetException;
use Trysac\LaravelQueryBudget\QueryBudgetServiceProvider;

/**
 * Tests of the counter, the test helper and the service provider.
 *
 * @internal
 */
final class QueryBudgetTest extends TestCase
{
    public function testRecordsAndGroups(): void
    {
        $budget = new QueryBudget();
        for ($i = 0; $i < 4; ++$i) {
            $budget->record('select 1', 2.5);
        }
        $budget->record('select 2', 1.0);
        self::assertSame(5, $budget->count());
        self::assertSame(11.0, $budget->timeMs());
        $groups = $budget->groups(5);
        $first = $groups[0] ?? null;
        self::assertNotNull($first);
        self::assertSame('select 1', $first->statement);
        self::assertFalse($first->repeated);
        self::assertTrue($budget->mostRepeated(4)?->repeated);
        self::assertSame('select 1', $budget->mostRepeated()?->statement);
    }

    public function testResetAndEmptyState(): void
    {
        $budget = new QueryBudget();
        self::assertNull($budget->mostRepeated());
        $budget->record('select 1', 1.0);
        $budget->reset();
        self::assertSame(0, $budget->count());
        self::assertSame([], $budget->groups());
    }

    public function testDistinctStatementsAreCapped(): void
    {
        $budget = new QueryBudget(2);
        $budget->record('a', 1.0);
        $budget->record('b', 1.0);
        $budget->record('c', 1.0);
        $budget->record('a', 1.0);
        self::assertSame(4, $budget->count());
        self::assertCount(2, $budget->groups());
    }

    public function testRejectsAZeroGroupCap(): void
    {
        $this->expectException(InvalidQueryBudgetException::class);
        new QueryBudget(0);
    }

    public function testNormalizeCollapsesWhitespaceAndCapsLength(): void
    {
        self::assertSame('select * from x', QueryBudget::normalize("  select   *\n from\tx "));
        self::assertSame(QueryBudget::MAX_STATEMENT_LENGTH, strlen(QueryBudget::normalize(str_repeat('a', 900))));
    }

    public function testAssertMaxPassesAndReturnsTheResult(): void
    {
        $result = QueryBudget::assertMax(2, static function (): string {
            DB::select('select 1');
            DB::select('select 1');

            return 'done';
        });
        self::assertSame('done', $result);
    }

    #[TestDox('assertMax reports the most repeated statement')]
    public function testAssertMaxReportsTheMostRepeatedStatement(): void
    {
        try {
            QueryBudget::assertMax(2, static function (): void {
                DB::select('select 1');
                DB::select('select 2');
                DB::select('select 2');
            });
            self::fail('expected an exception');
        } catch (QueryBudgetExceededException $e) {
            self::assertStringContainsString('3 were run', $e->getMessage());
            self::assertStringContainsString('(2x): select 2', $e->getMessage());
        }
    }

    public function testAssertMaxStopsCountingAfterTheCallback(): void
    {
        app(QueryBudget::class)->reset();
        QueryBudget::assertMax(1, static function (): void {
            DB::select('select 1');
        });
        DB::select('select 1');
        DB::select('select 1');
        self::assertSame(3, app(QueryBudget::class)->count());
    }

    public function testAssertMaxRejectsNegativeMax(): void
    {
        $this->expectException(InvalidQueryBudgetException::class);
        QueryBudget::assertMax(-1, static fn(): null => null);
    }

    public function testExceptionCodes(): void
    {
        self::assertSame('invalid_query_budget', new InvalidQueryBudgetException('x')->errorCode());
        self::assertSame('query_budget_error', new QueryBudgetException('x')->errorCode());
    }

    public function testEventSummaryIsTruncated(): void
    {
        $event = new QueryBudgetExceeded(3, 4, str_repeat('r', 300), 1.0, null, ['count'], []);
        self::assertLessThan(200, strlen($event->summary()));
    }

    public function testServiceProviderIntegration(): void
    {
        self::assertSame(5, config('query-budget.repeat_threshold'));
        self::assertSame('log', config('query-budget.mode'));
        $paths = ServiceProvider::pathsToPublish(QueryBudgetServiceProvider::class, 'query-budget-config');
        self::assertCount(1, $paths);
        self::assertFileExists((string) array_key_first($paths));
        $middleware = app(Router::class)->getMiddleware();
        self::assertArrayHasKey('query-budget', $middleware);
        self::assertSame(EnforceQueryBudget::class, $middleware['query-budget']);

        $budget = app(QueryBudget::class);
        self::assertTrue($budget->isListening());
        $budget->listen(app(Dispatcher::class));
        $budget->reset();
        DB::select('select 1');
        DB::select('select 1');
        self::assertSame(2, $budget->count());
    }
}
