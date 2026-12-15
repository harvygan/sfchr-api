<?php

declare(strict_types=1);

namespace App\Services\FaceBiometrics;

use Illuminate\Support\Facades\Http;
use Throwable;

final class FaceInferenceClient
{
    /** @param list<string> $frames Raw JPEG bytes kept in memory only. */
    public function createTemplate(array $frames, string $direction): array
    {
        $response = $this->post('/v1/enrollment-template', $frames, [
            'direction' => $direction,
        ]);
        $template = $response['template'] ?? null;
        if (! is_array($template) || count($template) !== 128) {
            throw new FaceBiometricException('Face enrollment could not be verified. Try again.', 'face_engine_invalid_response', 503);
        }
        foreach ($template as $value) {
            if (! is_numeric($value) || ! is_finite((float) $value)) {
                throw new FaceBiometricException('Face enrollment could not be verified. Try again.', 'face_engine_invalid_response', 503);
            }
        }
        $modelVersion = substr((string) ($response['model_version'] ?? ''), 0, 160);
        if ($modelVersion === '' || ! hash_equals((string) config('mobile_face_biometrics.model_version'), $modelVersion)) {
            throw new FaceBiometricException('Face verification service is using an unsupported model. Contact HR.', 'face_engine_model_mismatch', 503);
        }

        return [
            'template' => array_map(static fn ($value): float => (float) $value, $template),
            'model_version' => $modelVersion,
        ];
    }

    /** @param list<string> $frames Raw JPEG bytes kept in memory only. */
    public function matches(array $frames, string $direction, array $template, string $expectedModelVersion): bool
    {
        $encodedTemplate = implode(',', array_map(static fn ($value): string => sprintf('%.9F', (float) $value), $template));
        $response = $this->post('/v1/verify', $frames, [
            'direction' => $direction,
            'reference_template' => $encodedTemplate,
        ]);
        $modelVersion = (string) ($response['model_version'] ?? '');
        if ($modelVersion === '' || ! hash_equals($expectedModelVersion, $modelVersion)) {
            throw new FaceBiometricException('Face verification service is using a different model than your enrollment. Contact HR.', 'face_engine_model_mismatch', 503);
        }

        return ($response['matched'] ?? false) === true;
    }

    /** @param list<string> $frames @param array<string, string> $fields */
    private function post(string $path, array $frames, array $fields): array
    {
        $url = (string) config('mobile_face_biometrics.engine_url');
        $token = (string) config('mobile_face_biometrics.engine_token');
        if ($url === '' || $token === '') {
            throw new FaceBiometricException('Face verification is not available. Contact HR for attendance assistance.', 'face_engine_unavailable', 503);
        }

        try {
            $request = Http::withToken($token)
                ->acceptJson()
                ->timeout(35)
                ->connectTimeout(5);
            foreach ($frames as $index => $frame) {
                $request = $request->attach('files', $frame, 'capture-'.($index + 1).'.jpg');
            }
            $response = $request->post($url.$path, $fields);
        } catch (Throwable) {
            throw new FaceBiometricException('Face verification service is temporarily unavailable. Try again or contact HR.', 'face_engine_unavailable', 503);
        }

        if ($response->status() === 422) {
            $detail = (string) ($response->json('detail') ?? 'Face scan could not be verified. Follow the instruction and retry.');
            if (mb_strlen($detail) > 180) {
                $detail = 'Face scan could not be verified. Follow the instruction and retry.';
            }
            throw new FaceBiometricException($detail, 'face_scan_rejected', 422);
        }
        if (! $response->successful()) {
            throw new FaceBiometricException('Face verification service is temporarily unavailable. Try again or contact HR.', 'face_engine_unavailable', 503);
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new FaceBiometricException('Face verification service returned an invalid response.', 'face_engine_invalid_response', 503);
        }

        return $payload;
    }
}
