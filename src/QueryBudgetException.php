<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget;

/**
 * Base class of every error of this library.
 */
class QueryBudgetException extends \RuntimeException
{
    /**
     * Creates the error.
     *
     * @param string $message short message, never containing bindings
     * @param string $errorCode stable machine-readable code
     */
    public function __construct(string $message, private readonly string $errorCode = 'query_budget_error', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Returns the stable machine-readable code of the error.
     */
    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
