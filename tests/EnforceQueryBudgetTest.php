<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget\Tests;

use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Trysac\LaravelQueryBudget\InvalidQueryBudgetException;
use Trysac\LaravelQueryBudget\QueryBudgetExceededException;

/**
 * Tests of the middleware through the real framework.
 *
 * @internal
 */
final class EnforceQueryBudgetTest extends TestCase
{
    public function testOverBudgetDispatchesOneEventWithLimitCountAndRoute(): void
    {
        $this->capture();
        config()->set('query-budget.mode', 'header');
        $this->get('/four')->assertOk();
        self::assertCount(1, $this->dispatched);
        self::assertSame(3, $this->dispatched[0]->limit);
        self::assertSame(4, $this->dispatched[0]->count);
        self::assertSame('four', $this->dispatched[0]->route);
        self::assertSame(['count'], $this->dispatched[0]->reasons);
    }

    #[TestDox('a route at the limit dispatches no event')]
    public function testARouteAtTheLimitDispatchesNoEvent(): void
    {
        $this->capture();
        config()->set('query-budget.mode', 'header');
        $this->get('/three')->assertOk()->assertHeader('X-Query-Count', '3');
        self::assertSame([], $this->dispatched);
    }

    public function testThrowModeFailsTheRequest(): void
    {
        config()->set('query-budget.mode', 'throw');
        $this->withoutExceptionHandling();
        $this->expectException(QueryBudgetExceededException::class);
        $this->expectExceptionMessage('four');
        $this->get('/four');
    }

    public function testThrowModeCarriesAStableCode(): void
    {
        config()->set('query-budget.mode', 'throw');
        $this->withoutExceptionHandling();
        try {
            $this->get('/four');
            self::fail('expected an exception');
        } catch (QueryBudgetExceededException $e) {
            self::assertSame('query_budget_exceeded', $e->errorCode());
        }
    }

    public function testLogModeWritesOneWarning(): void
    {
        config()->set('query-budget.mode', 'log');
        $calls = [];
        Log::shouldReceive('warning')->once()->withArgs(static function (string $message, array $context) use (&$calls): bool {
            $calls[] = [$message, $context];

            return true;
        });
        $this->get('/four')->assertOk();
        self::assertCount(1, $calls);
        $context = $calls[0][1];
        self::assertArrayHasKey('count', $context);
        self::assertArrayHasKey('limit', $context);
        self::assertSame(4, $context['count']);
        self::assertSame(3, $context['limit']);
    }

    public function testHeaderModeAddsTheQueryCount(): void
    {
        config()->set('query-budget.mode', 'header');
        $response = $this->get('/four')->assertHeader('X-Query-Count', '4');
        self::assertSame('X-Query-Count: 4', 'X-Query-Count: ' . $response->headers->get('X-Query-Count'));
    }

    public function testGroupsStatementsBySqlAndMarksRepeated(): void
    {
        $this->capture();
        config()->set('query-budget.mode', 'header');
        $this->get('/posts');
        self::assertCount(1, $this->dispatched);
        $groups = $this->dispatched[0]->groups;
        self::assertCount(1, $groups);
        self::assertSame('select * from "posts" where "user_id" = ?', $groups[0]->statement);
        self::assertSame(10, $groups[0]->count);
        self::assertTrue($groups[0]->repeated);
    }

    public function testBindingsAreNeverExposed(): void
    {
        $this->capture();
        config()->set('query-budget.mode', 'log');
        $logged = [];
        Log::shouldReceive('warning')->once()->withArgs(static function (string $message, array $context) use (&$logged): bool {
            $logged = [$message, $context];

            return true;
        });
        $this->get('/posts');
        config()->set('query-budget.mode', 'header');
        $response = $this->get('/posts');

        self::assertCount(2, $this->dispatched);
        self::assertStringNotContainsString('secret-value', json_encode($this->dispatched, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('secret-value', json_encode($logged, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('secret-value', json_encode($response->headers->all(), JSON_THROW_ON_ERROR));
    }

    #[TestDox('counters start again for each request')]
    public function testCountersStartAgainForEachRequest(): void
    {
        config()->set('query-budget.mode', 'header');
        $this->get('/three')->assertHeader('X-Query-Count', '3');
        $this->get('/three')->assertHeader('X-Query-Count', '3');
    }

    public function testTimeLimitDispatchesAnEvent(): void
    {
        $this->capture();
        config()->set('query-budget.mode', 'header');
        $this->get('/slow')->assertOk();
        self::assertCount(1, $this->dispatched);
        self::assertSame(['time'], $this->dispatched[0]->reasons);
        self::assertSame(120.0, $this->dispatched[0]->timeMs);
        self::assertSame(100, $this->dispatched[0]->maxTimeMs);
        self::assertSame(1, $this->dispatched[0]->count);
    }

    public function testTimeLimitComesFromTheConfigurationByDefault(): void
    {
        $this->capture();
        config()->set('query-budget.mode', 'header');
        $this->get('/slow-default');
        self::assertSame([], $this->dispatched);
        config()->set('query-budget.max_time_ms', 100);
        $this->get('/slow-default');
        self::assertCount(1, $this->dispatched);
    }

    public function testDefaultLimitComesFromTheConfiguration(): void
    {
        $this->capture();
        config()->set('query-budget.mode', 'header');
        config()->set('query-budget.default_limit', 1);
        $this->get('/default');
        self::assertCount(1, $this->dispatched);
        self::assertSame(1, $this->dispatched[0]->limit);
        self::assertSame('default', $this->dispatched[0]->route);
    }

    public function testInvalidParameterIsRejected(): void
    {
        $this->withoutExceptionHandling();
        $this->expectException(InvalidQueryBudgetException::class);
        $this->get('/bad');
    }

    public function testInvalidModeIsRejected(): void
    {
        config()->set('query-budget.mode', 'explode');
        $this->withoutExceptionHandling();
        $this->expectException(InvalidQueryBudgetException::class);
        $this->get('/four');
    }

    public function testNumericStringsFromTheEnvironmentAreApplied(): void
    {
        $this->capture();
        config()->set('query-budget.mode', 'header');
        config()->set('query-budget.max_time_ms', '100');
        config()->set('query-budget.default_limit', '1');
        $this->get('/slow-default')->assertOk();
        $this->get('/default')->assertOk();
        self::assertCount(2, $this->dispatched);
        self::assertSame(100, $this->dispatched[0]->maxTimeMs);
        self::assertSame(1, $this->dispatched[1]->limit);
    }

    #[DataProvider('invalidConfiguration')]
    public function testInvalidConfigurationIsRejected(string $key, mixed $value): void
    {
        config()->set('query-budget.' . $key, $value);
        $this->withoutExceptionHandling();
        $this->expectException(InvalidQueryBudgetException::class);
        $this->expectExceptionMessage('query-budget.' . $key);
        $this->get('/default');
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidConfiguration(): iterable
    {
        yield 'text limit' => ['default_limit', 'many'];
        yield 'missing limit' => ['default_limit', null];
        yield 'negative limit' => ['default_limit', -1];
        yield 'fractional time' => ['max_time_ms', 1.5];
        yield 'time too long' => ['max_time_ms', '1234567890'];
        yield 'text threshold' => ['repeat_threshold', 'often'];
    }

    public function testDisabledConfigurationPassesThrough(): void
    {
        $this->capture();
        config()->set('query-budget.enabled', false);
        $response = $this->get('/four');
        $response->assertOk();
        self::assertFalse($response->headers->has('X-Query-Count'));
        self::assertSame([], $this->dispatched);
    }
}
