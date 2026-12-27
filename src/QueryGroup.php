<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget;

/**
 * One group of statements that share the same SQL text, bindings removed.
 */
final readonly class QueryGroup
{
    /**
     * Creates a group.
     *
     * @param string $statement SQL with placeholders, never with bindings
     * @param int $count how many times the statement ran
     * @param bool $repeated whether the count reached the repeat threshold
     */
    public function __construct(
        /** SQL text with placeholders. */
        public string $statement,
        /** Number of runs. */
        public int $count,
        /** True when the count reached the repeat threshold. */
        public bool $repeated,
    ) {}
}
