# Beehive Laravel Hook Runtime

`vnrlabs/platform-hooks-laravel` is a Laravel 13 package for PHP 8.5. Laravel discovers `VnrLabs\Beehive\PlatformHooksLaravel\HookServiceProvider`. The package requires Hook Contracts, with no business capability or UI dependency. It owns no routes, migrations, tables or data.

## Install and verify

Use Composer to install the package in the host application. For development from local checkouts, configure root path repositories for Hooks Laravel, Hook Contracts and Platform Contracts. The [clean-host script](tests/install-host.sh) shows an example with the untagged packages mapped to `1.x-dev`. For release use stable compatible tags.

From this package directory on PHP 8.5, run:

```sh
composer validate --strict --no-check-lock
composer --working-dir=tests/ci test
```

The tests install a fresh Laravel 13 host through Composer and check provider discovery and native event behavior.

## Tagged handlers

Use Laravel container tags `hook.action:<name>` for classes implementing `ActionHook` and `hook.filter:<name>` for classes implementing `FilterHook`. Register tags in application or package service providers. The runtime resolves only the selected tag through Laravel, including constructor injection and scoped services. Native tag ordering and repeated entries are preserved.

The `platform-hooks-laravel` translation namespace includes English runtime validation messages for hosts that render them.

## Handler order

Callbacks default to priority 10. Lower priorities run first. Ties preserve callback registration order followed by tagged class order. Every callback registration is retained, including repeats. Prefer registering during setup. In long-running workers, do not repeatedly register from requests or capture request state in callbacks.

## Context and arguments

Omitted invocation values become empty `HookArguments` and an immutable context snapshot. Use `HookContextFactory::create()` when explicitly capturing a snapshot to share an operation across calls. It reads optional scoped `RequestContext` and `PrincipalContext` bindings, trusted Laravel Context identifier fields and the application's locale. It generates an operation ID and supplies a UTC timestamp when needed. Actor, tenant and request/correlation IDs remain absent when unavailable. Supply trusted overrides using the `HookContext` constructor field names. Explicit null suppresses a nullable default. Use namespaced metadata such as `['orders.origin' => 'console']` and keep credentials out of hook data.

## Developer logging

Set `BEEHIVE_HOOKS_DEBUG=true` or `beehive-hooks.debug=true` through host configuration to enable safe debug records through Laravel's logger. The default is false, independently of `APP_DEBUG`. Records contain hook kind/name, operation and available correlation IDs, handler count, selected class or callback label, priority, execution stages and exception type. Payloads, filter values, exception messages, traces and timing are excluded. Logging is best-effort and logger failures never affect results.

## Dispatch

Inject the neutral `HookDispatcher` to invoke an action or apply a filter. Laravel binds it to the shared `HookManager`. Use that concrete manager for `addAction()` or `addFilter()` registrations. All handlers run synchronously. Empty chains are no-ops or return the original filter input. Exceptions stop the chain and propagate unchanged. Regular Laravel events remain independent.

Filters thread each return value through the remaining chain, including null and changes of type. Publishers define the values their hooks expect. Business authorization and enrichment restrictions remain the owning package's responsibility.

## Inspect handler order

Use `HookManager::getActions($name)` or `HookManager::getFilters($name)` to obtain the callbacks and tagged instances in execution order. Inspection resolves selected tagged classes to read their priority. It leaves handlers uninvoked and returns an empty array for a name with no handlers.

## Publish hooks alongside Laravel events and jobs

Register a callback with the concrete manager during service provider startup, then publish through the injected `HookDispatcher`:

```php
$manager->addFilter('orders.total', static fn (int $cents): int => $cents + 100);
$total = $hooks->applyFilters('orders.total', 1200); // 1300
```

The runtime works without Foundation, Identity, database or queue services. Publish native Laravel events or dispatch native jobs explicitly from the owning package when needed. The owning package controls transaction boundaries, after-commit behavior, queue configuration, retries and idempotency. Capture the immutable hook context and arguments before scheduling work if the originating snapshot is needed later.

## Standalone CI

Run `composer --working-dir=tests/ci test` with PHP 8.5, Git and Composer. The test fixture fetches the pinned standalone dependencies into a temporary directory. Development aliases exist only in the clean consumer fixture. See [migration provenance](MIGRATION_PROVENANCE.md) for the original source revision.
