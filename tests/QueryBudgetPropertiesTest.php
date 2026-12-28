<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trysac\LaravelQueryBudget\QueryBudget;

/**
 * Property tests: the grouping equals a naive count over seeded random sequences.
 *
 * @internal
 */
final class QueryBudgetPropertiesTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function seeds(): iterable
    {
        for ($seed = 1; $seed <= 20; ++$seed) {
            yield 'seed ' . $seed => [$seed];
        }
    }

    #[DataProvider('seeds')]
    public function testGroupingMatchesANaiveCount(int $seed): void
    {
        mt_srand($seed);
        $pool = ['select 1', 'select * from "a" where "id" = ?', 'update "b" set "x" = ?', 'select 2'];
        $naive = [];
        $budget = new QueryBudget();
        $n = mt_rand(0, 60);
        for ($i = 0; $i < $n; ++$i) {
            $statement = $pool[mt_rand(0, 3)];
            $naive[$statement] = ($naive[$statement] ?? 0) + 1;
            $budget->record($statement, 1.0);
        }

        $actual = [];
        $previous = PHP_INT_MAX;
        foreach ($budget->groups(5) as $group) {
            $actual[$group->statement] = $group->count;
            self::assertLessThanOrEqual($previous, $group->count);
            $previous = $group->count;
            self::assertSame($group->count >= 5, $group->repeated);
        }
        ksort($naive);
        ksort($actual);
        self::assertSame($naive, $actual);
        self::assertSame($n, $budget->count());
        self::assertEqualsWithDelta((float) $n, $budget->timeMs(), 0.001);
    }
}
