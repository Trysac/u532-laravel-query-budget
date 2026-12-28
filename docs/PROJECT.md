# Project record

## Objective

Sets a database query budget per Laravel request, detects repeated queries and reports or fails when a route goes over its limit.

## Scope

- In scope: counting the database queries of each Laravel request, grouping them by SQL with bindings removed, flagging repeated statements, and reporting an overrun through an event, a log warning, a response header or an exception; a test helper `QueryBudget::assertMax`.
- Out of scope: automatic query fixes, a web panel, and measuring queries in queue workers.

## Timeline

| Date | Event                                                 |
| ---- | ----------------------------------------------------- |
| 2026 | Repository created from the factory utility template. |

## Effort metrics

Measured values only; a value that has not been measured stays "pending measurement".

| Metric                  | Value               |
| ----------------------- | ------------------- |
| Tokens (input / output) | 113974 / 46372      |
| Hours (human)           | pending measurement |
| Cost (USD)              | 0.2921              |
