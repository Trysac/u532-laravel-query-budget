<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget;

/**
 * Event dispatched once for a request that went over its budget. It never carries bindings.
 */
final readonly class QueryBudgetExceeded
{
    /**
     * Creates the event.
     *
     * @param int $limit query count limit of the route
     * @param int $count queries run by the request
     * @param string $route route name, or its URI when it has no name
     * @param float $timeMs total query time in milliseconds
     * @param int|null $maxTimeMs time limit in milliseconds, if any
     * @param list<string> $reasons `count` and/or `time`
     * @param list<QueryGroup> $groups statements grouped by SQL, most repeated first
     */
    public function __construct(
        /** Query count limit. */
        public int $limit,
        /** Queries run. */
        public int $count,
        /** Route name or URI. */
        public string $route,
        /** Total query time in milliseconds. */
        public float $timeMs,
        /** Time limit in milliseconds. */
        public ?int $maxTimeMs,
        /** @var list<string> */
        public array $reasons,
        /** @var list<QueryGroup> */
        public array $groups,
    ) {}

    /**
     * Returns a one-line description of the overrun.
     */
    public function summary(): string
    {
        return sprintf(
            'Query budget exceeded on route "%s": %d queries (limit %d), %.1f ms',
            mb_substr($this->route, 0, 100),
            $this->count,
            $this->limit,
            $this->timeMs,
        );
    }
}
