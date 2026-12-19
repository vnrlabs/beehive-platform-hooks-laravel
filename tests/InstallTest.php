<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Events\Dispatcher as LaravelDispatcher;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformHooksLaravel\HookServiceProvider;

require_once __DIR__.'/HookHostTestCase.php';

final class InstallTest extends HookHostTestCase
{
    public function test_clean_host_discovers_the_provider_and_keeps_native_events(): void
    {
        $packages = array_values(array_filter(InstalledVersions::getInstalledPackages(), static fn (string $package): bool => str_starts_with($package, 'vnrlabs/')));
        sort($packages);
        self::assertSame(['vnrlabs/platform-contracts', 'vnrlabs/platform-hook-contracts', 'vnrlabs/platform-hooks-laravel'], $packages);

        for ($boot = 0; $boot < 2; $boot++) {
            $this->inHost(function (Application $app): void {
                self::assertCount(1, $app->getProviders(HookServiceProvider::class));
                self::assertInstanceOf(LaravelDispatcher::class, $app->make(Dispatcher::class));

                $calls = [];
                $app['events']->listen('fixture.native', static function () use (&$calls): void {
                    $calls[] = 'native';
                });
                $app['events']->dispatch('fixture.native');
                self::assertSame(['native'], $calls);
            });
        }
    }
}
