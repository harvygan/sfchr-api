<?php

declare(strict_types=1);

namespace App\Http\Mobile\Middleware;

use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class EmployeePayslipResponseBoundary
{
    public function __construct(private readonly EmployeePortalJsonResponder $responder)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isPayslipPath($request)) {
            return $next($request);
        }

        try {
            $response = $next($request);
        } catch (AuthenticationException) {
            $response = $this->responder->error('', 401);
        } catch (AuthorizationException) {
            $response = $this->responder->error('', 403);
        } catch (ValidationException $exception) {
            $response = $this->responder->validation($exception->errors());
        } catch (HttpExceptionInterface $exception) {
            $response = $this->safeError($exception->getStatusCode());
            $this->copyProtocolHeaders($response, $exception->getHeaders());
        } catch (Throwable $exception) {
            try {
                Log::error('Employee payslip HTTP request failed.', [
                    'exception_type' => $exception::class,
                ]);
            } catch (Throwable) {
                // Logging failure must not expose the original exception.
            }
            $response = $this->responder->error('', 500);
        }

        if ($response->getStatusCode() >= 400) {
            $errors = [];
            if ($response instanceof JsonResponse && $response->getStatusCode() === 422) {
                $payload = $response->getData(true);
                $errors = is_array($payload) && is_array($payload['errors'] ?? null)
                    ? $payload['errors']
                    : [];
            }
            $replacement = $this->safeError($response->getStatusCode(), $errors);
            $this->copyProtocolHeaders($replacement, $response->headers->allPreserveCaseWithoutCookies());
            $response = $replacement;
        }

        $this->addPrivateHeaders($response);

        return $response;
    }

    private function isPayslipPath(Request $request): bool
    {
        return preg_match(
            '/\Aapi\/me\/payslips(?:\/[a-f0-9]{64}(?:\/download)?)?\z/D',
            ltrim($request->path(), '/'),
        ) === 1;
    }

    private function safeError(int $status, array $errors = []): Response
    {
        if ($status === 405) {
            return new JsonResponse(
                ['ok' => false, 'message' => 'Method not allowed.'],
                405,
                [
                    'Cache-Control' => 'private, no-store, max-age=0',
                    'Pragma' => 'no-cache',
                    'Vary' => 'Authorization',
                    'X-Content-Type-Options' => 'nosniff',
                ],
            );
        }

        return $status === 422
            ? $this->responder->validation($errors)
            : $this->responder->error('', $status);
    }

    private function addPrivateHeaders(Response $response): void
    {
        $vary = $response->headers->get('Vary');
        if ($vary !== null && trim($vary) === '*') {
            $mergedVary = '*';
        } else {
            $varyValues = array_filter(array_map('trim', explode(',', (string) $vary)));
            $hasAuthorization = false;
            foreach ($varyValues as $varyValue) {
                if (strcasecmp($varyValue, 'Authorization') === 0) {
                    $hasAuthorization = true;
                    break;
                }
            }
            if (! $hasAuthorization) {
                $varyValues[] = 'Authorization';
            }
            $mergedVary = implode(', ', $varyValues);
        }

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Vary', $mergedVary);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
    }

    private function copyProtocolHeaders(Response $response, array $headers): void
    {
        foreach (['Allow', 'Retry-After', 'WWW-Authenticate', 'Vary'] as $name) {
            foreach ($headers as $header => $values) {
                if (strcasecmp((string) $header, $name) !== 0) {
                    continue;
                }
                $response->headers->set($name, is_array($values) ? implode(', ', $values) : (string) $values);
            }
        }
    }
}
