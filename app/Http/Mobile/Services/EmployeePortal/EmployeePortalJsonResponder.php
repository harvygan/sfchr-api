<?php

declare(strict_types=1);

namespace App\Http\Mobile\Services\EmployeePortal;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class EmployeePortalJsonResponder
{
    private const ERROR_MESSAGES = [
        400 => 'Invalid request.',
        401 => 'Authentication required.',
        403 => 'Access denied.',
        404 => 'Resource not found.',
        409 => 'Request conflicts with the current state.',
        422 => 'Validation failed.',
        429 => 'Too many requests.',
        500 => 'An unexpected error occurred.',
        503 => 'Service temporarily unavailable.',
    ];

    /**
     * The caller must pass an explicit, allowlisted DTO in $data, never a raw model.
     */
    public function success(array $data, int $status = 200): Response
    {
        if ($status === 204) {
            return new Response('', 204, $this->privateHeaders());
        }

        if ($status !== 200 && $status !== 201) {
            return $this->error('', 500);
        }

        return $this->jsonResponse(['ok' => true, 'data' => $data], $status);
    }

    /**
     * Caller-provided messages are deliberately not reflected. Status-specific
     * generic text prevents exception, SQL, path, token, or input leakage.
     */
    public function error(string $message, int $status, array $errors = []): Response
    {
        if (! array_key_exists($status, self::ERROR_MESSAGES)) {
            $status = 500;
        }

        $payload = [
            'ok' => false,
            'message' => self::ERROR_MESSAGES[$status],
        ];

        if ($status === 422 && $errors !== []) {
            $payload['errors'] = (object) $this->safeValidationErrors($errors);
        }

        return $this->jsonResponse($payload, $status);
    }

    public function validation(array $errors, string $message = 'Validation failed'): JsonResponse
    {
        return $this->jsonResponse([
            'ok' => false,
            'message' => self::ERROR_MESSAGES[422],
            'errors' => (object) $this->safeValidationErrors($errors),
        ], 422);
    }

    private function jsonResponse(array $payload, int $status): JsonResponse
    {
        $response = new JsonResponse($payload, $status, $this->privateHeaders());
        $response->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $response;
    }
    /**
     * @return array<string, list<string>>
     */
    private function safeValidationErrors(array $errors): array
    {
        $safeErrors = [];

        foreach ($errors as $field => $messages) {
            if (! is_string($field)
                || strlen($field) > 128
                || preg_match('/\A[A-Za-z][A-Za-z0-9_.-]*\z/D', $field) !== 1) {
                continue;
            }

            $items = is_array($messages) ? $messages : [$messages];
            $count = min(count($items), 5);

            if ($count > 0) {
                $safeErrors[$field] = array_fill(0, $count, 'The supplied value is invalid.');
            }

            if (count($safeErrors) >= 50) {
                break;
            }
        }

        return $safeErrors;
    }

    /**
     * @return array<string, string>
     */
    private function privateHeaders(): array
    {
        return [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'Vary' => 'Authorization',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}