<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget;

/**
 * Thrown when a budget parameter or the configuration is invalid.
 */
final class InvalidQueryBudgetException extends QueryBudgetException
{
    /**
     * Creates the error with the code `invalid_query_budget`.
     *
     * @param string $message description of the invalid setting
     */
    public function __construct(string $message)
    {
        parent::__construct($message, 'invalid_query_budget');
    }
}
