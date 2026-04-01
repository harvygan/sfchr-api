<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\DeductionModel;
use App\Models\DeductionTableModel;
use App\Models\TaxTableAmount;
use App\Models\TaxTableNameModel;
use App\Models\TaxTableNoModel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeductionController extends Controller
{
    private const MODULE_KEY = 'deduction';

    private const TOGGLE_FIELD_LABELS = [
        'obliga' => 'Obligatory',
        'taxable' => 'Taxable',
        'ssscon' => 'SSS Contribution',
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view deduction'), 403);

        $this->logActivity(
            actionKey: 'view',
            activity: 'Viewed deduction setup page for deduction, contribution, and tax table management.'
        );

        return view('pages.setup.deduction.index');
    }

    public function loadDeduction(): JsonResponse
    {
        abort_unless(
            auth()->user()?->can('view deduction') || auth()->user()?->can('view attendance'),
            403
        );

        $deduction = DeductionModel::orderBy('id')->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'deduction' => $deduction,
            ],
        ]);
    }

    public function updateContributionDeduction(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update contribution deduction'), 403);

        $request->validate([
            'id' => 'required|integer|exists:deduction,id',
            'field' => 'required|string',
            'value' => 'required|in:0,1',
        ]);

        $allowed = ['obliga', 'taxable', 'ssscon'];
        if (! in_array($request->field, $allowed, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Field not allowed',
            ], 400);
        }

        $deduction = DeductionModel::findOrFail($request->id);
        $oldValue = $deduction->{$request->field};
        $deduction->{$request->field} = $request->value;
        $deduction->save();

        $fieldLabel = self::TOGGLE_FIELD_LABELS[$request->field] ?? $request->field;

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated deduction setting: %s; field=%s; status=%s -> %s.',
                $this->describeDeduction($deduction),
                $fieldLabel,
                $this->formatToggleValue($oldValue),
                $this->formatToggleValue($request->value)
            )
        );

        return response()->json([
            'success' => true,
            'message' => 'Field updated successfully',
            'field' => $request->field,
            'value' => $request->value,
        ]);
    }

    public function createDeduction(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create deduction'), 403);

        try {
            $validated = $request->validate([
                'code' => 'required|string|max:255',
                'name' => 'required|string|max:255',
                'contritype' => 'nullable|in:1,2',
                'deductype' => 'nullable|in:0,1,2,3,4',
                'groupto' => 'nullable|in:0,1,2,3,4',
                'obliga' => 'nullable|in:0,1',
            ]);

            if (DeductionModel::where('code', $validated['code'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Deduction code already exists.',
                ], 200);
            }

            $validated['contritype'] = $validated['contritype'] ?? 1;
            $validated['deductype'] = $validated['deductype'] ?? 0;
            $validated['groupto'] = $validated['groupto'] ?? 0;
            $validated['obliga'] = $validated['obliga'] ?? 0;

            $deduction = DeductionModel::create($validated);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created deduction: %s.',
                    $this->describeDeduction($deduction)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Deduction created successfully!',
                'data' => $deduction,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateDeduction(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update deduction'), 403);

        try {
            $request->merge([
                'contritype' => $request->contritype ?: null,
                'deductype' => $request->deductype ?: null,
                'groupto' => $request->groupto ?: null,
                'obliga' => $request->obliga ?? 0,
            ]);

            $validated = $request->validate([
                'id' => 'required|integer|exists:deduction,id',
                'code' => 'required|string|max:255',
                'name' => 'required|string|max:255',
                'contritype' => 'nullable|in:1,2',
                'deductype' => 'nullable|in:0,1,2,3,4',
                'groupto' => 'nullable|in:0,1,2,3,4',
                'obliga' => 'nullable|in:0,1',
            ]);

            $exists = DeductionModel::where('code', $validated['code'])
                ->where('id', '!=', $validated['id'])
                ->exists();

            if ($exists) {
                return response()->json([
                    'success' => false,
                    'message' => 'Deduction code already exists.',
                ], 409);
            }

            $deduction = DeductionModel::findOrFail($validated['id']);
            $oldData = $deduction->getOriginal();
            $contritypeToSave = $validated['contritype'] ?? $deduction->contritype ?? 1;

            $deduction->update([
                'code' => $validated['code'],
                'name' => $validated['name'],
                'contritype' => $contritypeToSave,
                'deductype' => $validated['deductype'],
                'groupto' => $validated['groupto'],
                'obliga' => $validated['obliga'],
            ]);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated deduction: %s; changes: %s.',
                    $this->describeDeduction($deduction),
                    $this->buildDeductionChangeSummary($oldData, $deduction)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Deduction updated successfully!',
                'data' => $deduction,
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function getDeductionType(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view deduction'), 403);

        $validated = $request->validate([
            'id' => 'required|integer|exists:deduction,id',
        ]);

        $deduction = DeductionModel::select('id', 'deductype')
            ->where('id', $validated['id'])
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => (int) $deduction->id,
                'deductype' => (int) ($deduction->deductype ?? 0),
            ],
        ]);
    }

    public function loadMonthlyShcedule(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view deduction'), 403);

        $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id',
        ]);

        $d = DeductionModel::select('id', 'deductype')->findOrFail($request->deduction_id);

        if (! in_array((int) $d->deductype, [1, 2], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This deduction is not a monthly-table type.',
            ], 422);
        }

        $deduction = DeductionTableModel::where('deduction', $request->deduction_id)
            ->orderBy('id')
            ->get();

        return response()->json([
            'status' => true,
            'code' => 200,
            'data' => [
                'deduction' => $deduction,
            ],
        ]);
    }

    public function createDeductionTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create deduction table'), 403);

        try {
            $request->validate([
                'deduction_id' => 'required|integer|exists:deduction,id',
            ]);

            $row = DeductionTableModel::create([
                'sgrage1' => 0,
                'sgrage2' => 0,
                'sg' => 0,
                'ser' => 0,
                'see' => 0,
                'deduction' => $request->deduction_id,
            ]);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created deduction table row: %s.',
                    $this->describeDeductionTableRow($row)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Deduction table row created!',
                'data' => $row,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateDeductionTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update deduction table'), 403);

        $row = DeductionTableModel::find($request->id);
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        $old = $row->getOriginal();

        $row->update([
            'sgrage1' => $request->sgrage1,
            'sgrage2' => $request->sgrage2,
            'sg' => $request->sg,
            'ser' => $request->ser,
            'see' => $request->see,
        ]);

        $this->logActivity(
            actionKey: 'update',
            activity: sprintf(
                'Updated deduction table row: %s; changes: %s.',
                $this->describeDeductionTableRow($row),
                $this->buildDeductionTableRowChangeSummary($old, $row)
            )
        );

        return response()->json(['status' => true, 'message' => 'Updated successfully']);
    }

    public function deleteDeductionTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete deduction table'), 403);

        $row = DeductionTableModel::find($request->id);
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        $rowSummary = $this->describeDeductionTableRow($row);
        $row->delete();

        $this->logActivity(
            actionKey: 'delete',
            activity: sprintf(
                'Deleted deduction table row: %s.',
                $rowSummary
            )
        );

        return response()->json(['status' => true, 'message' => 'Deleted successfully']);
    }

    public function getDeductionArrays(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view deduction array'), 403);

        $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id',
        ]);

        $deductionId = (int) $request->deduction_id;

        $rows = DB::table('taxtableno')
            ->select('noh', 'rexem', 'rstaus')
            ->where('deduction', $deductionId)
            ->orderBy('noh')
            ->get();

        if ($rows->isEmpty()) {
            return response()->json([
                'headers' => [],
                'exemptionValues' => [],
                'statusValues' => [],
            ]);
        }

        return response()->json([
            'headers' => $rows->pluck('noh')->map(fn ($n) => (string) $n)->toArray(),
            'exemptionValues' => $rows->pluck('rexem')->toArray(),
            'statusValues' => $rows->pluck('rstaus')->toArray(),
        ]);
    }

    public function postLoadDeductionArrayBracket(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view deduction array'), 403);

        $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id',
        ]);

        $deductionId = (int) $request->deduction_id;

        $brackets = DB::table('taxtablename')
            ->where('deduction', $deductionId)
            ->select('id', 'taxtitle')
            ->orderBy('id')
            ->get();

        $amounts = DB::table('taxtableamt')
            ->join('taxtablename', 'taxtableamt.taxtablename', '=', 'taxtablename.id')
            ->where('taxtablename.deduction', $deductionId)
            ->select('taxtableamt.taxtablename', 'taxtableamt.taxno', 'taxtableamt.sgamt')
            ->orderBy('taxtableamt.taxtablename')
            ->orderBy('taxtableamt.taxno')
            ->get()
            ->groupBy('taxtablename');

        $grouped = $brackets->map(function ($bracket) use ($amounts) {
            $salaries = isset($amounts[$bracket->id])
                ? $amounts[$bracket->id]->map(fn ($item) => [
                    'taxno' => (int) $item->taxno,
                    'amount' => (float) ($item->sgamt ?? 0),
                ])->values()->toArray()
                : [];

            return [
                'id' => (int) $bracket->id,
                'bracket_name' => $bracket->taxtitle,
                'salaries' => $salaries,
            ];
        });

        return response()->json($grouped->values());
    }

    public function addExemptionStatusTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('add exemption'), 403);

        try {
            $validated = $request->validate([
                'deduction' => 'required|integer|exists:deduction,id',
            ]);

            $lastNoh = TaxTableNoModel::where('deduction', $validated['deduction'])->max('noh');
            $newNoh = $lastNoh ? $lastNoh + 1 : 1;

            $record = TaxTableNoModel::create([
                'deduction' => $validated['deduction'],
                'noh' => $newNoh,
                'rexem' => 0,
                'rstaus' => 0,
            ]);

            $brackets = TaxTableNameModel::where('deduction', $validated['deduction'])->get();
            foreach ($brackets as $b) {
                TaxTableAmount::firstOrCreate([
                    'taxtablename' => $b->id,
                    'taxno' => $newNoh,
                ], [
                    'sgamt' => 0,
                ]);
            }

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created deduction exemption/status row: %s.',
                    $this->describeTaxTableNo($record)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Exemption row added!',
                'data' => $record,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function putCreateExemptionStatus(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('add exemption'), 403);

        $validated = $request->validate([
            'deduction' => 'required|integer|exists:deduction,id',
            'noh' => 'required|integer',
            'rexem' => 'nullable|numeric',
            'rstaus' => 'nullable|numeric',
        ]);

        $record = TaxTableNoModel::firstOrNew([
            'deduction' => $validated['deduction'],
            'noh' => $validated['noh'],
        ]);

        $isNew = ! $record->exists;
        $old = $record->exists ? $record->getOriginal() : [];

        if (array_key_exists('rexem', $validated)) {
            $record->rexem = $validated['rexem'];
        }

        if (array_key_exists('rstaus', $validated)) {
            $record->rstaus = $validated['rstaus'];
        }

        $record->save();

        $this->logActivity(
            actionKey: $isNew ? 'create' : 'update',
            activity: $isNew
                ? sprintf('Created deduction exemption/status row: %s.', $this->describeTaxTableNo($record))
                : sprintf(
                    'Updated deduction exemption/status row: %s; changes: %s.',
                    $this->describeTaxTableNo($record),
                    $this->buildTaxTableNoChangeSummary($old, $record)
                )
        );

        return response()->json([
            'success' => true,
            'message' => 'Record saved successfully!',
        ]);
    }

    public function createBracketFunction(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create bracket'), 403);

        try {
            $validated = $request->validate([
                'deduction' => 'required|integer|exists:deduction,id',
            ]);

            $totalExemp = TaxTableNoModel::where('deduction', $validated['deduction'])->max('noh');
            $bracketName = TaxTableNameModel::create($validated);

            if ($totalExemp > 0) {
                for ($i = 1; $i <= $totalExemp; $i++) {
                    TaxTableAmount::firstOrCreate([
                        'taxtablename' => $bracketName->id,
                        'taxno' => $i,
                    ], [
                        'sgamt' => 0,
                    ]);
                }
            }

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created deduction tax bracket: %s.',
                    $this->describeBracket($bracketName)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Bracket created successfully!',
                'data' => [
                    'bracket_id' => $bracketName->id,
                    'total_exemption' => $totalExemp,
                ],
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateBracket(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update bracket'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:taxtablename,id',
                'taxtitle' => 'required|string|max:255',
            ]);

            $bracket = TaxTableNameModel::findOrFail($validated['id']);
            $old = $bracket->getOriginal();

            $bracket->update(['taxtitle' => $validated['taxtitle']]);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated deduction tax bracket: %s; changes: %s.',
                    $this->describeBracket($bracket),
                    $this->buildBracketChangeSummary($old, $bracket)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Bracket updated successfully!',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateSalary(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update salary'), 403);

        try {
            $validated = $request->validate([
                'taxtablename' => 'required|integer|exists:taxtablename,id',
                'taxno' => 'required|integer|min:1',
                'sgamt' => 'nullable|numeric',
            ]);

            $amountRow = TaxTableAmount::query()
                ->where('taxtablename', $validated['taxtablename'])
                ->where('taxno', $validated['taxno'])
                ->first();

            if ($amountRow) {
                $oldAmount = $amountRow->sgamt;
                $amountRow->sgamt = $validated['sgamt'];
                $amountRow->save();

                $this->logActivity(
                    actionKey: 'update',
                    activity: sprintf(
                        'Updated deduction bracket salary amount: %s; amount=%s -> %s.',
                        $this->describeTaxTableAmount($amountRow),
                        $this->formatAuditValue($oldAmount),
                        $this->formatAuditValue($amountRow->sgamt)
                    )
                );
            }

            return response()->json([
                'success' => true,
                'message' => 'Salary updated successfully!',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteDeduction(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete deduction'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:deduction,id',
            ]);

            $deduction = DeductionModel::findOrFail($validated['id']);
            $deductionSummary = $this->describeDeduction($deduction);

            DeductionTableModel::where('deduction', $deduction->id)->delete();

            $bracketIds = TaxTableNameModel::where('deduction', $deduction->id)->pluck('id')->toArray();
            if (! empty($bracketIds)) {
                TaxTableAmount::whereIn('taxtablename', $bracketIds)->delete();
            }

            TaxTableNameModel::where('deduction', $deduction->id)->delete();
            TaxTableNoModel::where('deduction', $deduction->id)->delete();
            $deduction->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted deduction: %s.',
                    $deductionSummary
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'Deduction deleted successfully!',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function loadSSSTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view sss table'), 403);

        $validated = $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id',
        ]);

        $deduction = DeductionModel::select('id', 'deductype')
            ->findOrFail($validated['deduction_id']);

        if ((int) $deduction->deductype !== 3) {
            return response()->json([
                'success' => false,
                'message' => 'This deduction is not an SSS type.',
            ], 422);
        }

        $rows = DeductionTableModel::where('deduction', $validated['deduction_id'])
            ->orderBy('id')
            ->get()
            ->map(function ($row) {
                $ser = (float) ($row->ser ?? 0);
                $see = (float) ($row->see ?? 0);

                return [
                    'id' => (int) $row->id,
                    'sgrage1' => (float) ($row->sgrage1 ?? 0),
                    'sgrage2' => (float) ($row->sgrage2 ?? 0),
                    'sg' => (float) ($row->sg ?? 0),
                    'ser' => $ser,
                    'see' => $see,
                    'total' => $ser + $see,
                    'deduction' => (int) $row->deduction,
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'deduction' => $rows,
            ],
        ]);
    }

    public function createSSSTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create sss table'), 403);

        try {
            $validated = $request->validate([
                'deduction_id' => 'required|integer|exists:deduction,id',
            ]);

            $deduction = DeductionModel::select('id', 'deductype')
                ->findOrFail($validated['deduction_id']);

            if ((int) $deduction->deductype !== 3) {
                return response()->json([
                    'success' => false,
                    'message' => 'This deduction is not an SSS type.',
                ], 422);
            }

            $row = DeductionTableModel::create([
                'sgrage1' => 0,
                'sgrage2' => 0,
                'sg' => 0,
                'ser' => 0,
                'see' => 0,
                'deduction' => $validated['deduction_id'],
            ]);

            $this->logActivity(
                actionKey: 'create',
                activity: sprintf(
                    'Created SSS table row: %s.',
                    $this->describeDeductionTableRow($row, $deduction)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'SSS table row created successfully!',
                'data' => [
                    'id' => (int) $row->id,
                    'sgrage1' => (float) ($row->sgrage1 ?? 0),
                    'sgrage2' => (float) ($row->sgrage2 ?? 0),
                    'sg' => (float) ($row->sg ?? 0),
                    'ser' => (float) ($row->ser ?? 0),
                    'see' => (float) ($row->see ?? 0),
                    'total' => (float) (($row->ser ?? 0) + ($row->see ?? 0)),
                    'deduction' => (int) $row->deduction,
                ],
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function updateSSSTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update sss table'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:deductablecontri,id',
                'sgrage1' => 'nullable|numeric',
                'sgrage2' => 'nullable|numeric',
                'sg' => 'nullable|numeric',
                'ser' => 'nullable|numeric',
                'see' => 'nullable|numeric',
            ]);

            $row = DeductionTableModel::findOrFail($validated['id']);
            $old = $row->getOriginal();

            $row->update([
                'sgrage1' => $validated['sgrage1'] ?? 0,
                'sgrage2' => $validated['sgrage2'] ?? 0,
                'sg' => $validated['sg'] ?? 0,
                'ser' => $validated['ser'] ?? 0,
                'see' => $validated['see'] ?? 0,
            ]);

            $this->logActivity(
                actionKey: 'update',
                activity: sprintf(
                    'Updated SSS table row: %s; changes: %s.',
                    $this->describeDeductionTableRow($row),
                    $this->buildDeductionTableRowChangeSummary($old, $row)
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'SSS table row updated successfully!',
                'data' => [
                    'id' => (int) $row->id,
                    'sgrage1' => (float) ($row->sgrage1 ?? 0),
                    'sgrage2' => (float) ($row->sgrage2 ?? 0),
                    'sg' => (float) ($row->sg ?? 0),
                    'ser' => (float) ($row->ser ?? 0),
                    'see' => (float) ($row->see ?? 0),
                    'total' => (float) (($row->ser ?? 0) + ($row->see ?? 0)),
                    'deduction' => (int) $row->deduction,
                ],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function deleteSSSTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete sss table'), 403);

        try {
            $validated = $request->validate([
                'id' => 'required|integer|exists:deductablecontri,id',
            ]);

            $row = DeductionTableModel::findOrFail($validated['id']);
            $rowSummary = $this->describeDeductionTableRow($row);

            $row->delete();

            $this->logActivity(
                actionKey: 'delete',
                activity: sprintf(
                    'Deleted SSS table row: %s.',
                    $rowSummary
                )
            );

            return response()->json([
                'success' => true,
                'message' => 'SSS table row deleted successfully!',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: null
            );
        } catch (\Throwable) {
            // Keep logging non-blocking so deduction setup actions still work.
        }
    }

    private function describeDeduction(DeductionModel $deduction): string
    {
        $groupTo = $this->normalizeNullableInt($deduction->groupto ?? null);

        return sprintf(
            'id=%d, code=%s, name=%s, contritype=%s, deductype=%s, groupto=%s, obligatory=%s, taxable=%s, sss_contribution=%s',
            (int) $deduction->id,
            $this->formatAuditValue($deduction->code),
            $this->formatAuditValue($deduction->name),
            $this->formatAuditValue($deduction->contritype),
            $this->formatAuditValue($deduction->deductype),
            $this->formatDeductionReference($groupTo),
            $this->formatToggleValue($deduction->obliga ?? null),
            $this->formatToggleValue($deduction->taxable ?? null),
            $this->formatToggleValue($deduction->ssscon ?? null)
        );
    }

    private function buildDeductionChangeSummary(array $old, DeductionModel $deduction): string
    {
        $fields = ['code', 'name', 'contritype', 'deductype', 'obliga'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $deduction->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatDeductionFieldValue($field, $oldValue),
                    $this->formatDeductionFieldValue($field, $newValue)
                );
            }
        }

        $oldGroupTo = $this->normalizeNullableInt($old['groupto'] ?? null);
        $newGroupTo = $this->normalizeNullableInt($deduction->groupto ?? null);

        if ($oldGroupTo !== $newGroupTo) {
            $changes[] = sprintf(
                'groupto: %s -> %s',
                $this->formatDeductionReference($oldGroupTo),
                $this->formatDeductionReference($newGroupTo)
            );
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function describeDeductionTableRow(DeductionTableModel $row, ?DeductionModel $deduction = null): string
    {
        return sprintf(
            'id=%d, deduction=%s, sgrage1=%s, sgrage2=%s, sg=%s, ser=%s, see=%s',
            (int) $row->id,
            $this->formatDeductionReference($this->normalizeNullableInt($row->deduction), $deduction),
            $this->formatAuditValue($row->sgrage1),
            $this->formatAuditValue($row->sgrage2),
            $this->formatAuditValue($row->sg),
            $this->formatAuditValue($row->ser),
            $this->formatAuditValue($row->see)
        );
    }

    private function buildDeductionTableRowChangeSummary(array $old, DeductionTableModel $row): string
    {
        $fields = ['sgrage1', 'sgrage2', 'sg', 'ser', 'see'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $row->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function describeTaxTableNo(TaxTableNoModel $record): string
    {
        return sprintf(
            'id=%d, deduction=%s, noh=%s, rexem=%s, rstaus=%s',
            (int) $record->id,
            $this->formatDeductionReference($this->normalizeNullableInt($record->deduction)),
            $this->formatAuditValue($record->noh),
            $this->formatAuditValue($record->rexem),
            $this->formatAuditValue($record->rstaus)
        );
    }

    private function buildTaxTableNoChangeSummary(array $old, TaxTableNoModel $record): string
    {
        $fields = ['rexem', 'rstaus'];
        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $old[$field] ?? null;
            $newValue = $record->{$field};

            if ((string) $oldValue !== (string) $newValue) {
                $changes[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $this->formatAuditValue($oldValue),
                    $this->formatAuditValue($newValue)
                );
            }
        }

        return empty($changes)
            ? 'no field values changed'
            : implode('; ', $changes);
    }

    private function describeBracket(TaxTableNameModel $bracket): string
    {
        return sprintf(
            'id=%d, deduction=%s, title=%s',
            (int) $bracket->id,
            $this->formatDeductionReference($this->normalizeNullableInt($bracket->deduction)),
            $this->formatAuditValue($bracket->taxtitle)
        );
    }

    private function buildBracketChangeSummary(array $old, TaxTableNameModel $bracket): string
    {
        if ((string) ($old['taxtitle'] ?? null) === (string) $bracket->taxtitle) {
            return 'no field values changed';
        }

        return sprintf(
            'title: %s -> %s',
            $this->formatAuditValue($old['taxtitle'] ?? null),
            $this->formatAuditValue($bracket->taxtitle)
        );
    }

    private function describeTaxTableAmount(TaxTableAmount $row): string
    {
        $bracket = TaxTableNameModel::find($row->taxtablename);

        return sprintf(
            'bracket_id=%d, bracket_name=%s, deduction=%s, taxno=%s',
            (int) $row->taxtablename,
            $this->formatAuditValue($bracket?->taxtitle ?? 'Unknown'),
            $this->formatDeductionReference($this->normalizeNullableInt($bracket?->deduction)),
            $this->formatAuditValue($row->taxno)
        );
    }

    private function formatDeductionReference(?int $deductionId, ?DeductionModel $deduction = null): string
    {
        if ($deductionId === null || $deductionId === 0) {
            return 'null';
        }

        $deduction ??= DeductionModel::find($deductionId);

        return sprintf(
            'id=%d, code=%s, name=%s',
            $deductionId,
            $this->formatAuditValue($deduction?->code ?? 'Unknown'),
            $this->formatAuditValue($deduction?->name ?? 'Unknown')
        );
    }

    private function formatDeductionFieldValue(string $field, mixed $value): string
    {
        return match ($field) {
            'obliga', 'taxable', 'ssscon' => $this->formatToggleValue($value),
            default => $this->formatAuditValue($value),
        };
    }

    private function normalizeNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    private function formatToggleValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        return (string) $value === '1' ? 'Enabled' : 'Disabled';
    }

    private function formatAuditValue(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
