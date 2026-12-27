# Testing

## Running

```sh
php vendor/bin/phpunit   # PHPUnit tests, property tests included
php scripts/check.php    # every gate, as CI and the factory run it
```

## Test files

- `tests/QueryBudgetTest.php`: the counter (recording, grouping, reset, distinct-statement cap, statement normalization), `assertMax`, exception codes, event summary truncation, and the service provider integration (config, middleware alias, listener).
- `tests/EnforceQueryBudgetTest.php`: the middleware through the real framework: event dispatch with limit, count and route, no event at the limit, `throw`, `log` and `header` modes, statement grouping and repetition, bindings never exposed, per-request counter reset, time limit, default limit, invalid parameter and mode, disabled configuration.
- `tests/QueryBudgetDisabledTest.php`: with `enabled` set to `false`, no query listener is registered and routes run without counting.
- `tests/QueryBudgetPropertiesTest.php`: property test comparing the grouping with a naive count over 20 seeded random sequences.
- `tests/TestCase.php`: the Orchestra Testbench base class (in-memory SQLite, the service provider, test routes and an event capture helper).

## Policy

- Tests run through Orchestra Testbench on in-memory SQLite and do not use the network.
- Property tests use seeded `mt_srand` so every run checks the same cases.
- Tests assert returned values, exceptions and their messages, and dispatched events.

## Layout

Tests live in `tests/` in the namespace `Trysac\LaravelQueryBudget\Tests`, one `*Test.php` class per area.
