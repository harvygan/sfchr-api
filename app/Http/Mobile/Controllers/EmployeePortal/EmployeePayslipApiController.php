<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use App\Http\Controllers\Controller;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePayslipPresenter;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\EmployeeModel;
use App\Services\Payroll\EmployeePayslipReadService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class EmployeePayslipApiController extends Controller
{
    private const VIEW_PERMISSION = 'employee payslip.view';

    public function __construct(
        private readonly EmployeeContextResolver $contextResolver,
        private readonly EmployeePortalAccessPolicy $accessPolicy,
        private readonly EmployeePortalJsonResponder $responder,
        private readonly EmployeePayslipReadService $payslips,
        private readonly EmployeePayslipPresenter $presenter,
    ) {
    }

    public function index(Request $request): Response
    {
        try {
            $employee = $this->contextResolver->requireEmployee($request);
            $this->accessPolicy->assertEmployeeAccess($request, self::VIEW_PERMISSION);

            if ($request->request->all() !== []) {
                return $this->responder->validation([
                    'query' => ['Request body is not supported.'],
                ]);
            }

            $query = $this->clientQuery($request, $employee);
            if ($query === null) {
                return $this->responder->validation([
                    'query' => ['Unsupported query parameter.'],
                ]);
            }

            $unsupported = array_diff(array_keys($query), ['page', 'per_page']);
            if ($unsupported !== []) {
                return $this->responder->validation([
                    'query' => ['Unsupported query parameter.'],
                ]);
            }

            $page = $this->positiveInteger($query['page'] ?? 1);
            $perPage = $this->positiveInteger($query['per_page'] ?? 20);

            if ($page === null || $page > 100000 || $perPage === null || $perPage > 50) {
                return $this->responder->validation([
                    'pagination' => ['Page must be positive and per_page must be between 1 and 50.'],
                ]);
            }

            return $this->responder->success(
                $this->presenter->history($this->payslips->history((int) $employee->getKey(), $page, $perPage))
            );
        } catch (AuthenticationException) {
            return $this->responder->error('', 401);
        } catch (AuthorizationException) {
            return $this->responder->error('', 403);
        } catch (ValidationException $exception) {
            return $this->responder->validation($exception->errors());
        } catch (HttpExceptionInterface $exception) {
            return $this->responder->error('', $exception->getStatusCode());
        } catch (Throwable $exception) {
            try {
                Log::error('Employee payslip history request failed.', [
                    'exception_type' => $exception::class,
                ]);
            } catch (Throwable) {
                // Logging failure must not expose the original exception.
            }

            return $this->responder->error('', 500);
        }
    }

    public function show(Request $request, string $id): Response
    {
        try {
            $employee = $this->contextResolver->requireEmployee($request);
            $this->accessPolicy->assertEmployeeAccess($request, self::VIEW_PERMISSION);

            $query = $this->clientQuery($request, $employee);
            if ($query === null || $query !== [] || $request->request->all() !== []) {
                return $this->responder->validation([
                    'query' => ['Query parameters and request bodies are not supported.'],
                ]);
            }

            $payslipId = $this->positiveInteger($id);
            if ($payslipId === null) {
                return $this->responder->validation([
                    'id' => ['The payslip identifier is invalid.'],
                ]);
            }

            $result = $this->payslips->detailForId((int) $employee->getKey(), $payslipId);
            if (! $result['found']) {
                return $this->responder->error('', 404);
            }

            return $this->responder->success($this->presenter->detail($result['data']));
        } catch (AuthenticationException) {
            return $this->responder->error('', 401);
        } catch (AuthorizationException) {
            return $this->responder->error('', 403);
        } catch (ValidationException $exception) {
            return $this->responder->validation($exception->errors());
        } catch (HttpExceptionInterface $exception) {
            return $this->responder->error('', $exception->getStatusCode());
        } catch (Throwable $exception) {
            try {
                Log::error('Employee payslip detail request failed.', [
                    'exception_type' => $exception::class,
                ]);
            } catch (Throwable) {
                // Logging failure must not expose the original exception.
            }

            return $this->responder->error('', 500);
        }
    }

    /**
     * Remove only the authenticated identity values injected into GET input by
     * AuthenticateMobileToken. They are never used to choose the employee.
     * Any client value that does not exactly match the bound employee fails closed.
     *
     * @return array<string, mixed>|null
     */
    private function clientQuery(Request $request, EmployeeModel $employee): ?array
    {
        $query = $request->query->all();
        $boundIdentity = [
            'emid' => (string) $employee->getKey(),
            'ecode' => (string) $employee->getAttribute('ecode'),
            'dtrid' => (string) $employee->getAttribute('dtrid'),
        ];

        foreach ($boundIdentity as $key => $expected) {
            if (! array_key_exists($key, $query)) {
                continue;
            }

            $value = $query[$key];
            if ((! is_string($value) && ! is_int($value)) || trim((string) $value) !== $expected) {
                return null;
            }

            unset($query[$key]);
        }

        return $query;
    }

    private function positiveInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (! is_string($value) || preg_match('/\A[0-9]+\z/D', $value) !== 1) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $integer === false ? null : $integer;
    }
}