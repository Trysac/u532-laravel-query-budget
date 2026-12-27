# Count queries with a request-scoped counter fed by the QueryExecuted event

Status: accepted (generated, pending human review)

## Context

The package must count the queries of each request, group them by SQL, and report without ever exposing bindings. Laravel offers DB::listen and the QueryExecuted event, but listeners cannot be removed once registered.

## Decision

A singleton QueryBudget records only the SQL text and time of each QueryExecuted event, so bindings never enter the data model. The service provider registers the listener only when `enabled` is true. The middleware resets the counter at the start of each request and evaluates the budget after the response is built. QueryBudget::assertMax uses a separate counter with an active flag, because a listener cannot be removed.

## Consequences

Bindings cannot leak because they are never stored. Disabling the package costs nothing at runtime. Requests in the same process do not share counts. Queue workers are not measured, and each assertMax call leaves one inactive closure registered on the dispatcher.
