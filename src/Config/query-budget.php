<?php

declare(strict_types=1);

return [
    // When false no query listener is registered and the middleware does nothing.
    'enabled' => filter_var(env('QUERY_BUDGET_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    // What happens when a request goes over budget: log, throw or header.
    'mode' => 'log',

    // Query count limit used when the middleware has no parameter.
    'default_limit' => 50,

    // Total query time limit in milliseconds (null: no time limit).
    'max_time_ms' => null,

    // A statement that ran at least this many times is marked as repeated.
    'repeat_threshold' => 5,
];
