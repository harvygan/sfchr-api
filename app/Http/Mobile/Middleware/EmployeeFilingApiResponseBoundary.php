<?php

declare(strict_types=1);

namespace App\Http\Mobile\Middleware;

use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** JSON-only error and private-cache boundary for employee filing endpoints. */
final class EmployeeFilingApiResponseBoundary
{
    public function __construct(private readonly EmployeePortalJsonResponder $responder) {}

    public function handle(Request $request, Closure $next): Response
    {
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
                Log::error('Employee mobile filing request failed.', ['exception_type' => $exception::class]);
            } catch (Throwable) {
                // A logging failure must not expose details from the filing request.
            }
            $response = $this->responder->error('', 500);
        }

        if ($response->getStatusCode() >= 400 && ! $this->isSafeError($response)) {
            $errors = [];
            if ($response instanceof JsonResponse && $response->getStatusCode() === 422) {
                $body = json_decode($response->getContent(), true);
                $errors = is_array($body['errors'] ?? null) ? $body['errors'] : [];
            }
            $replacement = $this->safeError($response->getStatusCode(), $errors);
            $this->copyProtocolHeaders($replacement, $response->headers->allPreserveCaseWithoutCookies());
            $response = $replacement;
        }

        $this->addPrivateHeaders($response);
        return $response;
    }

    private function isSafeError(Response $response): bool
    {
        if (! $response instanceof JsonResponse) return false;
        $body = json_decode($response->getContent(), true);
        return is_array($body) && ($body['ok'] ?? null) === false;
    }

    private function safeError(int $status, array $errors = []): Response
    {
        if ($status === 405) {
            return new JsonResponse(['ok' => false, 'message' => 'Method not allowed.'], 405, $this->privateHeaders());
        }
        return $status === 422
            ? $this->responder->validation($errors ?: ['request' => ['invalid']])
            : $this->responder->error('', $status);
    }

    private function addPrivateHeaders(Response $response): void
    {
        $vary = array_filter(array_map('trim', explode(',', (string) $response->headers->get('Vary'))));
        $hasAuthorizationVary = count(array_filter($vary, static fn (string $header): bool => strcasecmp($header, 'Authorization') === 0)) > 0;
        if (! in_array('*', $vary, true) && ! $hasAuthorizationVary) $vary[] = 'Authorization';
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Vary', in_array('*', $vary, true) ? '*' : implode(', ', $vary));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
    }

    private function privateHeaders(): array
    {
        return ['Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'Vary' => 'Authorization', 'X-Content-Type-Options' => 'nosniff'];
    }

    private function copyProtocolHeaders(Response $response, array $headers): void
    {
        foreach (['Allow', 'Retry-After', 'WWW-Authenticate', 'Vary'] as $name) {
            foreach ($headers as $header => $values) {
                if (strcasecmp((string) $header, $name) === 0) $response->headers->set($name, is_array($values) ? implode(', ', $values) : (string) $values);
            }
        }
    }
}
