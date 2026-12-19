<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use VnrLabs\Beehive\PlatformHookContracts\ActionHook;
use VnrLabs\Beehive\PlatformHooksLaravel\TaggedHandlers;

require_once __DIR__.'/HookHostTestCase.php';

final class TaggedHandlersTest extends HookHostTestCase
{
    public function test_selected_tags_are_lazy_resolved_and_follow_native_tag_order(): void
    {
        $this->inHost(function (Application $app): void {
            $app->register(FirstTaggedFixtureProvider::class);
            $app->register(SecondTaggedFixtureProvider::class);
            $app->scoped(TaggedFixtureDependency::class);
            $app->bind('unrelated', static fn () => throw new LogicException('Unrelated handler resolved.'));
            $app->tag('unrelated', 'hook.action:unrelated');
            $app->tag(FirstTaggedFixture::class, 'hook.action:selected');

            $resolver = $app->make(TaggedHandlers::class);
            $firstScope = iterator_to_array($resolver->actions('selected'));
            self::assertSame([FirstTaggedFixture::class, SecondTaggedFixture::class, FirstTaggedFixture::class], array_map(get_class(...), $firstScope));
            self::assertSame(
                array_map(get_class(...), iterator_to_array($app->tagged('hook.action:selected'))),
                array_map(get_class(...), $firstScope),
            );
            self::assertSame($firstScope[0]->dependency, $firstScope[1]->dependency);
            $app->forgetScopedInstances();
            $nextScope = iterator_to_array($resolver->actions('selected'));
            self::assertNotSame($firstScope[0]->dependency, $nextScope[0]->dependency);

            $app->tag(FirstTaggedFixture::class, 'hook.filter:invalid');
            $this->expectExceptionMessage('platform-hooks-laravel::errors.invalid_handler');
            iterator_to_array($resolver->filters('invalid'));
        });
    }
}

final class TaggedFixtureDependency {}

class FirstTaggedFixture implements ActionHook
{
    public function __construct(public TaggedFixtureDependency $dependency) {}

    public function priority(): int
    {
        return 10;
    }

    public function handle(mixed ...$args): void {}
}

final class SecondTaggedFixture extends FirstTaggedFixture {}

final class FirstTaggedFixtureProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(FirstTaggedFixture::class, 'hook.action:selected');
    }
}

final class SecondTaggedFixtureProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(SecondTaggedFixture::class, 'hook.action:selected');
    }
}
