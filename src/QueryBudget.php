<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget;

use Illuminate\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;

/**
 * Counts the queries of a request and groups them by SQL text. Bindings are never stored.
 */
final class QueryBudget
{
    /** Maximum length of a stored statement. */
    public const MAX_STATEMENT_LENGTH = 500;

    private int $count = 0;
    private float $timeMs = 0.0;

    /** @var array<string, int> */
    private array $groups = [];
    private bool $listening = false;

    /**
     * Creates an empty counter.
     *
     * @param int $maxGroups maximum distinct statements kept; further ones only count in the totals
     *
     * @throws InvalidQueryBudgetException when maxGroups is below 1
     */
    public function __construct(private readonly int $maxGroups = 1000)
    {
        if ($maxGroups < 1) {
            throw new InvalidQueryBudgetException('maxGroups must be at least 1');
        }
    }

    /**
     * Collapses whitespace and caps the length of a SQL statement.
     *
     * @param string $sql the SQL text
     */
    public static function normalize(string $sql): string
    {
        $single = preg_replace('/\s+/', ' ', trim($sql));

        return mb_substr($single ?? $sql, 0, self::MAX_STATEMENT_LENGTH);
    }

    /**
     * Runs the callback and fails when it runs more than $max queries.
     *
     * @template T
     *
     * @param int $max maximum number of queries allowed
     * @param callable():T $callback the code to measure
     *
     * @return T the result of the callback
     *
     * @throws QueryBudgetExceededException when more than $max queries ran; the message has the count and the most repeated statement
     * @throws InvalidQueryBudgetException when $max is negative
     */
    public static function assertMax(int $max, callable $callback): mixed
    {
        if ($max < 0) {
            throw new InvalidQueryBudgetException('max must not be negative');
        }
        $budget = new self();
        $state = new \stdClass();
        $state->active = true;
        Container::getInstance()->make(Dispatcher::class)->listen(
            QueryExecuted::class,
            static function (QueryExecuted $query) use ($budget, $state): void {
                if (true === $state->active) {
                    $budget->record($query->sql, (float) $query->time);
                }
            },
        );

        try {
            $result = $callback();
        } finally {
            $state->active = false;
        }

        if ($budget->count() > $max) {
            $top = $budget->mostRepeated();
            throw new QueryBudgetExceededException(sprintf(
                'Expected at most %d queries, %d were run.%s',
                $max,
                $budget->count(),
                null === $top ? '' : sprintf(' Most repeated statement (%dx): %s', $top->count, mb_substr($top->statement, 0, 120)),
            ));
        }

        return $result;
    }

    /**
     * Registers the query listener once.
     *
     * @param Dispatcher $events the event dispatcher of the database connections
     */
    public function listen(Dispatcher $events): void
    {
        if ($this->listening) {
            return;
        }
        $this->listening = true;
        $events->listen(QueryExecuted::class, function (QueryExecuted $query): void {
            $this->record($query->sql, (float) $query->time);
        });
    }

    /**
     * Tells whether a query listener was registered.
     */
    public function isListening(): bool
    {
        return $this->listening;
    }

    /**
     * Starts counting again from zero.
     */
    public function reset(): void
    {
        $this->count = 0;
        $this->timeMs = 0.0;
        $this->groups = [];
    }

    /**
     * Records one query. The bindings are not accepted on purpose.
     *
     * @param string $sql the SQL text with placeholders
     * @param float $timeMs the query time in milliseconds
     */
    public function record(string $sql, float $timeMs): void
    {
        ++$this->count;
        $this->timeMs += $timeMs;
        $key = self::normalize($sql);
        if (isset($this->groups[$key]) || count($this->groups) < $this->maxGroups) {
            $this->groups[$key] = ($this->groups[$key] ?? 0) + 1;
        }
    }

    /**
     * Returns the number of queries recorded.
     */
    public function count(): int
    {
        return $this->count;
    }

    /**
     * Returns the total query time in milliseconds.
     */
    public function timeMs(): float
    {
        return $this->timeMs;
    }

    /**
     * Returns the statement groups, most repeated first.
     *
     * @param int $threshold a group with at least this count is marked as repeated
     *
     * @return list<QueryGroup>
     */
    public function groups(int $threshold = 5): array
    {
        $sorted = $this->groups;
        arsort($sorted);
        $out = [];
        foreach ($sorted as $statement => $n) {
            $out[] = new QueryGroup((string) $statement, $n, $n >= $threshold);
        }

        return $out;
    }

    /**
     * Returns the most repeated statement, or null when nothing was recorded.
     *
     * @param int $threshold repeat threshold used for the group mark
     */
    public function mostRepeated(int $threshold = 5): ?QueryGroup
    {
        return $this->groups($threshold)[0] ?? null;
    }
}
