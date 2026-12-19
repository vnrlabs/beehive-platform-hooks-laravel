<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformHooksLaravel;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use VnrLabs\Beehive\PlatformHookContracts\ActionHook;
use VnrLabs\Beehive\PlatformHookContracts\FilterHook;

/** @internal */
final readonly class TaggedHandlers
{
    public function __construct(private Container $container) {}

    /** @return iterable<ActionHook> */
    public function actions(string $name): iterable
    {
        return $this->resolve('hook.action:'.$name, ActionHook::class);
    }

    /** @return iterable<FilterHook> */
    public function filters(string $name): iterable
    {
        return $this->resolve('hook.filter:'.$name, FilterHook::class);
    }

    /** @template T of object
     * @param  class-string<T>  $type
     * @return iterable<T>
     */
    private function resolve(string $tag, string $type): iterable
    {
        foreach ($this->container->tagged($tag) as $handler) {
            if (! $handler instanceof $type) {
                throw new InvalidArgumentException('platform-hooks-laravel::errors.invalid_handler');
            }

            yield $handler;
        }
    }
}
