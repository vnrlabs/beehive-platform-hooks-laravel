<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformHooksLaravel;

use Illuminate\Support\ServiceProvider;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;

final class HookServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HookManager::class);
        $this->app->alias(HookManager::class, HookDispatcher::class);
        $this->mergeConfigFrom(__DIR__.'/../config/beehive-hooks.php', 'beehive-hooks');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'platform-hooks-laravel');
    }
}
