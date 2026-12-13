<?php

declare(strict_types=1);

namespace App\Http\Mobile\Controllers\EmployeePortal;

use App\Http\Controllers\Controller;
use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Http\Mobile\Services\EmployeePortal\EmployeePayslipPresenter;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalAccessPolicy;
use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use App\Models\EmployeeModel;
use App\Services\PdfDownloadService;
use App\Services\Payroll\EmployeePayslipReadService;
use App\Support\PdfFilename;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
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
        private readonly PdfDownloadService $pdfDownloadService,
    ) {
    }

    public function index(Request $request): Response
    {
        try {
            $employee = $this->contextResolver->requireEmployee($request);
            $this->accessPolicy->assertEmployeeAccess($request, self::VIEW_PERMISSION);

            // This is a read-only GET endpoint. Ignore any incidental GET body;
            // employee selection always comes from the authenticated token.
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
            if ($query === null || $query !== []) {
                return $this->responder->validation([
                    'query' => ['Query parameters and request bodies are not supported.'],
                ]);
            }

            if (! $this->isPayslipIdentifier($id)) {
                return $this->responder->validation([
                    'id' => ['The payslip identifier is invalid.'],
                ]);
            }

            $result = $this->payslips->detailForId((int) $employee->getKey(), $id);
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

    public function download(Request $request, string $id): Response
    {
        try {
            $employee = $this->contextResolver->requireEmployee($request);
            $this->accessPolicy->assertEmployeeAccess($request, self::VIEW_PERMISSION);

            if (! $this->isPayslipIdentifier($id)) {
                return $this->responder->validation([
                    'id' => ['The payslip identifier is invalid.'],
                ]);
            }

            $result = $this->payslips->detailForId((int) $employee->getKey(), $id);
            if (! $result['found'] || ! is_array($result['data'] ?? null)) {
                return $this->responder->error('', 404);
            }

            // Render the exact web payslip Blade template from the same released,
            // employee-scoped data source used by the mobile detail endpoint.
            $data = $result['data'];
            $period = $data['period'];
            $filename = PdfFilename::make([
                'Payslip',
                $data['employee']['name'] ?? 'Employee',
                sprintf('%04d-%02d', (int) $period['year'], (int) $period['month']),
                $period['title'] ?? 'Payroll Period',
                $period['run_label'] ?? 'Released Run',
            ], 'Payslip');

            return $this->pdfDownloadService->download(
                'pages.employee_page.employee_pay_slip.print',
                [
                    'title' => 'Payslip',
                    'settings' => $this->readOnlyPayslipPrintSettings(),
                    'employee' => $data['employee'],
                    'period' => $data['period'],
                    'summary' => $data['summary'],
                    'earnings' => $data['earnings'],
                    'deductions' => $data['deductions'],
                    'utility_breakdown' => $data['utility_breakdown'],
                ],
                $filename,
            );
        } catch (AuthenticationException) {
            return $this->responder->error('', 401);
        } catch (AuthorizationException) {
            return $this->responder->error('', 403);
        } catch (HttpExceptionInterface $exception) {
            return $this->responder->error('', $exception->getStatusCode());
        } catch (Throwable $exception) {
            try {
                Log::error('Employee payslip download request failed.', [
                    'exception_type' => $exception::class,
                ]);
            } catch (Throwable) {
                // Logging failure must not expose the original exception.
            }

            return $this->responder->error('', 500);
        }
    }

    /** Read the same configured print settings as the web payslip controller without creating defaults. */
    private function readOnlyPayslipPrintSettings(): array
    {
        $defaults = [
            'company_name' => 'St. Ferdinand College',
            'company_address' => 'Sta. Ana St., City of Ilagan, Isabela',
            'support_email' => '',
            'show_logo' => true,
            'logo_path' => 'images/company-logo/sfclogo.png',
        ];
        $setting = Schema::hasTable('payslip_print_settings')
            ? DB::table('payslip_print_settings')->orderBy('id')->first()
            : null;
        $settings = array_merge($defaults, $setting ? (array) $setting : []);
        $settings['show_logo'] = (bool) ($settings['show_logo'] ?? false);
        $settings['logo_url'] = '';

        if ($settings['show_logo']) {
            $logoPath = trim((string) ($settings['logo_path'] ?? ''));
            if ($logoPath === $defaults['logo_path']) {
                $settings['logo_url'] = asset($defaults['logo_path']);
            } elseif (preg_match('#^storage/payslip/logos/([A-Za-z0-9_.-]+\\.(?:jpg|jpeg|png|webp))$#i', $logoPath, $match)) {
                $storedPath = 'payslip/logos/' . $match[1];
                if (Storage::disk('public')->exists($storedPath)) {
                    $absolutePath = Storage::disk('public')->path($storedPath);
                    $size = is_file($absolutePath) ? filesize($absolutePath) : false;
                    $image = is_file($absolutePath) ? @getimagesize($absolutePath) : false;
                    $mime = is_array($image) ? strtolower((string) ($image['mime'] ?? '')) : '';
                    if ($size !== false && $size <= 2 * 1024 * 1024
                        && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                        $settings['logo_url'] = asset('storage/' . $storedPath);
                    }
                }
            }
        }

        return $settings;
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

    private function isPayslipIdentifier(string $value): bool
    {
        return preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1;
    }
}
