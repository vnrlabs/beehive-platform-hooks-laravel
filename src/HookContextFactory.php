<?php

declare(strict_types=1);

namespace VnrLabs\Beehive\PlatformHooksLaravel;

use DateTimeImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Log\Context\Repository;
use Illuminate\Support\Str;
use InvalidArgumentException;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformContracts\PrincipalContext;
use VnrLabs\Beehive\PlatformContracts\RequestContext;
use VnrLabs\Beehive\PlatformContracts\RequestId;
use VnrLabs\Beehive\PlatformHookContracts\HookArguments;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;

final readonly class HookContextFactory
{
    public function __construct(private Application $app) {}

    /** @param array<string, mixed> $args Trusted, explicit overrides. */
    public function create(array $args = []): HookContext
    {
        $needsRequestContext = ! array_key_exists('requestId', $args) || ! array_key_exists('correlationId', $args);
        $request = $needsRequestContext && $this->app->bound(RequestContext::class)
            ? $this->app->make(RequestContext::class)
            : null;
        $defaults = [
            'operationId' => fn () => $this->hostString('operation_id') ?? (string) Str::uuid(),
            'occurredAt' => static fn () => new DateTimeImmutable,
            'requestId' => fn () => $request === null ? $this->nativeRequestId() : $request->requestId(),
            'correlationId' => fn () => $request === null ? $this->nativeCorrelationId() : $request->correlationId(),
            'actor' => fn () => $this->app->bound(PrincipalContext::class)
                ? $this->app->make(PrincipalContext::class)->principal()?->actor
                : null,
            'tenantId' => fn () => $this->hostString('tenant_id'),
            'locale' => fn () => $this->app->getLocale(),
            'metadata' => static fn () => [],
        ];
        if (array_diff_key($args, $defaults) !== []) {
            throw new InvalidArgumentException('platform-hooks-laravel::errors.invalid_context_fields');
        }

        foreach ($defaults as $key => $resolve) {
            if (! array_key_exists($key, $args)) {
                $args[$key] = $resolve();
            }
        }

        return new HookContext(...$args);
    }

    /** @internal @return array{HookContext, HookArguments} */
    public function normalize(?HookArguments $arguments, ?HookContext $context): array
    {
        return [$context ?? $this->create(), $arguments ?? new HookArguments];
    }

    private function hostString(string $key): ?string
    {
        $value = $this->app->bound(Repository::class) ? $this->app->make(Repository::class)->get($key) : null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function nativeRequestId(): ?RequestId
    {
        $value = $this->hostString('request_id');

        return $value === null ? null : new RequestId($value);
    }

    private function nativeCorrelationId(): ?CorrelationId
    {
        $value = $this->hostString('correlation_id');

        return $value === null ? null : new CorrelationId($value);
    }
}
