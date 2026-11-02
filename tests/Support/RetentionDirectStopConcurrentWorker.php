<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$requestId = (int) ($argv[1] ?? 0);
$actorUserId = (int) ($argv[2] ?? 0);
$reason = (string) ($argv[3] ?? 'Concurrent direct stop.');

try {
    $stop = app(App\Services\RetentionStopService::class)->directStopByAdmin(
        App\Models\EmployeeRetentionRequest::query()->findOrFail($requestId),
        $actorUserId,
        $reason,
        '127.0.0.1',
        'retention-concurrency-worker'
    );

    fwrite(STDOUT, sprintf("success:%d\n", (int) $stop->id));
    exit(0);
} catch (Illuminate\Validation\ValidationException $exception) {
    fwrite(STDOUT, 'validation:' . $exception->getMessage() . "\n");
    exit(2);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ':' . $exception->getMessage() . "\n");
    exit(3);
}
