<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Exceptions\LeaveCreditAdjustmentException;
use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\LeaveCreditAdjustment;
use App\Services\Leave\LeaveCreditAdjustmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

final class LeaveCreditAdjustmentController extends Controller
{
    public function __construct(private readonly LeaveCreditAdjustmentService $adjustments)
    {
        $this->middleware(['auth', 'backoffice.context']);
    }

    public function index()
    {
        return view('pages.setup.leave_credit_adjustments.index', [
            'adjustments' => $this->adjustments->history(),
            'targets' => $this->adjustments->currentYearTargets(),
            'currentYear' => (int) now()->year,
            'today' => now()->toDateString(),
            'branches' => ComBranch::query()->orderBy('name')->get(['id', 'name']),
            'departments' => DepartmentModel::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $data = $this->validateAdjustment($request);

        return $this->respond(fn (): array => $this->adjustments->preview(
            (int) $data['snapshot_id'],
            $data['vl_amount'],
            $data['sl_amount'],
            $data['sil_amount'],
            $data['effective_date'],
            $data['reason'],
        ), 'Leave-credit adjustment preview prepared.');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateAdjustment($request, true);

        return $this->respond(fn (): array => $this->adjustments->post(
            (int) $data['snapshot_id'],
            $data['vl_amount'],
            $data['sl_amount'],
            $data['sil_amount'],
            $data['effective_date'],
            $data['reason'],
            $data['fingerprint'],
            (int) $request->user()->getAuthIdentifier(),
        ), 'Leave-credit adjustment posted successfully.', 201);
    }

    public function reversalPreview(Request $request, LeaveCreditAdjustment $adjustment): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return $this->respond(
            fn (): array => $this->adjustments->reversalPreview((int) $adjustment->id, $data['reason']),
            'Leave-credit reversal preview prepared.',
        );
    }

    public function reverse(Request $request, LeaveCreditAdjustment $adjustment): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'fingerprint' => ['required', 'string', 'max:4096'],
        ]);

        return $this->respond(fn (): array => $this->adjustments->reverse(
            (int) $adjustment->id,
            $data['reason'],
            $data['fingerprint'],
            (int) $request->user()->getAuthIdentifier(),
        ), 'Leave-credit adjustment reversed successfully.', 201);
    }

    /** @return array<string, mixed> */
    private function validateAdjustment(Request $request, bool $requiresFingerprint = false): array
    {
        $rules = [
            'snapshot_id' => ['required', 'integer'],
            'vl_amount' => ['required', 'regex:/^-?\d{1,8}(?:\.\d{1,3})?$/'],
            'sl_amount' => ['required', 'regex:/^-?\d{1,8}(?:\.\d{1,3})?$/'],
            'sil_amount' => ['required', 'regex:/^-?\d{1,8}(?:\.\d{1,3})?$/'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
        if ($requiresFingerprint) {
            $rules['fingerprint'] = ['required', 'string', 'max:4096'];
        }

        return $request->validate($rules);
    }

    /** @param callable(): array<string, mixed> $operation */
    private function respond(callable $operation, string $message, int $successStatus = 200): JsonResponse
    {
        try {
            return response()->json(['message' => $message, 'data' => $operation()], $successStatus);
        } catch (LeaveCreditAdjustmentException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'category' => $exception->category,
                'data' => $exception->preview,
            ], $exception->httpStatus);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Unable to process the leave-credit adjustment. Please review the current preview and try again.',
            ], 500);
        }
    }
}
