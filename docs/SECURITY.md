# Security notes

## Threat model

`trysac/u532-laravel-query-budget` observes database queries inside a Laravel application. It performs no network I/O and no file writes of its own; it writes to the application log only in `log` mode.

Defended:

- **Bindings leaking**: query bindings are never stored in `QueryBudget`, never included in the `QueryBudgetExceeded` event, the log context, the `X-Query-Count` header or exception messages. Only the SQL text with placeholders is kept, whitespace-collapsed and truncated to 500 characters.
- **Invalid input**: middleware parameters must be non-negative integers of at most 9 digits; an invalid mode or configuration raises `InvalidQueryBudgetException`.
- **Unbounded memory**: at most 1000 distinct statements are kept; further distinct statements only increase the totals.

Not defended:

- SQL text itself is stored and logged (first 500 characters per statement, up to 10 statements in a log warning). If literal values are interpolated into SQL by the application instead of bound, they appear in the statement text and therefore in logs and events.
- Route names and URIs are included in the event and the log warning without redaction.
- Queries of queue workers and console commands are not measured, so their budgets are not enforced.
- The counter is per process; it does not coordinate across processes or servers.
- `throw` mode turns an overrun into an exception; the application must handle it, otherwise the request fails.

## Supply chain

Dependencies are the Laravel framework (runtime) and Orchestra Testbench (development only). Lock the dependencies with the committed `composer.lock` and audit them with `composer audit` before release.

## Reporting

To report a vulnerability, open a private security advisory on the GitHub repository.
