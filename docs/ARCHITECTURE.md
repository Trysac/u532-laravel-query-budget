# Architecture

`laravel-query-budget` has four public parts.

- `QueryBudget`: a per-process counter. It records the SQL text and time of each `QueryExecuted` event, groups statements by normalized SQL (whitespace collapsed, 500 characters at most) and keeps at most 1000 distinct statements. Bindings are not part of its API. `QueryBudget::assertMax` measures a callback with its own counter.
- `EnforceQueryBudget`: the `query-budget:{limit},{maxTimeMs}` middleware. It resets the counter, runs the request, then compares count and time with the limits, dispatches one `QueryBudgetExceeded` event and applies the `mode` (`log`, `throw` or `header`).
- `QueryBudgetExceeded`: the event, with limit, count, route name or URI, time and statement groups.
- `QueryBudgetServiceProvider`: merges the configuration (kept in `src/Config/query-budget.php`, published with the tag `query-budget-config`), registers the middleware alias `query-budget` and registers the query listener only when `enabled` is true.

Errors derive from `QueryBudgetException`, which has a stable `errorCode()`.

The middleware resets the counter at the start of each request, so sequential requests in the same process do not share counts. Queue workers are not measured.
