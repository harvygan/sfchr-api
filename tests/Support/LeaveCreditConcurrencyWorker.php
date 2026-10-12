<?php

declare(strict_types=1);

use App\Models\EmployeeModel;
use App\Models\LeaveCreditPolicy;
use App\Services\Leave\LeaveCreditReconciliationService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$payload = json_decode(base64_decode((string) ($argv[1] ?? ''), true), true, 512, JSON_THROW_ON_ERROR);
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
CarbonImmutable::setTestNow('2026-10-09 10:00:00');

$barrier = (string) ($payload['barrier'] ?? '');
$deadline = microtime(true) + 45;
while (! is_file($barrier) && microtime(true) < $deadline) {
    usleep(10000);
}

try {
    if (! is_file($barrier)) {
        throw new RuntimeException('Concurrency barrier was not released.');
    }

    $service = app(LeaveCreditReconciliationService::class);
    $employee = EmployeeModel::query()->findOrFail((int) $payload['employee_id']);
    $operation = (string) ($payload['operation'] ?? '');

    $result = match ($operation) {
        'reset' => $service->reset(
            $employee,
            (int) $payload['credit_year'],
            (string) ($payload['reason'] ?? 'Concurrent reset.'),
            1,
            $payload['fingerprint'] ?? null,
        ),
        'reinitialize' => $service->reinitialize(
            $employee,
            (int) $payload['credit_year'],
            1,
            (string) ($payload['reason'] ?? 'Concurrent reinitialize.'),
            $payload['fingerprint'] ?? null,
        ),
        'policy' => $service->applyPolicyRevision(
            LeaveCreditPolicy::query()->findOrFail((int) $payload['policy_id']),
            (int) $payload['credit_year'],
            1,
            (string) ($payload['scope'] ?? 'current_year'),
            (string) ($payload['reason'] ?? 'Concurrent policy revision.'),
        ),
        'approve' => Illuminate\Support\Facades\DB::transaction(function () use ($service, $employee, $payload): array {
            EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            Illuminate\Support\Facades\DB::table('leavefile')
                ->where('id', (int) $payload['leave_id'])
                ->update(['apprec' => 1, 'hrrev' => 1]);

            return $service->reconcileCurrent(
                $employee,
                (int) $payload['credit_year'],
                LeaveCreditReconciliationService::TRIGGER_APPROVAL,
                1,
                (string) ($payload['reason'] ?? 'Concurrent approval.'),
            );
        }),
        'dtr' => Illuminate\Support\Facades\DB::transaction(function () use ($service, $employee, $payload): array {
            EmployeeModel::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            Illuminate\Support\Facades\DB::table('dtr_leave_credit_conversions')->insert([
                'source_record_id' => (int) ($payload['source_record_id'] ?? 1),
                'employee_id' => $employee->id,
                'source_date' => '2026-10-08',
                'credit_year' => (int) $payload['credit_year'],
                'bucket' => 'vl',
                'leave_units' => '1.000',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $service->reconcileCurrent(
                $employee,
                (int) $payload['credit_year'],
                LeaveCreditReconciliationService::TRIGGER_DTR_REVERSAL,
                1,
                (string) ($payload['reason'] ?? 'Concurrent DTR conversion.'),
            );
        }),
        default => throw new InvalidArgumentException('Unknown concurrency operation.'),
    };

    echo json_encode(['status' => 'ok', 'result' => $result], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    echo json_encode([
        'status' => 'error',
        'class' => $exception::class,
        'message' => $exception->getMessage(),
    ], JSON_THROW_ON_ERROR);
}
