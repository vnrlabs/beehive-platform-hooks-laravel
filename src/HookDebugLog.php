<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformHooksLaravel;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Psr\Log\LoggerInterface;
use Throwable;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;

/** @internal */
final readonly class HookDebugLog
{
    public function __construct(private Container $container, private Repository $config) {}

    /**
     * @return (Closure(string, object|null, int|null, Throwable|null): void)|null
     */
    public function begin(string $name, string $kind, HookContext $context, int $count): ?Closure
    {
        if ($this->config->get('beehive-hooks.debug', false) !== true) {
            return null;
        }

        $base = ['hook' => $name, 'kind' => $kind, 'operation_id' => $context->operationId, 'handler_count' => $count];
        if ($context->correlationId !== null) {
            $base['correlation_id'] = $context->correlationId->value;
        }

        $write = function (string $event, ?object $handler = null, ?int $priority = null, ?Throwable $failure = null) use ($base): void {
            try {
                $extra = $base;
                if ($handler !== null) {
                    $extra['handler'] = $handler instanceof Closure ? 'callback' : get_debug_type($handler);
                    $extra['priority'] = $priority;
                }
                if ($failure !== null) {
                    $extra['exception_type'] = get_debug_type($failure);
                }
                $this->container->make(LoggerInterface::class)->debug('Beehive hooks '.$event, $extra);
            } catch (Throwable) {
                // Optional diagnostics must not interfere with dispatch.
            }
        };
        $write('started');

        return $write;
    }
}
