<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformHooksLaravel;

use Closure;
use Throwable;
use VnrLabs\Beehive\PlatformHookContracts\ActionHook;
use VnrLabs\Beehive\PlatformHookContracts\FilterHook;
use VnrLabs\Beehive\PlatformHookContracts\HookArguments;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;

final readonly class HookManager implements HookDispatcher
{
    public function __construct(
        private HandlerPlanner $planner,
        private HookContextFactory $contexts,
        private HookDebugLog $debug,
    ) {}

    public function addAction(string $name, mixed $callback, int $priority = 10): void
    {
        $this->planner->addAction($name, $callback, $priority);
    }

    public function addFilter(string $name, mixed $callback, int $priority = 10): void
    {
        $this->planner->addFilter($name, $callback, $priority);
    }

    /** @return list<Closure|ActionHook> */
    public function getActions(string $name): array
    {
        return array_column($this->planner->actions($name), 'handler');
    }

    /** @return list<Closure|FilterHook> */
    public function getFilters(string $name): array
    {
        return array_column($this->planner->filters($name), 'handler');
    }

    public function doAction(string $name, ?HookArguments $arguments = null, ?HookContext $context = null): void
    {
        $this->dispatch('action', $name, null, $arguments, $context);
    }

    public function applyFilters(string $name, mixed $value, ?HookArguments $arguments = null, ?HookContext $context = null): mixed
    {
        return $this->dispatch('filter', $name, $value, $arguments, $context);
    }

    private function dispatch(string $kind, string $name, mixed $value, ?HookArguments $arguments, ?HookContext $context): mixed
    {
        HandlerPlanner::validateName($name);
        [$context, $arguments] = $this->contexts->normalize($arguments, $context);
        $action = $kind === 'action';
        $plan = $action ? $this->planner->actions($name) : $this->planner->filters($name);
        $trace = $this->debug->begin($name, $kind, $context, count($plan));

        foreach ($plan as ['handler' => $handler, 'priority' => $priority]) {
            $call = $handler instanceof Closure ? $handler : $handler->handle(...);
            $trace?->__invoke('handler started', $handler, $priority);
            try {
                if ($action) {
                    $call($context, $arguments);
                } else {
                    $value = $call($value, $context, $arguments);
                }
            } catch (Throwable $failure) {
                $trace?->__invoke('handler failed', $handler, $priority, $failure);
                $trace?->__invoke('failed', failure: $failure);
                throw $failure;
            }
            $trace?->__invoke('handler completed', $handler, $priority);
        }
        $trace?->__invoke('completed');

        return $value;
    }
}
