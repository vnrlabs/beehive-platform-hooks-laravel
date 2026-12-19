<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use VnrLabs\Beehive\PlatformContracts\CorrelationId;
use VnrLabs\Beehive\PlatformHookContracts\HookContext;
use VnrLabs\Beehive\PlatformHooksLaravel\HookDebugLog;

require_once __DIR__.'/HookHostTestCase.php';

final class HookDebugLogTest extends HookHostTestCase
{
    public function test_developer_logging_is_independent_and_records_only_allowlisted_metadata(): void
    {
        $this->inHost(function (Application $app): void {
            $resolutions = 0;
            $sink = new DebugLogFixture;
            $app->bind(LoggerInterface::class, static function () use ($sink, &$resolutions): LoggerInterface {
                $resolutions++;

                return $sink;
            });
            $log = $app->make(HookDebugLog::class);
            $app['config']->set('app.debug', true);
            $context = new HookContext('task-1', new DateTimeImmutable, correlationId: new CorrelationId('C1'), metadata: ['fixture.note' => 'not-log-data']);
            self::assertNull($log->begin('Task.finished', 'action', $context, 2));
            $app['config']->set('beehive-hooks.debug', false);
            self::assertNull($log->begin('Task.finished', 'action', $context, 2));
            self::assertSame(0, $resolutions);

            $app['config']->set('app.debug', false);
            $app['config']->set('beehive-hooks.debug', true);
            $trace = $log->begin('Task.finished', 'action', $context, 2);
            $trace('handler started', static fn () => null, 10);
            $trace('handler failed', new stdClass, 20, new RuntimeException('synthetic private message'));
            $trace('failed', null, null, new RuntimeException('synthetic private message'));
            $log->begin('Separate', 'filter', new HookContext('task-2', new DateTimeImmutable), 0)('completed');

            self::assertSame(['Beehive hooks started', 'Beehive hooks handler started', 'Beehive hooks handler failed', 'Beehive hooks failed', 'Beehive hooks started', 'Beehive hooks completed'], array_column($sink->records, 1));
            self::assertSame(['hook' => 'Task.finished', 'kind' => 'action', 'operation_id' => 'task-1', 'handler_count' => 2, 'correlation_id' => 'C1', 'handler' => 'stdClass', 'priority' => 20, 'exception_type' => 'RuntimeException'], $sink->records[2][2]);
            self::assertSame(['hook' => 'Separate', 'kind' => 'filter', 'operation_id' => 'task-2', 'handler_count' => 0], $sink->records[5][2]);
            self::assertStringNotContainsString('synthetic private message', json_encode($sink->records, JSON_THROW_ON_ERROR));
            self::assertStringNotContainsString('not-log-data', json_encode($sink->records, JSON_THROW_ON_ERROR));

            $sink->fail = true;
            $log->begin('Separate', 'filter', $context, 0)('completed');
            self::assertCount(6, $sink->records);
        });
    }
}

final class DebugLogFixture extends AbstractLogger
{
    public array $records = [];

    public bool $fail = false;

    public function log($level, string|Stringable $message, array $context = []): void
    {
        if ($this->fail) {
            throw new RuntimeException('fixture logger failed');
        }

        $this->records[] = [$level, (string) $message, $context];
    }
}
