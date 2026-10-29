<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\System\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class LogPageActivity
{
    public function __construct(private readonly ActivityLogger $activityLogger)
    {
    }

    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $response = $next($request);
        $actor = $request->user() ?? $request->attributes->get('mobile_user');

        if (! is_object($actor)
            || ! $this->isCompletedResponse($response)
            || $request->attributes->get(ActivityLogger::REQUEST_LOGGED_ATTRIBUTE)) {
            return $response;
        }

        try {
            $route = $request->route();
            $moduleKey = $this->moduleKey($route, $request);
            $routeName = $route instanceof Route ? $route->getName() : null;
            $pageName = $this->pageName($routeName, $request);
            $mobileEmployee = $request->attributes->get('mobile_employee');
            $employeeId = is_object($mobileEmployee) ? (int) $mobileEmployee->getKey() : null;
            $actorUserId = method_exists($actor, 'getKey') ? (int) $actor->getKey() : null;

            if ($request->isMethod('GET')) {
                $actionKey = $this->readActionKey($route, $response);
                if ($actionKey === null) {
                    return $response;
                }

                $activity = match ($actionKey) {
                    'print' => "Opened print output through {$pageName}.",
                    'download' => "Downloaded a file through {$pageName}.",
                    default => "Viewed page: {$pageName}.",
                };

                $this->activityLogger->write($moduleKey, $actionKey, $activity, $employeeId, $actorUserId);
                return $response;
            }

            if (! $this->isMutationMethod($request)) {
                return $response;
            }

            $actionKey = $this->actionKey($request, $route);
            if ($actionKey === null) {
                return $response;
            }

            $actionLabel = Str::headline(str_replace('_', ' ', $actionKey));
            $this->activityLogger->write(
                $moduleKey,
                $actionKey,
                "Submitted {$actionLabel} action through {$pageName}.",
                $employeeId,
                $actorUserId
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $response;
    }

    private function moduleKey(mixed $route, Request $request): string
    {
        if ($route instanceof Route) {
            $controllerClass = $route->getControllerClass();

            if (is_string($controllerClass) && $controllerClass !== '') {
                if (str_contains($controllerClass, '\\Http\\Mobile\\Controllers\\')) {
                    $pathParts = $request->segments();
                    if (($pathParts[0] ?? null) === 'api') {
                        array_shift($pathParts);
                    }

                    $root = Str::snake(str_replace('-', '_', (string) ($pathParts[0] ?? 'mobile')));
                    $module = match (true) {
                        in_array($root, ['register_device', 'unregister_device', 'device_biometrics', 'device_fcm_token'], true) => 'device',
                        in_array($root, ['login', 'logout'], true) => 'auth',
                        default => $root,
                    };

                    return 'mobile_' . $module;
                }

                return preg_replace('/_controller$/', '', Str::snake(class_basename($controllerClass)))
                    ?: 'system';
            }

            $routeName = trim((string) $route->getName());
            if ($routeName !== '') {
                $segments = explode('.', $routeName);
                array_pop($segments);

                return Str::snake(implode('_', $segments)) ?: 'system';
            }
        }

        return 'system';
    }

    private function isCompletedResponse(SymfonyResponse $response): bool
    {
        return $response->isSuccessful() || $response->isRedirection();
    }

    private function isMutationMethod(Request $request): bool
    {
        return $request->isMethod('POST')
            || $request->isMethod('PUT')
            || $request->isMethod('PATCH')
            || $request->isMethod('DELETE');
    }

    private function actionKey(Request $request, mixed $route): ?string
    {
        $operation = $this->routeOperation($route);

        if (preg_match('/(^|_)(preview|search|filter|calculate|validate|options?|list|check)(_|$)/', $operation) === 1) {
            return null;
        }

        if ($request->isMethod('DELETE')) {
            return 'delete';
        }

        if ($request->isMethod('PUT') || $request->isMethod('PATCH')) {
            return 'update';
        }

        if (str_contains($operation, 'disapprove') || str_contains($operation, 'reject') || str_contains($operation, 'decline')) {
            return 'disapprove';
        }

        if (str_contains($operation, 'approve') || str_contains($operation, 'accept')) {
            return 'approve';
        }

        foreach ([
            'deactivate', 'assign', 'clear_default', 'set_default', 'clear', 'generate', 'release',
            'process', 'post', 'print', 'download', 'export', 'cancel', 'acknowledge', 'logout',
            'claim', 'respond', 'mark_read', 'record',
        ] as $specificAction) {
            if (str_contains($operation, $specificAction)) {
                return $specificAction;
            }
        }

        if (str_contains($operation, 'destroy') || str_contains($operation, 'delete') || str_contains($operation, 'remove') || str_contains($operation, 'unregister')) {
            return 'delete';
        }

        if (str_contains($operation, 'update') || str_contains($operation, 'save') || str_contains($operation, 'edit') || str_contains($operation, 'biometric') || str_contains($operation, 'fcm')) {
            return 'update';
        }

        if (str_contains($operation, 'create') || str_contains($operation, 'store') || str_contains($operation, 'add') || str_contains($operation, 'register')) {
            return 'create';
        }

        if (str_contains($operation, 'read')) {
            return 'mark_read';
        }

        return 'submit';
    }

    private function readActionKey(mixed $route, SymfonyResponse $response): ?string
    {
        $operation = $this->routeOperation($route);

        if (str_contains($operation, 'print')) {
            return 'print';
        }

        if (str_contains($operation, 'download') || str_contains($operation, 'export') || str_contains($operation, 'attachment')) {
            return 'download';
        }

        foreach (['show', 'detail', 'history', 'letter'] as $viewOperation) {
            if (str_contains($operation, $viewOperation)) {
                return 'view';
            }
        }

        if ($response instanceof Response && $response->getOriginalContent() instanceof View) {
            return 'view';
        }

        return null;
    }

    private function routeOperation(mixed $route): string
    {
        if (! $route instanceof Route) {
            return '';
        }

        $routeMethod = Str::snake((string) $route->getActionMethod());
        $routeName = (string) $route->getName();
        $lastNameSegment = Str::snake(Str::afterLast($routeName, '.'));

        return trim($routeMethod . '_' . $lastNameSegment, '_');
    }

    private function pageName(?string $routeName, Request $request): string
    {
        $routeName = trim((string) $routeName);

        if ($routeName === '') {
            return Str::headline(str_replace(['/', '_', '-'], ' ', trim($request->path(), '/'))) ?: 'Page';
        }

        return Str::headline(str_replace(['.', '_', '-'], ' ', $routeName));
    }
}
