<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Log\Context\Repository;
use VnrLabs\Beehive\PlatformContracts\ActorReference;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;
use VnrLabs\Beehive\PlatformContracts\PrincipalUser;
use VnrLabs\Beehive\PlatformContracts\RequestContext;
use VnrLabs\Beehive\PlatformContracts\RequestId;
use VnrLabs\Beehive\PlatformHookContracts\HookArguments;
use VnrLabs\Beehive\PlatformHooksLaravel\HookContextFactory;

require_once __DIR__.'/HookHostTestCase.php';

final class HookContextFactoryTest extends HookHostTestCase
{
    public function test_defaults_overrides_and_explicit_null_follow_the_current_scope(): void
    {
        $this->inHost(function (Application $app): void {
            $factory = $app->make(HookContextFactory::class);
            [$initial, $empty] = $factory->normalize(null, null);
            self::assertNotSame('', $initial->operationId);
            self::assertSame('UTC', $initial->occurredAt->getTimezone()->getName());
            self::assertNull($initial->requestId);
            self::assertNull($initial->correlationId);
            self::assertNull($initial->actor);
            self::assertNull($initial->tenantId);
            self::assertSame([], $empty->all());
            self::assertNotSame($initial->operationId, $factory->create()->operationId);

            $app->make(Repository::class)->add(['operation_id' => 'op-host', 'tenant_id' => 'tenant-host']);
            $app->scoped(RequestContext::class, static fn () => new class implements RequestContext
            {
                public function requestId(): RequestId
                {
                    return new RequestId('request-host');
                }

                public function correlationId(): CorrelationId
                {
                    return new CorrelationId('correlation-host');
                }
            });
            $app->instance(PrincipalContext::class, new class implements PrincipalContext
            {
                public function principal(): PrincipalUser
                {
                    return new PrincipalUser(new ActorReference('user', '7'), 'session', 'local', '7');
                }
            });

            $value = 'draft';
            $snapshot = $factory->create([
                'requestId' => null,
                'locale' => null,
                'metadata' => ['example.attributes' => ['state' => &$value]],
            ]);
            $value = 'changed';
            self::assertSame('op-host', $snapshot->operationId);
            self::assertNull($snapshot->requestId);
            self::assertSame('correlation-host', $snapshot->correlationId->value);
            self::assertSame('7', $snapshot->actor->id);
            self::assertSame('tenant-host', $snapshot->tenantId);
            self::assertNull($snapshot->locale);
            self::assertSame(['example.attributes' => ['state' => 'draft']], $snapshot->metadata);
            $arguments = new HookArguments(['item_id' => '42']);
            self::assertSame([$snapshot, $arguments], $factory->normalize($arguments, $snapshot));

            $app->forgetScopedInstances();
            $app->forgetInstance(PrincipalContext::class);
            $next = $factory->create();
            self::assertNotSame('op-host', $next->operationId);
            self::assertNull($next->tenantId);
            self::assertNull($next->actor);
            self::assertSame('request-host', $next->requestId->value);

            $this->expectExceptionMessage('platform-hooks-laravel::errors.invalid_context_fields');
            $factory->create(['unknown' => 'value']);
        });
    }
}
