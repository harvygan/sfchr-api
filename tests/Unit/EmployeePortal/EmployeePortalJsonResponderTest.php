<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class EmployeePortalJsonResponderTest extends TestCase
{
    public function test_success_uses_the_standard_envelope_and_private_headers(): void
    {
        $data = ['employee' => ['id' => 41, 'name' => 'Synthetic User']];
        $response = (new EmployeePortalJsonResponder())->success($data);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['ok' => true, 'data' => $data], $this->body($response));
        $this->assertPrivateHeaders($response);
    }

    public function test_created_success_uses_201(): void
    {
        $response = (new EmployeePortalJsonResponder())->success(['id' => 1], 201);
        self::assertSame(201, $response->getStatusCode());
        self::assertSame(['ok' => true, 'data' => ['id' => 1]], $this->body($response));
    }

    public function test_no_content_success_has_no_body(): void
    {
        $response = (new EmployeePortalJsonResponder())->success([], 204);
        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        $this->assertPrivateHeaders($response);
    }

    #[DataProvider('supportedErrorStatuses')]
    public function test_supported_error_statuses_use_safe_envelopes(int $status, string $message): void
    {
        $response = (new EmployeePortalJsonResponder())->error('unsafe SQLSTATE and private path', $status);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame(['ok' => false, 'message' => $message], $this->body($response));
        self::assertStringNotContainsString('SQLSTATE', (string) $response->getContent());
        self::assertStringNotContainsString('private path', (string) $response->getContent());
        $this->assertPrivateHeaders($response);
    }

    public static function supportedErrorStatuses(): array
    {
        return [
            [400, 'Invalid request.'],
            [401, 'Authentication required.'],
            [403, 'Access denied.'],
            [404, 'Resource not found.'],
            [409, 'Request conflicts with the current state.'],
            [422, 'Validation failed.'],
            [429, 'Too many requests.'],
            [500, 'An unexpected error occurred.'],
            [503, 'Service temporarily unavailable.'],
        ];
    }

    public function test_invalid_status_arguments_fall_back_to_safe_500(): void
    {
        $responder = new EmployeePortalJsonResponder();
        $error = $responder->error('sensitive message', 418);
        self::assertSame(500, $error->getStatusCode());
        self::assertSame('An unexpected error occurred.', $this->body($error)['message']);

        $success = $responder->success(['secret' => 'synthetic'], 403);
        self::assertSame(500, $success->getStatusCode());
        self::assertSame(['ok' => false, 'message' => 'An unexpected error occurred.'], $this->body($success));
    }

    public function test_validation_uses_safe_fields_and_generic_messages(): void
    {
        $response = (new EmployeePortalJsonResponder())->validation([
            'month' => ['client supplied SQL'],
            'password' => ['never reflect this'],
            '../secret' => ['ignore this key'],
        ], 'SQLSTATE private error');

        self::assertSame(422, $response->getStatusCode());
        self::assertSame([
            'ok' => false,
            'message' => 'Validation failed.',
            'errors' => [
                'month' => ['The supplied value is invalid.'],
                'password' => ['The supplied value is invalid.'],
            ],
        ], $this->body($response));
        self::assertStringNotContainsString('SQLSTATE', (string) $response->getContent());
        self::assertStringNotContainsString('never reflect this', (string) $response->getContent());
        self::assertStringNotContainsString('private error', (string) $response->getContent());
        $this->assertPrivateHeaders($response);
    }

    public function test_error_does_not_echo_tokens_paths_or_sensitive_input(): void
    {
        $response = (new EmployeePortalJsonResponder())->error(
            'Bearer synthetic-token SQLSTATE C:\\private\\payroll.sql',
            500,
            ['pay' => ['synthetic payroll amount']],
        );

        self::assertSame(['ok' => false, 'message' => 'An unexpected error occurred.'], $this->body($response));
        self::assertStringNotContainsString('synthetic-token', (string) $response->getContent());
        self::assertStringNotContainsString('payroll.sql', (string) $response->getContent());
        self::assertStringNotContainsString('synthetic payroll amount', (string) $response->getContent());
    }

    private function assertPrivateHeaders(Response $response): void
    {
        $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertStringContainsString('max-age=0', $cacheControl);
        self::assertSame('no-cache', $response->headers->get('Pragma'));
        self::assertSame('Authorization', $response->headers->get('Vary'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    private function body(Response $response): array
    {
        $body = json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return $body;
    }
}