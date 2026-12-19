<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use VnrLabs\Beehive\PlatformHookContracts\ActionHook;
use VnrLabs\Beehive\PlatformHookContracts\FilterHook;
use VnrLabs\Beehive\PlatformHookContracts\HookDispatcher;
use VnrLabs\Beehive\PlatformHooksLaravel\HookManager;

require_once __DIR__.'/HookHostTestCase.php';

final class HookInspectionTest extends HookHostTestCase
{
    public function test_inspection_returns_the_selected_execution_order_without_invoking_handlers(): void
    {
        $this->inHost(function (Application $app): void {
            $manager = $app->make(HookManager::class);
            $executed = [];
            $resolved = 0;
            $app->scoped(InspectionHandler::class, static function () use (&$resolved, &$executed): InspectionHandler {
                $resolved++;

                return new InspectionHandler($executed);
            });
            $app->tag(InspectionHandler::class, 'hook.action:selected');
            $filterHandler = new class($executed) implements FilterHook
            {
                public function __construct(private array &$executed) {}

                public function priority(): int
                {
                    return 10;
                }

                public function handle(mixed $value, mixed ...$args): string
                {
                    $this->executed[] = 'tagged filter';

                    return $value.' tagged';
                }
            };
            $app->instance('fixture.filter', $filterHandler);
            $app->tag('fixture.filter', 'hook.filter:selected');
            $app->bind('fixture.unrelated', static fn () => throw new LogicException('Unrelated tag was resolved.'));
            $app->tag('fixture.unrelated', ['hook.action:other', 'hook.filter:other']);
            $action = static function () use (&$executed): void {
                $executed[] = 'action callback';
            };
            $filter = static function (string $value) use (&$executed): string {
                $executed[] = 'filter callback';

                return $value.' callback';
            };
            $manager->addAction('selected', $action);
            $manager->addFilter('selected', $filter, 20);

            self::assertSame(0, $resolved);
            $actions = $manager->getActions('selected');
            $filters = $manager->getFilters('selected');
            self::assertSame(1, $resolved);
            $handler = $app->make(InspectionHandler::class);
            self::assertSame([$action, $handler], $actions);
            self::assertSame([$filterHandler, $filter], $filters);
            self::assertSame($actions, $manager->getActions('selected'));
            self::assertSame($filters, $manager->getFilters('selected'));
            self::assertSame([], $executed);

            $manager->doAction('selected');
            self::assertSame('input tagged callback', $manager->applyFilters('selected', 'input'));
            self::assertSame(['action callback', 'tagged action', 'tagged filter', 'filter callback'], $executed);
        });
    }

    public function test_inspection_is_local_and_handles_empty_and_invalid_plans(): void
    {
        self::assertFalse(method_exists(HookDispatcher::class, 'getActions'));
        self::assertFalse(method_exists(HookDispatcher::class, 'getFilters'));

        $this->inHost(function (Application $app): void {
            $manager = $app->make(HookManager::class);
            self::assertSame([], $manager->getActions('missing'));
            self::assertSame([], $manager->getFilters('missing'));

            $app->instance('fixture.invalid', new stdClass);
            $app->tag('fixture.invalid', 'hook.filter:invalid');

            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('platform-hooks-laravel::errors.invalid_handler');
            $manager->getFilters('invalid');
        });
    }
}

final class InspectionHandler implements ActionHook
{
    public function __construct(private array &$executed) {}

    public function priority(): int
    {
        return 10;
    }

    public function handle(mixed ...$args): void
    {
        $this->executed[] = 'tagged action';
    }
}
