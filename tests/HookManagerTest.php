<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Psr\Log\LoggerInterface;
use VnrLabs\Beehive\PlatformHookContracts\ActionHook;
use VnrLabs\Beehive\PlatformHookContracts\HookArguments;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;
use VnrLabs\Beehive\PlatformHooksLaravel\HookManager;

require_once __DIR__.'/HookHostTestCase.php';
require_once __DIR__.'/HookDebugLogTest.php';

final class HookManagerTest extends HookHostTestCase
{
    public function test_actions_run_with_one_tuple_and_keep_native_events_separate(): void
    {
        $this->inHost(function (Application $app): void {
            $manager = $app->make(HookManager::class);
            self::assertSame($manager, $app->make(HookDispatcher::class));
            self::assertSame($manager, $app->make(HookDispatcher::class));
            $observed = [];
            $handler = new class($observed) implements ActionHook
            {
                public function __construct(private array &$observed) {}

                public function priority(): int
                {
                    return 10;
                }

                public function handle(mixed ...$args): void
                {
                    $this->observed[] = ['tag', ...$args];
                }
            };
            $app->instance('fixture.action', $handler);
            $app->tag('fixture.action', 'hook.action:App.ready');
            $app['events']->listen('App.ready', static function () use (&$observed): void {
                $observed[] = ['event'];
            });
            $manager->addAction('App.ready', static function (HookContext $context, HookArguments $arguments) use (&$observed): void {
                $observed[] = ['callback', $context, $arguments];
            });

            $context = new HookContext('explicit', new DateTimeImmutable);
            $arguments = new HookArguments(['value' => 7]);
            self::assertNull($manager->doAction('App.ready', $arguments, $context));
            $app['events']->dispatch('App.ready');
            self::assertSame([['callback', $context, $arguments], ['tag', $context, $arguments], ['event']], $observed);
            $manager->doAction('App.ready', null, null);
            self::assertInstanceOf(HookContext::class, $observed[3][1]);
            self::assertSame([], $observed[3][2]->all());
            self::assertSame($observed[3][1], $observed[4][1]);
            self::assertSame($observed[3][2], $observed[4][2]);
            self::assertNull($manager->doAction('app.ready'));
            $original = new stdClass;
            self::assertSame($original, $manager->applyFilters('a', $original));

            $this->expectExceptionMessage('platform-hooks-laravel::errors.empty_name');
            $manager->doAction('');
        });
    }

    public function test_nested_dispatch_and_original_failures_survive_optional_logger_errors(): void
    {
        $this->inHost(function (Application $app): void {
            $manager = $app->make(HookManager::class);
            $manager->addFilter('nested', static fn (int $value): int => $value === 0 ? 0 : 1 + $manager->applyFilters('nested', $value - 1));
            $sink = new DebugLogFixture;
            $app->instance(LoggerInterface::class, $sink);
            self::assertSame(3, $manager->applyFilters('nested', 3));
            self::assertSame([], $sink->records);
            $app['config']->set('beehive-hooks.debug', true);
            self::assertSame(3, $manager->applyFilters('nested', 3));
            self::assertContains('Beehive hooks handler completed', array_column($sink->records, 1));

            $sink->fail = true;
            self::assertSame(3, $manager->applyFilters('nested', 3));
            $failure = new RuntimeException('private fixture');
            $later = false;
            $manager->addAction('fails', static fn () => null);
            $manager->addAction('fails', static fn () => throw $failure);
            $manager->addAction('fails', static function () use (&$later): void {
                $later = true;
            });
            try {
                $manager->doAction('fails');
                self::fail('Expected the handler failure.');
            } catch (RuntimeException $caught) {
                self::assertSame($failure, $caught);
            }
            self::assertFalse($later);
        });
    }
}
