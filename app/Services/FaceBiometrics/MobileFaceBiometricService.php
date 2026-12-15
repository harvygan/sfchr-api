<?php

declare(strict_types=1);

namespace App\Services\FaceBiometrics;

use App\Models\EmployeeModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class MobileFaceBiometricService
{
    public function __construct(private readonly FaceInferenceClient $inference) {}

    /** No biometric material is returned by this status endpoint. */
    public function status(EmployeeModel $employee, string $installationId): array
    {
        $enabled = $this->isEnabled() && $this->hasInstallationSchema();
        $row = $this->hasInstallationSchema()
            ? $this->enrollmentForInstallation($employee, $installationId)
            : null;
        $state = (string) ($row->status ?? 'not_enrolled');
        if (! in_array($state, ['not_enrolled', 'pending_verification', 'verified', 'rejected'], true)) {
            $state = 'not_enrolled';
        }

        return [
            'feature_enabled' => $enabled,
            'status' => $state,
            'submitted_at' => $row?->submitted_at,
            'reviewed_at' => $row?->reviewed_at,
            'privacy_notice_version' => (string) config('mobile_face_biometrics.privacy_notice_version'),
            'can_enroll' => $enabled && $state === 'not_enrolled',
        ];
    }

    public function createChallenge(
        EmployeeModel $employee,
        int $tokenId,
        string $installationId,
        string $purpose,
        ?string $action = null,
        ?string $transactionId = null,
    ): array {
        $this->assertFeatureAvailable();
        if (! in_array($purpose, ['enrollment', 'attendance'], true)) {
            throw new FaceBiometricException('Invalid face scan request.', 'face_challenge_invalid');
        }
        if ($purpose === 'attendance') {
            if (! in_array($action, ['in', 'out'], true)) {
                throw new FaceBiometricException('Choose Time In or Time Out.', 'face_action_invalid');
            }
            if ($transactionId === null || trim($transactionId) === '' || strlen($transactionId) > 128) {
                throw new FaceBiometricException('The attendance transaction is invalid. Start again.', 'face_transaction_invalid');
            }
            $this->requireVerifiedEnrollment($employee, $installationId);
        } else {
            $status = (string) ($this->enrollmentForInstallation($employee, $installationId)?->status ?? '');
            if ($status !== '' && $status !== 'not_enrolled') {
                $message = match ($status) {
                    'pending_verification' => 'Your face enrollment is awaiting HR verification.',
                    'verified' => 'Your face enrollment is already verified.',
                    'rejected' => 'Contact HR to request a new face enrollment.',
                    default => 'Contact HR to review your face enrollment status.',
                };
                throw new FaceBiometricException($message, 'face_enrollment_not_available', 409);
            }
        }

        $challengeId = (string) Str::uuid();
        $direction = random_int(0, 1) === 0 ? 'turn_left' : 'turn_right';
        $expiresAt = now()->addSeconds((int) config('mobile_face_biometrics.challenge_ttl_seconds', 90));
        DB::table('mobile_face_challenges')->insert([
            'id' => $challengeId,
            'employee_id' => (int) $employee->id,
            'mobile_token_id' => $tokenId,
            'installation_id' => $installationId,
            'purpose' => $purpose,
            'attendance_action' => $action,
            'attendance_request_id' => $purpose === 'attendance' ? $transactionId : null,
            'direction' => $direction,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);

        return [
            'challenge_id' => $challengeId,
            'instruction' => $direction,
            'expires_at' => $expiresAt->toIso8601String(),
            'capture_count' => 5,
        ];
    }

    /** @param list<string> $frames Raw image bytes; images are not persisted. */
    public function submitEnrollment(
        EmployeeModel $employee,
        int $tokenId,
        string $installationId,
        string $challengeId,
        string $noticeVersion,
        array $frames,
    ): array {
        $this->assertFeatureAvailable();
        if (! hash_equals((string) config('mobile_face_biometrics.privacy_notice_version'), $noticeVersion)) {
            throw new FaceBiometricException('Review the current biometric privacy notice before enrolling.', 'privacy_notice_outdated', 409);
        }

        $challenge = $this->consumeChallenge($employee, $tokenId, $installationId, $challengeId, 'enrollment', null);
        $result = $this->inference->createTemplate($frames, (string) $challenge->direction);
        $encryptedTemplate = Crypt::encryptString(json_encode($result['template'], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($employee, $installationId, $encryptedTemplate, $result, $noticeVersion): array {
            $enrollment = DB::table('employee_face_enrollments')
                ->where('employee_id', (int) $employee->id)
                ->where('installation_id', $installationId)
                ->lockForUpdate()
                ->first();
            if ($enrollment && (string) $enrollment->status !== 'not_enrolled') {
                throw new FaceBiometricException('A face enrollment already exists or requires HR action.', 'face_enrollment_already_exists', 409);
            }
            $now = now();
            $values = [
                // The authenticated employee has completed the live-face and
                // presentation-attack checks before this template is saved.
                // There is no separate HR review workflow in either system.
                'status' => 'verified',
                'installation_id' => $installationId,
                'encrypted_template' => $encryptedTemplate,
                'model_version' => $result['model_version'],
                'privacy_notice_version' => $noticeVersion,
                'consented_at' => $now,
                'submitted_at' => $now,
                'reviewed_at' => null,
                'reviewer_user_id' => null,
                'rejection_reason' => null,
                'updated_at' => $now,
            ];
            if ($enrollment) {
                DB::table('employee_face_enrollments')->where('id', (int) $enrollment->id)->update($values);
                $enrollmentId = (int) $enrollment->id;
            } else {
                $enrollmentId = (int) DB::table('employee_face_enrollments')->insertGetId($values + [
                    'employee_id' => (int) $employee->id,
                    'created_at' => $now,
                ]);
            }
            $this->audit((int) $employee->id, $enrollmentId, null, 'enrollment_verified', null, [
                'model_version' => $result['model_version'],
                'privacy_notice_version' => $noticeVersion,
                'verification' => 'authenticated_live_self_enrollment',
            ]);

            return ['status' => 'verified'];
        });
    }

    /** @param list<string> $frames Raw image bytes; images are not persisted. */
    public function verifyAttendance(
        EmployeeModel $employee,
        int $tokenId,
        string $installationId,
        string $challengeId,
        array $frames,
    ): array {
        $this->assertFeatureAvailable();
        $challenge = $this->consumeChallenge($employee, $tokenId, $installationId, $challengeId, 'attendance', null, true);
        $enrollment = $this->requireVerifiedEnrollment($employee, $installationId);
        try {
            $template = json_decode(Crypt::decryptString((string) $enrollment->encrypted_template), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new FaceBiometricException('The enrolled face reference is unavailable. Contact HR.', 'face_reference_unavailable', 503);
        }
        if (! is_array($template) || count($template) !== 128) {
            throw new FaceBiometricException('The enrolled face reference is unavailable. Contact HR.', 'face_reference_unavailable', 503);
        }

        $matched = $this->inference->matches(
            $frames,
            (string) $challenge->direction,
            $template,
            (string) $enrollment->model_version,
        );
        if (! $matched) {
            throw new FaceBiometricException('Face verification failed. Check the camera view and retry.', 'face_mismatch', 422);
        }

        $proof = bin2hex(random_bytes(32));
        DB::table('mobile_face_verifications')->insert([
            'challenge_id' => (string) $challenge->id,
            'employee_id' => (int) $employee->id,
            'mobile_token_id' => $tokenId,
            'installation_id' => $installationId,
            'attendance_action' => (string) $challenge->attendance_action,
            'attendance_request_id' => (string) $challenge->attendance_request_id,
            'proof_hash' => hash('sha256', $proof),
            'expires_at' => now()->addSeconds((int) config('mobile_face_biometrics.proof_ttl_seconds', 120)),
            'created_at' => now(),
        ]);

        return ['verification_id' => $proof, 'expires_in_seconds' => (int) config('mobile_face_biometrics.proof_ttl_seconds', 120)];
    }

    /** Must be called inside the attendance transaction. */
    public function consumeAttendanceProof(EmployeeModel $employee, Request $request, string $action): void
    {
        $this->assertFeatureAvailable();
        $proof = trim((string) $request->input('verification_id', ''));
        $tokenId = (int) $request->attributes->get('mobile_token_id', 0);
        $installationId = strtolower(trim((string) $request->header('X-SFCHR-Installation-Id', '')));
        $transactionId = trim((string) $request->input('idempotency_key', ''));
        if ($proof === '' || $tokenId <= 0 || ! Str::isUuid($installationId) || $transactionId === '') {
            throw new FaceBiometricException('Complete face verification before recording attendance.', 'face_verification_required', 403);
        }
        $row = DB::table('mobile_face_verifications')
            ->where('proof_hash', hash('sha256', $proof))
            ->lockForUpdate()
            ->first();
        if (! $row
            || (int) $row->employee_id !== (int) $employee->id
            || (int) $row->mobile_token_id !== $tokenId
            || ! hash_equals((string) $row->installation_id, $installationId)
            || (string) $row->attendance_action !== $action
            || ! hash_equals((string) $row->attendance_request_id, $transactionId)
            || $row->consumed_at !== null
            || now()->greaterThanOrEqualTo($row->expires_at)) {
            throw new FaceBiometricException('Face verification expired or was already used. Scan again to record attendance.', 'face_verification_expired', 403);
        }
        $this->requireVerifiedEnrollment($employee, $installationId);
        DB::table('mobile_face_verifications')->where('id', (int) $row->id)->update(['consumed_at' => now()]);
    }

    private function consumeChallenge(
        EmployeeModel $employee,
        int $tokenId,
        string $installationId,
        string $challengeId,
        string $purpose,
        ?string $action,
        bool $keepAction = false,
    ): object {
        return DB::transaction(function () use ($employee, $tokenId, $installationId, $challengeId, $purpose, $action, $keepAction): object {
            $challenge = DB::table('mobile_face_challenges')->where('id', $challengeId)->lockForUpdate()->first();
            if (! $challenge
                || (int) $challenge->employee_id !== (int) $employee->id
                || (int) $challenge->mobile_token_id !== $tokenId
                || ! hash_equals((string) $challenge->installation_id, $installationId)
                || (string) $challenge->purpose !== $purpose
                || (! $keepAction && (string) ($challenge->attendance_action ?? '') !== (string) ($action ?? ''))
                || $challenge->used_at !== null
                || now()->greaterThanOrEqualTo($challenge->expires_at)) {
                throw new FaceBiometricException('Face scan expired or was already used. Start a new scan.', 'face_challenge_expired', 409);
            }
            DB::table('mobile_face_challenges')->where('id', $challengeId)->update(['used_at' => now()]);

            return $challenge;
        });
    }

    private function requireVerifiedEnrollment(EmployeeModel $employee, string $installationId): object
    {
        $enrollment = $this->enrollmentForInstallation($employee, $installationId);
        if (! $enrollment || (string) $enrollment->status !== 'verified' || trim((string) $enrollment->encrypted_template) === '') {
            $message = match ((string) ($enrollment->status ?? 'not_enrolled')) {
                'pending_verification' => 'Face enrollment is awaiting HR verification. Contact HR for attendance assistance.',
                'rejected' => 'Face enrollment was not approved. Contact HR for attendance assistance.',
                default => 'Face enrollment is required before mobile attendance. Contact HR for attendance assistance.',
            };
            throw new FaceBiometricException($message, 'face_enrollment_not_verified', 403);
        }

        return $enrollment;
    }

    /**
     * Resolve this app installation's enrollment. The legacy row is claimed
     * once by the first authenticated installation after rollout so existing
     * verified employees keep working through an app update.
     */
    private function enrollmentForInstallation(EmployeeModel $employee, string $installationId): ?object
    {
        if (! $this->hasInstallationSchema()) {
            return null;
        }

        $table = DB::table('employee_face_enrollments');
        $row = (clone $table)
            ->where('employee_id', (int) $employee->id)
            ->where('installation_id', $installationId)
            ->first();
        if ($row) {
            return $row;
        }

        return DB::transaction(function () use ($employee, $installationId): ?object {
            $legacy = DB::table('employee_face_enrollments')
                ->where('employee_id', (int) $employee->id)
                ->where('installation_id', '__legacy__')
                ->lockForUpdate()
                ->first();
            if (! $legacy) {
                return DB::table('employee_face_enrollments')
                    ->where('employee_id', (int) $employee->id)
                    ->where('installation_id', $installationId)
                    ->first();
            }

            DB::table('employee_face_enrollments')
                ->where('id', (int) $legacy->id)
                ->update(['installation_id' => $installationId, 'updated_at' => now()]);

            return DB::table('employee_face_enrollments')->where('id', (int) $legacy->id)->first();
        });
    }

    private function hasInstallationSchema(): bool
    {
        return Schema::hasTable('employee_face_enrollments')
            && Schema::hasColumn('employee_face_enrollments', 'installation_id')
            && Schema::hasTable('mobile_face_challenges')
            && Schema::hasColumn('mobile_face_challenges', 'installation_id')
            && Schema::hasTable('mobile_face_verifications')
            && Schema::hasColumn('mobile_face_verifications', 'installation_id');
    }

    private function assertFeatureAvailable(): void
    {
        if (! $this->isEnabled()) {
            throw new FaceBiometricException('Mobile face attendance is not enabled. Contact HR for attendance assistance.', 'face_attendance_disabled', 503);
        }
        if (! $this->hasInstallationSchema()
            || ! Schema::hasTable('mobile_face_challenges')
            || ! Schema::hasTable('mobile_face_verifications')) {
            throw new FaceBiometricException('Face attendance is not configured. Contact HR for attendance assistance.', 'face_attendance_unavailable', 503);
        }
    }

    private function isEnabled(): bool
    {
        return (bool) config('mobile_face_biometrics.enabled')
            && (bool) config('mobile_face_biometrics.privacy_approved')
            && (string) config('mobile_face_biometrics.engine_url') !== ''
            && (string) config('mobile_face_biometrics.engine_token') !== '';
    }

    private function audit(int $employeeId, int $enrollmentId, ?int $actorId, string $action, ?string $reason, array $details = []): void
    {
        DB::table('employee_face_enrollment_audits')->insert([
            'employee_id' => $employeeId,
            'enrollment_id' => $enrollmentId,
            'actor_user_id' => $actorId,
            'action' => $action,
            'reason' => $reason,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
