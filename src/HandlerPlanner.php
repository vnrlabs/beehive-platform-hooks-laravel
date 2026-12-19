<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformHooksLaravel;

use Closure;
use InvalidArgumentException;

/** @internal */
final class HandlerPlanner
{
    /** @var array<string, list<array{priority: int, handler: Closure}>> */
    private array $callbacks = [];

    public function __construct(private readonly TaggedHandlers $tagged) {}

    public function addAction(string $name, mixed $callback, int $priority = 10): void
    {
        $this->add('action', $name, $callback, $priority);
    }

    public function addFilter(string $name, mixed $callback, int $priority = 10): void
    {
        $this->add('filter', $name, $callback, $priority);
    }

    public function actions(string $name): array
    {
        return $this->ordered('action', $name);
    }

    public function filters(string $name): array
    {
        return $this->ordered('filter', $name);
    }

    private function add(string $kind, string $name, mixed $callback, int $priority): void
    {
        self::validateName($name);
        if (! is_callable($callback)) {
            throw new InvalidArgumentException('platform-hooks-laravel::errors.invalid_callback');
        }

        $this->callbacks[$kind.':'.$name][] = ['priority' => $priority, 'handler' => Closure::fromCallable($callback)];
    }

    private function ordered(string $kind, string $name): array
    {
        self::validateName($name);
        $plan = $this->callbacks[$kind.':'.$name] ?? [];
        $tagged = $kind === 'action' ? $this->tagged->actions($name) : $this->tagged->filters($name);
        foreach ($tagged as $handler) {
            $plan[] = ['priority' => $handler->priority(), 'handler' => $handler];
        }

        // PHP's stable sort preserves discovery order on ties.
        usort($plan, static fn (array $left, array $right): int => $left['priority'] <=> $right['priority']);

        return $plan;
    }

    public static function validateName(string $name): void
    {
        if ($name === '') {
            throw new InvalidArgumentException('platform-hooks-laravel::errors.empty_name');
        }
    }
}
