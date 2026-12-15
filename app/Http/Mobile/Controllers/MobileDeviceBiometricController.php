<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers;

use App\Models\EmployeeModel;
use App\Services\DeviceBiometrics\DeviceBiometricService;
use App\Services\MobileAttendanceEligibilityService;
use App\Services\MobileAttendanceIngestionService;
use App\Services\MobileAttendanceValidationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class MobileDeviceBiometricController
{
    public function __construct(
        private readonly DeviceBiometricService $biometrics,
        private readonly MobileAttendanceEligibilityService $attendanceEligibility,
        private readonly MobileAttendanceIngestionService $attendance,
    ) {}

    public function status(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        if ($employee instanceof JsonResponse) return $employee;
        if (! Schema::hasTable('mobile_device_biometrics') || ! Schema::hasTable('mobile_device_biometric_challenges')) {
            return $this->fail('Phone biometric setup is not available yet. Please contact HR.', 503, ['error_code' => 'biometric_storage_unavailable']);
        }

        return $this->ok($this->biometrics->status($employee, $this->tokenId($request), $this->deviceId($request)));
    }

    public function registrationChallenge(Request $request): JsonResponse
    {
        $validated = $request->validate(['device_id' => ['required', 'string', 'max:191']]);
        if (! $this->matchesAuthenticatedDevice($request, $validated['device_id'])) {
            return $this->fail('This device does not match the signed-in session. Sign in again.', 403, ['error_code' => 'biometric_device_mismatch']);
        }
        $employee = $this->employee($request);
        if ($employee instanceof JsonResponse) return $employee;
        if (! Schema::hasTable('mobile_device_biometrics') || ! Schema::hasTable('mobile_device_biometric_challenges')) {
            return $this->fail('Phone biometric setup is not available yet. Please contact HR.', 503, ['error_code' => 'biometric_storage_unavailable']);
        }
        try {
            return $this->ok($this->biometrics->createChallenge(
                $employee,
                $this->tokenId($request),
                $this->deviceId($request),
                'registration',
            ));
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, ['error_code' => $exception->errorCode]);
        } catch (Throwable $exception) {
            report($exception);
            return $this->fail('Unable to start phone biometric setup.', 500);
        }
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'challenge_id' => ['required', 'uuid'],
            'public_key' => ['required', 'string', 'max:6000'],
            'signature' => ['required', 'string', 'max:1024'],
        ]);
        if (! $this->matchesAuthenticatedDevice($request, $validated['device_id'])) {
            return $this->fail('This device does not match the signed-in session. Sign in again.', 403, ['error_code' => 'biometric_device_mismatch']);
        }
        $employee = $this->employee($request);
        if ($employee instanceof JsonResponse) return $employee;
        if (! Schema::hasTable('mobile_device_biometrics') || ! Schema::hasTable('mobile_device_biometric_challenges')) {
            return $this->fail('Phone biometric setup is not available yet. Please contact HR.', 503, ['error_code' => 'biometric_storage_unavailable']);
        }

        try {
            return $this->ok($this->biometrics->register(
                $employee,
                $this->tokenId($request),
                $this->deviceId($request),
                $validated['challenge_id'],
                $validated['public_key'],
                $validated['signature'],
            ));
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, ['error_code' => $exception->errorCode]);
        } catch (QueryException $exception) {
            report($exception);
            return $this->fail('Unable to save phone biometric setup.', 500);
        } catch (Throwable $exception) {
            report($exception);
            return $this->fail('Unable to save phone biometric setup.', 500);
        }
    }

    public function attendanceChallenge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => ['required', 'string', 'max:191'],
            'action' => ['required', 'string', 'in:in,out'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'between:0,10000'],
        ]);
        if (! $this->matchesAuthenticatedDevice($request, $validated['device_id'])) {
            return $this->fail('This device does not match the signed-in session. Sign in again.', 403, ['error_code' => 'biometric_device_mismatch']);
        }
        $employee = $this->employee($request);
        if ($employee instanceof JsonResponse) return $employee;
        if (! Schema::hasTable('mobile_device_biometrics') || ! Schema::hasTable('mobile_device_biometric_challenges')) {
            return $this->fail('Phone biometric setup is not available yet. Please contact HR.', 503, ['error_code' => 'biometric_storage_unavailable']);
        }
        try {
            if (($this->biometrics->status($employee, $this->tokenId($request), $this->deviceId($request))['registered'] ?? false) !== true) {
                return $this->fail('Activate biometrics on this phone before recording attendance.', 403, ['error_code' => 'device_biometric_enrollment_required']);
            }

            // Avoid prompting for a biometric when the current server-side
            // schedule or branch geofence would reject the punch anyway.
            $eligibility = $this->attendanceEligibility->snapshot($employee);
            if (($eligibility['next_action'] ?? null) !== $validated['action']) {
                return $this->fail(
                    'This punch is not available for your schedule right now. Refresh and try again.',
                    422,
                    ['error_code' => 'scheduled_action_unavailable'],
                );
            }

            $this->attendance->validateLocation(
                $employee,
                (float) $validated['lat'],
                (float) $validated['lng'],
                isset($validated['accuracy']) ? (float) $validated['accuracy'] : null,
            );

            return $this->ok($this->biometrics->createChallenge(
                $employee,
                $this->tokenId($request),
                $this->deviceId($request),
                'attendance',
                $validated['action'],
                $validated['idempotency_key'],
                (float) $validated['lat'],
                (float) $validated['lng'],
                isset($validated['accuracy']) ? (float) $validated['accuracy'] : null,
            ));
        } catch (MobileAttendanceValidationException $exception) {
            return $this->fail($exception->getMessage(), 422, ['error_code' => $exception->errorCode]);
        } catch (Throwable $exception) {
            report($exception);
            return $this->fail('Unable to start attendance verification.', 500);
        }
    }

    private function employee(Request $request): EmployeeModel|JsonResponse
    {
        $employee = $request->attributes->get('mobile_employee');
        return $employee instanceof EmployeeModel
            ? $employee
            : $this->fail('Mobile employee context is unavailable.', 401);
    }

    private function matchesAuthenticatedDevice(Request $request, string $provided): bool
    {
        $authenticated = $this->deviceId($request);
        return $authenticated !== '' && hash_equals($authenticated, trim($provided));
    }

    private function deviceId(Request $request): string
    {
        return trim((string) $request->attributes->get('mobile_device_id', ''));
    }

    private function tokenId(Request $request): int
    {
        return (int) $request->attributes->get('mobile_token_id', 0);
    }

    private function ok(array $data = [], int $status = 200): JsonResponse
    {
        return response()->json(['ok' => true, ...$data], $status);
    }

    private function fail(string $message, int $status = 400, array $extra = []): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message, ...$extra], $status);
    }
}
