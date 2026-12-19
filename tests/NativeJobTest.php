<?php

declare(strict_types=1);

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;
use VnrLabs\Beehive\PlatformHooksLaravel\HookManager;

require_once __DIR__.'/HookHostTestCase.php';

final class NativeJobTest extends HookHostTestCase
{
    public function test_hooks_dispatch_synchronously_without_database_or_queue_services(): void
    {
        $this->inHost(function (Application $app): void {
            // Laravel's own database provider resolves its manager at boot.
            foreach (['db', 'db.transactions', 'queue', Dispatcher::class] as $service) {
                $app->bind($service, static fn () => throw new LogicException('Unexpected service lookup: '.$service));
            }
            $dispatcher = $app->make(HookDispatcher::class);
            $manager = $app->make(HookManager::class);
            $calls = [];

            $manager->addAction('fixture.action', static function () use (&$calls): void {
                $calls[] = 'action';
            });
            $manager->addFilter('fixture.filter', static fn (int $value): int => $value + 1);

            $dispatcher->doAction('fixture.action');
            self::assertSame(['action'], $calls);
            self::assertSame(4, $dispatcher->applyFilters('fixture.filter', 3));
        });
    }

    public function test_a_handler_can_dispatch_a_package_owned_native_job(): void
    {
        $this->inHost(function (Application $app): void {
            $dispatcher = $app->make(HookDispatcher::class);
            $manager = $app->make(HookManager::class);
            $record = new NativeJobRecord;
            $app->instance(NativeJobRecord::class, $record);
            $app['config']->set('queue.connections.sync', ['driver' => 'sync']);
            $manager->addFilter('fixture.filter', static fn (int $value): int => $value + 1);
            $manager->addFilter('fixture.filter', static function (int $value) use ($app, $record): int {
                $record->calls[] = 'before job';
                $app->make(Dispatcher::class)->dispatchSync(new PackageOwnedNativeJob($value));

                return $value * 2;
            }, 20);
            $manager->addFilter('fixture.filter', static function (int $value) use ($record): int {
                $record->calls[] = 'after job';

                return $value - 1;
            }, 30);

            self::assertSame(7, $dispatcher->applyFilters('fixture.filter', 3));
            self::assertSame(['before job', 'job received 4', 'after job'], $record->calls);
            self::assertTrue($app->resolved('queue'));
        });
    }
}

final class PackageOwnedNativeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $value) {}

    public function handle(NativeJobRecord $record): void
    {
        $record->calls[] = 'job received '.$this->value;
    }
}

final class NativeJobRecord
{
    public array $calls = [];
}
