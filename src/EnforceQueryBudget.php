<?php

declare(strict_types=1);

namespace Trysac\LaravelQueryBudget;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `query-budget:{limit},{maxTimeMs}` that compares the queries of a request with a budget.
 */
final class EnforceQueryBudget
{
    /** Header added in `header` mode. */
    public const HEADER = 'X-Query-Count';

    /** Accepted values of the `mode` setting. */
    private const MODES = ['log', 'throw', 'header'];

    /**
     * Creates the middleware.
     *
     * @param QueryBudget $budget the request counters
     * @param Repository $config the configuration
     * @param Dispatcher $events the event dispatcher
     */
    public function __construct(
        private readonly QueryBudget $budget,
        private readonly Repository $config,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Handles the request and applies the budget to the response.
     *
     * @param \Closure(Request): Response $next the next layer
     * @param string ...$parameters optional count limit, then optional time limit in ms
     *
     * @throws InvalidQueryBudgetException for an invalid parameter or mode
     * @throws QueryBudgetExceededException in `throw` mode when the request is over budget
     */
    public function handle(Request $request, \Closure $next, string ...$parameters): Response
    {
        $enabled = $this->config->get('query-budget.enabled', true);
        if (false === $enabled) {
            return $next($request);
        }
        $mode = $this->config->get('query-budget.mode', 'log');
        if (!is_string($mode) || !in_array($mode, self::MODES, true)) {
            throw new InvalidQueryBudgetException('query-budget.mode must be log, throw or header');
        }
        $limit = isset($parameters[0]) ? $this->parse($parameters[0], 'limit') : $this->intConfig('default_limit', 50);
        $maxTime = isset($parameters[1]) ? $this->parse($parameters[1], 'time') : $this->nullableIntConfig('max_time_ms');

        $this->budget->reset();
        $response = $next($request);

        $count = $this->budget->count();
        $time = $this->budget->timeMs();
        if ('header' === $mode) {
            $response->headers->set(self::HEADER, (string) $count);
        }
        $reasons = [];
        if ($count > $limit) {
            $reasons[] = 'count';
        }
        if (null !== $maxTime && $time > $maxTime) {
            $reasons[] = 'time';
        }
        if ([] === $reasons) {
            return $response;
        }

        $groups = $this->budget->groups($this->intConfig('repeat_threshold', 5));
        $event = new QueryBudgetExceeded($limit, $count, $this->routeName($request), $time, $maxTime, $reasons, $groups);
        $this->events->dispatch($event);
        if ('throw' === $mode) {
            throw new QueryBudgetExceededException($event->summary());
        }
        if ('log' === $mode) {
            Log::warning($event->summary(), [
                'route' => $event->route,
                'limit' => $limit,
                'count' => $count,
                'time_ms' => $time,
                'reasons' => $reasons,
                'statements' => array_map(
                    static fn(QueryGroup $g): array => ['statement' => $g->statement, 'count' => $g->count, 'repeated' => $g->repeated],
                    array_slice($groups, 0, 10),
                ),
            ]);
        }

        return $response;
    }

    private function parse(string $value, string $label): int
    {
        if (!ctype_digit($value) || strlen($value) > 9) {
            throw new InvalidQueryBudgetException(sprintf('The query-budget %s parameter must be a non-negative integer', $label));
        }

        return (int) $value;
    }

    private function intConfig(string $key, int $default): int
    {
        $value = $this->config->get('query-budget.' . $key, $default);

        return is_int($value) ? $value : $default;
    }

    private function nullableIntConfig(string $key): ?int
    {
        $value = $this->config->get('query-budget.' . $key);

        return is_int($value) ? $value : null;
    }

    private function routeName(Request $request): string
    {
        $route = $request->route();
        if ($route instanceof Route) {
            return $route->getName() ?? $route->uri();
        }

        return $request->path();
    }
}
