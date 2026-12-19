<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformHookContracts\ActionHook;
use VnrLabs\Beehive\PlatformHooksLaravel\HandlerPlanner;

require_once __DIR__.'/HookHostTestCase.php';

final class HandlerPlannerTest extends HookHostTestCase
{
    public function test_callbacks_and_tags_are_ordered_stably_and_duplicates_are_retained(): void
    {
        $this->inHost(function (Application $app): void {
            foreach (['A' => 10, 'B' => 10, 'D' => 20] as $label => $priority) {
                $app->bind($label, static fn () => new readonly class($label, $priority) implements ActionHook
                {
                    public function __construct(public string $label, private int $rank) {}

                    public function priority(): int
                    {
                        return $this->rank;
                    }

                    public function handle(mixed ...$args): void {}
                });
                $app->tag($label, 'hook.action:mixed');
            }
            $planner = $app->make(HandlerPlanner::class);
            $first = static fn () => 'C1';
            $early = static fn () => 'C2';
            $planner->addAction('mixed', $first);
            $planner->addAction('mixed', $early, 5);
            $planner->addFilter('mixed', $early);

            $ordered = static fn (array $plan): array => array_map(
                static fn (array $item): string => $item['handler'] instanceof ActionHook ? $item['handler']->label : $item['handler'](),
                $plan,
            );
            self::assertSame(['C2', 'C1', 'A', 'B', 'D'], $ordered($planner->actions('mixed')));
            $planner->addAction('mixed', $first);
            self::assertSame(['C2', 'C1', 'C1', 'A', 'B', 'D'], $ordered($planner->actions('mixed')));
            self::assertSame(['C2'], $ordered($planner->filters('mixed')));
            self::assertSame([], $planner->actions('other'));

            $this->expectExceptionMessage('platform-hooks-laravel::errors.invalid_callback');
            $planner->addAction('mixed', new stdClass);
        });
    }
}
