<?php

declare(strict_types=1);

namespace App\Services\DeviceBiometrics;

use App\Models\EmployeeModel;
use App\Services\MobileAttendanceValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class DeviceBiometricService
{
    /** @return array<string, mixed> */
    public function status(EmployeeModel $employee, int $tokenId, string $deviceId): array
    {
        $row = DB::table('mobile_device_biometrics')
            ->where('employee_id', (int) $employee->id)
            ->where('device_id', $deviceId)
            ->first(['activated_at', 'algorithm']);

        return [
            'registered' => $row !== null,
            'device_id' => $deviceId,
            'activation_required' => $row === null,
            'activated_at' => $row?->activated_at,
            'algorithm' => $row?->algorithm,
        ];
    }

    /** @return array{id: string, challenge: string, expires_at: string} */
    public function createChallenge(
        EmployeeModel $employee,
        int $tokenId,
        string $deviceId,
        string $purpose,
        ?string $action = null,
        ?string $idempotencyKey = null,
        ?float $latitude = null,
        ?float $longitude = null,
        ?float $accuracy = null,
        ?string $contextId = null,
    ): array {
        if (! in_array($purpose, ['registration', 'attendance', 'event_attendance'], true)) {
            throw new MobileAttendanceValidationException('Biometric challenge purpose is invalid.', 'biometric_challenge_invalid');
        }
        if ($tokenId < 1 || $deviceId === '') {
            throw new MobileAttendanceValidationException('Sign in again to continue.', 'biometric_device_invalid');
        }

        $id = (string) Str::uuid();
        $expiresAt = now()->addMinutes(3);
        $challenge = json_encode([
            'version' => 1,
            'purpose' => $purpose,
            'context_id' => $contextId,
            'challenge_id' => $id,
            'employee_id' => (int) $employee->id,
            'mobile_token_id' => $tokenId,
            'device_id' => $deviceId,
            'action' => $action,
            'idempotency_key' => $idempotencyKey,
            'latitude' => $latitude === null ? null : number_format($latitude, 7, '.', ''),
            'longitude' => $longitude === null ? null : number_format($longitude, 7, '.', ''),
            'accuracy' => $accuracy === null ? null : number_format($accuracy, 3, '.', ''),
            'nonce' => bin2hex(random_bytes(32)),
            'expires_at' => $expiresAt->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        DB::table('mobile_device_biometric_challenges')->insert([
            'id' => $id,
            'employee_id' => (int) $employee->id,
            'mobile_token_id' => $tokenId,
            'device_id' => $deviceId,
            'purpose' => $purpose,
            'action' => $action,
            'idempotency_key' => $idempotencyKey,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
            'challenge' => $challenge,
            'expires_at' => $expiresAt,
            'created_at' => now(),
        ]);

        return ['id' => $id, 'challenge' => $challenge, 'expires_at' => $expiresAt->toIso8601String()];
    }

    /** @return array<string, mixed> */
    public function register(
        EmployeeModel $employee,
        int $tokenId,
        string $deviceId,
        string $challengeId,
        string $publicKey,
        string $signature,
    ): array {
        return DB::transaction(function () use ($employee, $tokenId, $deviceId, $challengeId, $publicKey, $signature): array {
            $challenge = $this->lockedChallenge($employee, $tokenId, $deviceId, $challengeId, 'registration');
            $pem = $this->publicKeyPem($publicKey);
            $this->assertP256Key($pem);
            $this->assertSignature($pem, (string) $challenge->challenge, $signature);

            $fingerprint = hash('sha256', base64_decode($publicKey, true));
            $now = now();
            $existing = DB::table('mobile_device_biometrics')
                ->where('employee_id', (int) $employee->id)
                ->where('device_id', $deviceId)
                ->lockForUpdate()
                ->first(['id']);
            $values = [
                    'mobile_token_id' => $tokenId,
                    'public_key' => $publicKey,
                    'public_key_sha256' => $fingerprint,
                    'algorithm' => 'EC_P256_SHA256',
                    'activated_at' => $now,
                    'last_verified_at' => $now,
                    'updated_at' => $now,
                ];
            if ($existing) {
                DB::table('mobile_device_biometrics')->where('id', (int) $existing->id)->update($values);
            } else {
                DB::table('mobile_device_biometrics')->insert([
                    'employee_id' => (int) $employee->id,
                    'device_id' => $deviceId,
                    ...$values,
                    'created_at' => $now,
                ]);
            }
            DB::table('mobile_device_biometric_challenges')->where('id', $challengeId)->update(['consumed_at' => $now]);

            return ['registered' => true, 'algorithm' => 'EC_P256_SHA256', 'activated_at' => $now->toIso8601String()];
        });
    }

    public function consumeAttendanceProof(
        EmployeeModel $employee,
        Request $request,
        string $action,
        string $purpose = 'attendance',
        ?string $contextId = null,
    ): void
    {
        $tokenId = (int) $request->attributes->get('mobile_token_id', 0);
        $deviceId = trim((string) $request->attributes->get('mobile_device_id', ''));
        $challengeId = trim((string) $request->input('biometric_challenge_id'));
        $idempotencyKey = trim((string) $request->input('idempotency_key'));
        if ($challengeId === '' || $idempotencyKey === '') {
            throw new MobileAttendanceValidationException('Authenticate with your phone biometrics before recording attendance.', 'native_biometric_required');
        }

        DB::transaction(function () use ($employee, $request, $action, $purpose, $contextId, $tokenId, $deviceId, $challengeId, $idempotencyKey): void {
            $challenge = $this->lockedChallenge($employee, $tokenId, $deviceId, $challengeId, $purpose);
            $challengePayload = json_decode((string) $challenge->challenge, true);
            if ((string) $challenge->action !== $action
                || ! hash_equals((string) $challenge->idempotency_key, $idempotencyKey)
                || ! $this->sameNumber($challenge->latitude, $request->input('lat'), 7)
                || ! $this->sameNumber($challenge->longitude, $request->input('lng'), 7)
                || ! $this->sameNullableNumber($challenge->accuracy, $request->input('accuracy'), 3)
                || ($contextId !== null && ! hash_equals($contextId, (string) ($challengePayload['context_id'] ?? '')))) {
                throw new MobileAttendanceValidationException('The biometric proof does not match this attendance request. Try again.', 'biometric_proof_mismatch');
            }

            $binding = DB::table('mobile_device_biometrics')
                ->where('employee_id', (int) $employee->id)
                ->where('device_id', $deviceId)
                ->lockForUpdate()
                ->first(['public_key']);
            if (! $binding) {
                throw new MobileAttendanceValidationException('Enable biometrics on this phone before recording attendance.', 'device_biometric_enrollment_required');
            }

            $pem = $this->publicKeyPem((string) $binding->public_key);
            $this->assertSignature($pem, (string) $challenge->challenge, (string) $request->input('biometric_signature'));
            $now = now();
            DB::table('mobile_device_biometric_challenges')->where('id', $challengeId)->update(['consumed_at' => $now]);
            DB::table('mobile_device_biometrics')
                ->where('employee_id', (int) $employee->id)
                ->where('device_id', $deviceId)
                ->update(['last_verified_at' => $now, 'updated_at' => $now]);
        });
    }

    private function lockedChallenge(EmployeeModel $employee, int $tokenId, string $deviceId, string $challengeId, string $purpose): object
    {
        $challenge = DB::table('mobile_device_biometric_challenges')->where('id', $challengeId)->lockForUpdate()->first();
        if (! $challenge
            || (int) $challenge->employee_id !== (int) $employee->id
            || (int) $challenge->mobile_token_id !== $tokenId
            || ! hash_equals((string) $challenge->device_id, $deviceId)
            || ! hash_equals((string) $challenge->purpose, $purpose)) {
            throw new MobileAttendanceValidationException('The biometric challenge is invalid. Start again.', 'biometric_challenge_invalid');
        }
        if ($challenge->consumed_at !== null) {
            throw new MobileAttendanceValidationException('This biometric challenge has already been used. Start again.', 'biometric_challenge_used');
        }
        if (now()->greaterThanOrEqualTo($challenge->expires_at)) {
            throw new MobileAttendanceValidationException('The biometric challenge expired. Start again.', 'biometric_challenge_expired');
        }

        return $challenge;
    }

    private function publicKeyPem(string $publicKey): string
    {
        $decoded = base64_decode($publicKey, true);
        if ($decoded === false || strlen($decoded) < 64 || strlen($decoded) > 4096) {
            throw new MobileAttendanceValidationException('The phone biometric key is invalid. Set up biometrics again.', 'biometric_key_invalid');
        }

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($decoded), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function assertP256Key(string $pem): void
    {
        $key = openssl_pkey_get_public($pem);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        $curve = strtolower((string) ($details['ec']['curve_name'] ?? ''));
        if (! $details || $details['type'] !== OPENSSL_KEYTYPE_EC || (int) $details['bits'] < 256
            || ! in_array($curve, ['prime256v1', 'secp256r1', 'p-256'], true)) {
            throw new MobileAttendanceValidationException('The phone must provide a supported P-256 biometric key.', 'biometric_key_unsupported');
        }
    }

    private function assertSignature(string $pem, string $message, string $signature): void
    {
        $decoded = base64_decode($signature, true);
        if ($decoded === false || strlen($decoded) < 32 || strlen($decoded) > 256) {
            throw new MobileAttendanceValidationException('Phone biometric verification failed. Try again.', 'biometric_signature_invalid');
        }
        try {
            $verified = openssl_verify($message, $decoded, $pem, OPENSSL_ALGO_SHA256);
        } catch (Throwable) {
            $verified = 0;
        }
        if ($verified !== 1) {
            throw new MobileAttendanceValidationException('Phone biometric verification failed. Try again.', 'biometric_signature_invalid');
        }
    }

    private function sameNumber(mixed $expected, mixed $actual, int $precision): bool
    {
        return is_numeric($expected) && is_numeric($actual)
            && hash_equals(number_format((float) $expected, $precision, '.', ''), number_format((float) $actual, $precision, '.', ''));
    }

    private function sameNullableNumber(mixed $expected, mixed $actual, int $precision): bool
    {
        if ($expected === null || $actual === null || $actual === '') return $expected === null && ($actual === null || $actual === '');
        return $this->sameNumber($expected, $actual, $precision);
    }
}
