<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget;

/**
 * Thrown in `throw` mode, and by QueryBudget::assertMax, when a budget is exceeded.
 */
final class QueryBudgetExceededException extends QueryBudgetException
{
    /**
     * Creates the error with the code `query_budget_exceeded`.
     *
     * @param string $message description of the overrun
     */
    public function __construct(string $message)
    {
        parent::__construct($message, 'query_budget_exceeded');
    }
}
