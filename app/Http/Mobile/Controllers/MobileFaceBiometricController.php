<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers;

use App\Models\EmployeeModel;
use App\Services\FaceBiometrics\FaceBiometricException;
use App\Services\FaceBiometrics\MobileFaceBiometricService;
use App\Services\MobileAttendanceEligibilityService;
use App\Services\MobileAttendanceIngestionService;
use App\Services\MobileAttendanceValidationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class MobileFaceBiometricController
{
    public function __construct(
        private readonly MobileFaceBiometricService $faces,
        private readonly MobileAttendanceEligibilityService $eligibility,
        private readonly MobileAttendanceIngestionService $attendance,
    ) {}

    public function status(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        if (! $employee) return $this->failure('An employee-linked mobile account is required.', 403, 'employee_account_required');
        try {
            return response()->json(['ok' => true] + $this->faces->status($employee, $this->installationId($request)));
        } catch (FaceBiometricException $exception) {
            return $this->failure($exception->getMessage(), $exception->httpStatus, $exception->errorCode);
        }
    }

    public function enrollmentChallenge(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        if (! $employee) return $this->failure('An employee-linked mobile account is required.', 403, 'employee_account_required');

        return $this->execute(fn () => $this->faces->createChallenge(
            $employee,
            (int) $request->attributes->get('mobile_token_id', 0),
            $this->installationId($request),
            'enrollment',
        ));
    }

    public function enroll(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        if (! $employee) return $this->failure('An employee-linked mobile account is required.', 403, 'employee_account_required');
        try {
            $validated = $request->validate([
                'challenge_id' => ['required', 'uuid'],
                'privacy_notice_version' => ['required', 'string', 'max:40'],
                'consent' => ['accepted'],
                'frames' => ['required', 'array', 'between:3,5'],
                'frames.*' => ['required', 'string', 'max:1400000'],
            ]);
            $frames = $this->decodeFrames($validated['frames']);
            $result = $this->faces->submitEnrollment(
                $employee,
                (int) $request->attributes->get('mobile_token_id', 0),
                $this->installationId($request),
                (string) $validated['challenge_id'],
                (string) $validated['privacy_notice_version'],
                $frames,
            );

            return response()->json(['ok' => true] + $result);
        } catch (FaceBiometricException $exception) {
            return $this->failure($exception->getMessage(), $exception->httpStatus, $exception->errorCode);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            return $this->failure('Face enrollment could not be submitted. Start a new scan and try again.', 422, 'face_enrollment_failed');
        }
    }

    public function attendanceChallenge(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        if (! $employee) return $this->failure('An employee-linked mobile account is required.', 403, 'employee_account_required');
        try {
            $validated = $request->validate([
                'action' => ['required', 'string', 'in:in,out'],
                'idempotency_key' => ['required', 'string', 'max:128'],
                'lat' => ['required', 'numeric', 'between:-90,90'],
                'lng' => ['required', 'numeric', 'between:-180,180'],
                'accuracy' => ['nullable', 'numeric', 'between:0,10000'],
            ]);
            $action = (string) $validated['action'];
            $eligibility = $this->eligibility->snapshot($employee);
            if (($eligibility['next_action'] ?? null) !== $action) {
                throw new MobileAttendanceValidationException(
                    'This punch is not available for your schedule right now. Refresh and try again.',
                    'scheduled_action_unavailable',
                );
            }
            $this->attendance->validateLocation(
                $employee,
                (float) $validated['lat'],
                (float) $validated['lng'],
                isset($validated['accuracy']) ? (float) $validated['accuracy'] : null,
            );

            $challenge = $this->faces->createChallenge(
                $employee,
                (int) $request->attributes->get('mobile_token_id', 0),
                $this->installationId($request),
                'attendance',
                $action,
                (string) $validated['idempotency_key'],
            );

            return response()->json(['ok' => true] + $challenge);
        } catch (FaceBiometricException $exception) {
            return $this->failure($exception->getMessage(), $exception->httpStatus, $exception->errorCode);
        } catch (MobileAttendanceValidationException $exception) {
            return $this->failure($exception->getMessage(), 422, $exception->errorCode);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            return $this->failure('Unable to start face verification. Try again or contact HR.', 503, 'face_challenge_unavailable');
        }
    }

    public function verifyAttendance(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        if (! $employee) return $this->failure('An employee-linked mobile account is required.', 403, 'employee_account_required');
        try {
            $validated = $request->validate([
                'challenge_id' => ['required', 'uuid'],
                'frames' => ['required', 'array', 'between:3,5'],
                'frames.*' => ['required', 'string', 'max:1400000'],
            ]);
            $result = $this->faces->verifyAttendance(
                $employee,
                (int) $request->attributes->get('mobile_token_id', 0),
                $this->installationId($request),
                (string) $validated['challenge_id'],
                $this->decodeFrames($validated['frames']),
            );

            return response()->json(['ok' => true] + $result);
        } catch (FaceBiometricException $exception) {
            return $this->failure($exception->getMessage(), $exception->httpStatus, $exception->errorCode);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            return $this->failure('Face verification could not be completed. Start a new scan and retry.', 503, 'face_verification_unavailable');
        }
    }

    private function execute(callable $operation): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $operation());
        } catch (FaceBiometricException $exception) {
            return $this->failure($exception->getMessage(), $exception->httpStatus, $exception->errorCode);
        } catch (Throwable) {
            return $this->failure('Unable to start face enrollment. Try again or contact HR.', 503, 'face_challenge_unavailable');
        }
    }

    /** @param list<string> $encodedFrames @return list<string> */
    private function decodeFrames(array $encodedFrames): array
    {
        $frames = [];
        foreach ($encodedFrames as $encoded) {
            $bytes = base64_decode($encoded, true);
            if ($bytes === false || strlen($bytes) < 100 || strlen($bytes) > 1_000_000
                || ! str_starts_with($bytes, "\xFF\xD8")) {
                throw new FaceBiometricException('Camera capture is invalid. Retake the face scan.', 'face_capture_invalid');
            }
            $frames[] = $bytes;
        }

        return $frames;
    }

    private function employee(Request $request): ?EmployeeModel
    {
        $employee = $request->attributes->get('mobile_employee');

        return $employee instanceof EmployeeModel ? $employee : null;
    }

    private function installationId(Request $request): string
    {
        $installationId = strtolower(trim((string) $request->header('X-SFCHR-Installation-Id', '')));
        if (! Str::isUuid($installationId)) {
            throw new FaceBiometricException('This app installation could not be identified. Restart the app and try again.', 'face_installation_invalid', 422);
        }

        return $installationId;
    }

    private function failure(string $message, int $status, string $code): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message, 'code' => $code], $status);
    }
}
