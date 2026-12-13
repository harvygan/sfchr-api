<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\Ovtimereq;
use App\Services\PdfDownloadService;
use App\Support\PdfFilename;
use App\Services\OvertimePrintService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OvertimePrintController extends Controller
{
    public function __construct(private OvertimePrintService $printService)
    {
    }

    public function requestPrint(int $id)
    {
        $payload = $this->printService->requestPayload(Ovtimereq::findOrFail($id));
        return view($this->printService->requestView($payload['request'], $payload['settings']), $payload);
    }

    public function claimPrint(int $id)
    {
        return view('pages.print.overtime_claim_form', $this->printService->claimPayload(Ovtimereq::findOrFail($id)));
    }

    public function ownRequestPrint(int $id)
    {
        return $this->requestPrint($this->ownRequest($id)->id);
    }

    public function ownRequestDownload(int $id, PdfDownloadService $pdf)
    {
        $request = $this->ownRequest($id);
        $request->loadMissing(['employee', 'employeeByDtr']);
        $employee = $request->employee ?: $request->employeeByDtr;
        abort_if(! $employee, 404, 'Employee record not found.');

        $payload = $this->printService->requestPayload($request);
        return $pdf->download(
            $this->printService->requestView($request, $payload['settings']),
            $payload,
            PdfFilename::make(['Overtime_Request', 'ID_' . $request->id, $request->dincfdate, $employee->full_name])
        );
    }

    public function ownClaimPrint(int $id)
    {
        return $this->claimPrint($this->ownRequest($id)->id);
    }

    public function settings(Request $request)
    {
        $branchId = $request->validate(['branch_id' => 'required|integer|exists:combranch,id'])['branch_id'];

        return response()->json(['data' => $this->printService->settings((int) $branchId)]);
    }

    public function saveSettings(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => 'required|integer|exists:combranch,id',
            'request_template_type' => 'required|in:template_a,template_b,authority_to_work',
            'request_copy_count' => 'required|integer|min:1|max:6',
            'claim_copy_count' => 'required|integer|min:1|max:4',
            'company_name' => 'nullable|string|max:255',
            'company_address' => 'nullable|string|max:500',
            'company_contact' => 'nullable|string|max:255',
            'company_email' => 'nullable|email|max:255',
            'show_logo' => 'nullable|boolean',
            'auto_print' => 'nullable|boolean',
            'footer_notes' => 'nullable|string|max:1000',
        ]);
        $branchId = (int) $validated['branch_id'];
        unset($validated['branch_id']);
        $validated['show_logo'] = $request->boolean('show_logo');
        $validated['auto_print'] = $request->boolean('auto_print');

        return response()->json([
            'status' => true,
            'message' => 'Overtime print settings saved.',
            'data' => $this->printService->save($branchId, $validated, Auth::id()),
        ]);
    }

    public function settingsPageData(): array
    {
        return ['branches' => ComBranch::orderBy('name')->get()];
    }

    private function ownRequest(int $id): Ovtimereq
    {
        return Ovtimereq::where('id', $id)
            ->where('emid', Auth::user()->employee_id)
            ->firstOrFail();
    }
}
