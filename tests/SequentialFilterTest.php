<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformHookContracts\FilterHook;
use VnrLabs\Beehive\PlatformHooksLaravel\HookManager;

require_once __DIR__.'/HookHostTestCase.php';

final class SequentialFilterTest extends HookHostTestCase
{
    public function test_native_tag_and_callback_receive_exact_preceding_results(): void
    {
        $this->inHost(function (Application $app): void {
            $manager = $app->make(HookManager::class);
            $received = [];
            $app->instance('fixture.price', new class($received) implements FilterHook
            {
                public function __construct(private array &$received) {}

                public function priority(): int
                {
                    return 10;
                }

                public function handle(mixed $value, mixed ...$args): float
                {
                    $this->received[] = $value;

                    return $value * 0.9;
                }
            });
            $app->tag('fixture.price', 'hook.filter:Price');
            $manager->addFilter('Price', static function (int $value) use (&$received): int {
                $received[] = $value;

                return $value - 100;
            });
            self::assertSame(810.0, $manager->applyFilters('Price', 1000));
            self::assertSame([1000, 900], $received);
            self::assertSame(1000, $manager->applyFilters('price', 1000));

            $manager->addFilter('nullable', static fn () => null);
            $manager->addFilter('nullable', static fn (mixed $value): array => [$value]);
            self::assertSame([null], $manager->applyFilters('nullable', 'initial'));

            $calls = [];
            $failure = new RuntimeException('original filter failure');
            $manager->addFilter('failure', static function ($value) use (&$calls): int {
                $calls[] = 'first';

                return $value + 1;
            });
            $manager->addFilter('failure', static function ($value) use (&$calls, $failure): never {
                $calls[] = $value;
                throw $failure;
            });
            $manager->addFilter('failure', static function () use (&$calls): void {
                $calls[] = 'late';
            });
            try {
                $manager->applyFilters('failure', 7);
                self::fail('Expected the original failure.');
            } catch (RuntimeException $caught) {
                self::assertSame($failure, $caught);
            }

            self::assertSame(['first', 8], $calls);
        });
    }
}
