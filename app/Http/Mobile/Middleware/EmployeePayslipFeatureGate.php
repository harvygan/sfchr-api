<?php

declare(strict_types=1);

namespace App\Http\Mobile\Middleware;

use App\Http\Mobile\Services\EmployeePortal\EmployeePortalJsonResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EmployeePayslipFeatureGate
{
    public function __construct(private readonly EmployeePortalJsonResponder $responder)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $enabled = config('employee_payslip_api.enabled') === true;
        $productionEnabled = config('employee_payslip_api.production_enabled') === true;

        if (! $enabled
            || (app()->environment('production') && ! $productionEnabled)) {
            return $this->responder->error('', 404);
        }

        // Production must terminate TLS at a proxy Laravel trusts. Fail closed
        // if the request is not recognized as HTTPS.
        if (app()->environment('production') && ! $request->isSecure()) {
            return $this->responder->error('', 403);
        }

        return $next($request);
    }
}