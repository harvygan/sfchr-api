<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\System\LogHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;
use App\Models\DeductionModel;
use App\Models\DeductionTableModel;
use App\Models\TaxTableNoModel;
use App\Models\TaxTableNameModel;
use App\Models\TaxTableAmount;
use Illuminate\Support\Facades\DB;

class DeductionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        abort_unless(auth()->user()?->can('view deduction'), 403);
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
            'code'   => 200,
            'data'   => [
                'deduction' => $deduction
            ]
        ]);
    }

    public function updateContributionDeduction(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update contribution deduction'), 403);

        $request->validate([
            'id'    => 'required|integer|exists:deduction,id',
            'field' => 'required|string',
            'value' => 'required|in:0,1',
        ]);

        $allowed = ['obliga', 'taxable', 'ssscon'];
        if (!in_array($request->field, $allowed)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Field not allowed'
            ], 400);
        }

        $deduction = DeductionModel::findOrFail($request->id);
        $deduction->{$request->field} = $request->value;
        $deduction->save();

        LogHistory::create([
            'uid'      => Auth::id(),
            'activity' => Auth::user()->name . ": Update deduction field "
                . $request->field . " to " . $request->value
                . " (Deduction ID: " . $deduction->id . ")",
            'logdate'  => now(),
            'actionType' => "Update"
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Field updated successfully',
            'field'   => $request->field,
            'value'   => $request->value,
        ]);
    }

    public function createDeduction(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create deduction'), 403);

        try {
            $validated = $request->validate([
                'code'      => 'required|string|max:255',
                'name'      => 'required|string|max:255',
                'contritype'=> 'nullable|in:1,2', // ✅ ADD
                'deductype' => 'nullable|in:0,1,2,3,4',
                'groupto'   => 'nullable|in:0,1,2,3,4',
                'obliga'    => 'nullable|in:0,1',
            ]);

            if (DeductionModel::where('code', $validated['code'])->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Deduction code already exists.',
                ], 200);
            }

            // ✅ defaults
            $validated['contritype'] = $validated['contritype'] ?? 1; // default Monthly
            $validated['deductype']  = $validated['deductype'] ?? 0;
            $validated['groupto']    = $validated['groupto'] ?? 0;
            $validated['obliga']     = $validated['obliga'] ?? 0;

            $deduction = DeductionModel::create($validated);

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Created Deduction: ID={$deduction->id}, Code={$deduction->code}",
                'logdate'    => now(),
                'actionType' => "Create"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Deduction created successfully!',
                'data'    => $deduction
            ], 201);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors()
            ], 422);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    public function updateDeduction(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update deduction'), 403);

        try {
            $request->merge([
                'contritype' => $request->contritype ?: null,
                'deductype'  => $request->deductype ?: null,
                'groupto'    => $request->groupto ?: null,
                'obliga'     => $request->obliga ?? 0,
            ]);

            $validated = $request->validate([
                'id'        => 'required|integer|exists:deduction,id',
                'code'      => 'required|string|max:255',
                'name'      => 'required|string|max:255',
                'contritype'=> 'nullable|in:1,2', // ✅ ADD
                'deductype' => 'nullable|in:0,1,2,3,4',
                'groupto'   => 'nullable|in:0,1,2,3,4',
                'obliga'    => 'nullable|in:0,1',
            ]);

            $exists = DeductionModel::where('code', $validated['code'])
                ->where('id', '!=', $validated['id'])
                ->exists();

            if ($exists) {
                return response()->json([
                    'success' => false,
                    'message' => 'Deduction code already exists.'
                ], 409);
            }

            $deduction = DeductionModel::findOrFail($validated['id']);
            $oldData = $deduction->getOriginal();

            // ✅ if user didn't pick contritype, keep old
            $contritypeToSave = $validated['contritype'] ?? $deduction->contritype ?? 1;

            $deduction->update([
                'code'      => $validated['code'],
                'name'      => $validated['name'],
                'contritype'=> $contritypeToSave, // ✅ ADD
                'deductype' => $validated['deductype'],
                'groupto'   => $validated['groupto'],
                'obliga'    => $validated['obliga'],
            ]);

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Updated Deduction: ID={$deduction->id}, Old=" .
                    json_encode($oldData, JSON_UNESCAPED_UNICODE) . ", New=" .
                    json_encode($deduction->getAttributes(), JSON_UNESCAPED_UNICODE),
                'logdate'    => now(),
                'actionType' => "Update"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Deduction updated successfully!',
                'data'    => $deduction
            ], 200);

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors'  => $e->errors()
            ], 422);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage()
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
            ]
        ]);
    }



    public function loadMonthlyShcedule(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view deduction'), 403);

        $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id'
        ]);

        $d = DeductionModel::select('id','deductype')->findOrFail($request->deduction_id);

        if (!in_array((int)$d->deductype, [1,2], true)) {
            return response()->json([
                'success' => false,
                'message' => 'This deduction is not a monthly-table type.'
            ], 422);
        }

        $deduction = DeductionTableModel::where('deduction', $request->deduction_id)
            ->orderBy('id')
            ->get();

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
                'deduction' => $deduction
            ]
        ]);
    }

    public function createDeductionTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('create deduction table'), 403);

        try {
            $request->validate([
                'deduction_id' => 'required|integer|exists:deduction,id'
            ]);

            $row = DeductionTableModel::create([
                'sgrage1'   => 0,
                'sgrage2'   => 0,
                'sg'        => 0,
                'ser'       => 0,
                'see'       => 0,
                'deduction' => $request->deduction_id,
            ]);

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Created Deduction Table Row: ID={$row->id}, Deduction={$row->deduction}",
                'logdate'    => now(),
                'actionType' => "Create"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Deduction table row created!',
                'data'    => $row
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    public function updateDeductionTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update deduction table'), 403);

        $row = DeductionTableModel::find($request->id);
        if (!$row) return response()->json(['status' => false, 'message' => 'Not found'], 404);

        $old = $row->getOriginal();

        $row->update([
            'sgrage1' => $request->sgrage1,
            'sgrage2' => $request->sgrage2,
            'sg'      => $request->sg,
            'ser'     => $request->ser,
            'see'     => $request->see,
        ]);

        LogHistory::create([
            'uid'        => auth()->id(),
            'activity'   => "Updated Deduction Table Row: ID={$row->id}, Old=" . json_encode($old) . ", New=" . json_encode($row->getAttributes()),
            'logdate'    => now(),
            'actionType' => "Update"
        ]);

        return response()->json(['status' => true, 'message' => 'Updated successfully']);
    }

    public function deleteDeductionTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('delete deduction table'), 403);

        $row = DeductionTableModel::find($request->id);
        if (!$row) return response()->json(['status' => false, 'message' => 'Not found'], 404);

        $old = $row->getOriginal();
        $row->delete();

        LogHistory::create([
            'uid'        => auth()->id(),
            'activity'   => "Deleted Deduction Table Row: ID={$request->id}, Old=" . json_encode($old),
            'logdate'    => now(),
            'actionType' => "Delete"
        ]);

        return response()->json(['status' => true, 'message' => 'Deleted successfully']);
    }

    public function getDeductionArrays(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view deduction array'), 403);

        $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id'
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
            'headers' => $rows->pluck('noh')->map(fn($n) => (string)$n)->toArray(),
            'exemptionValues' => $rows->pluck('rexem')->toArray(),
            'statusValues' => $rows->pluck('rstaus')->toArray(),
        ]);
    }

    public function postLoadDeductionArrayBracket(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('view deduction array'), 403);

        $request->validate([
            'deduction_id' => 'required|integer|exists:deduction,id'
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
                ? $amounts[$bracket->id]->map(fn($item) => [
                    'taxno'   => (int) $item->taxno,
                    'amount'  => (float) ($item->sgamt ?? 0),
                ])->values()->toArray()
                : [];

            return [
                'id'           => (int) $bracket->id,
                'bracket_name' => $bracket->taxtitle,
                'salaries'     => $salaries,
            ];
        });

        return response()->json($grouped->values());
    }

    /**
     * ✅ FIX: When adding a new NOH, also create missing taxtableamt rows
     * for all existing brackets (so table won’t be empty).
     */
    public function addExemptionStatusTable(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('add exemption'), 403); 

        try {
            $validated = $request->validate([
                'deduction' => 'required|integer|exists:deduction,id',
            ]);

            $lastNoh = TaxTableNoModel::where('deduction', $validated['deduction'])->max('noh');
            $newNoh  = $lastNoh ? $lastNoh + 1 : 1;

            $record = TaxTableNoModel::create([
                'deduction' => $validated['deduction'],
                'noh'       => $newNoh,
                'rexem'     => 0,
                'rstaus'    => 0,
            ]);

            // ✅ create taxtableamt for ALL existing brackets
            $brackets = TaxTableNameModel::where('deduction', $validated['deduction'])->get();
            foreach ($brackets as $b) {
                TaxTableAmount::firstOrCreate([
                    'taxtablename' => $b->id,
                    'taxno'        => $newNoh,
                ], [
                    'sgamt' => 0
                ]);
            }

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Created TaxTableNo: Deduction={$record->deduction}, NOH={$record->noh}",
                'logdate'    => now(),
                'actionType' => "Create"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Exemption row added!',
                'data'    => $record
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    public function putCreateExemptionStatus(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('add exemption'), 403); 

        $validated = $request->validate([
            'deduction' => 'required|integer|exists:deduction,id',
            'noh'       => 'required|integer',
            'rexem'     => 'nullable|numeric',
            'rstaus'    => 'nullable|numeric',
        ]);

        $record = TaxTableNoModel::firstOrNew([
            'deduction' => $validated['deduction'],
            'noh'       => $validated['noh'],
        ]);

        if (array_key_exists('rexem', $validated)) $record->rexem = $validated['rexem'];
        if (array_key_exists('rstaus', $validated)) $record->rstaus = $validated['rstaus'];

        $record->save();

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
                        'taxno'        => $i
                    ], [
                        'sgamt' => 0
                    ]);
                }
            }

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Created Tax Bracket: Deduction={$validated['deduction']}, BracketID={$bracketName->id}",
                'logdate'    => now(),
                'actionType' => "Create"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Bracket created successfully!',
                'data'    => [
                    'bracket_id'      => $bracketName->id,
                    'total_exemption' => $totalExemp
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function updateBracket(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update bracket'), 403);

        try {
            $validated = $request->validate([
                'id'       => 'required|integer|exists:taxtablename,id',
                'taxtitle' => 'required|string|max:255',
            ]);

            DB::table('taxtablename')
                ->where('id', $validated['id'])
                ->update(['taxtitle' => $validated['taxtitle']]);

            LogHistory::create([
                'uid'        => auth()->id(),
                'activity'   => "Updated Bracket: ID={$validated['id']}, New Title={$validated['taxtitle']}",
                'logdate'    => now(),
                'actionType' => "Update"
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Bracket updated successfully!',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    public function updateSalary(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->can('update salary'), 403);

        try {
            $validated = $request->validate([
                'taxtablename' => 'required|integer|exists:taxtablename,id',
                'taxno'        => 'required|integer|min:1',
                'sgamt'        => 'nullable|numeric',
            ]);

            $query = DB::table('taxtableamt')
                ->where('taxtablename', $validated['taxtablename'])
                ->where('taxno', $validated['taxno']);

            if ($query->exists()) {
                $query->update(['sgamt' => $validated['sgamt']]);

                LogHistory::create([
                    'uid'        => auth()->id(),
                    'activity'   => "Updated Salary: BracketID={$validated['taxtablename']}, TaxNo={$validated['taxno']}, Amount={$validated['sgamt']}",
                    'logdate'    => now(),
                    'actionType' => "Update"
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Salary updated successfully!',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Something went wrong!',
                'error'   => $e->getMessage(),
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

        // keep original for logs
        $old = $deduction->getOriginal();

        // optional: delete related tables first (avoid FK constraint issues)
        DeductionTableModel::where('deduction', $deduction->id)->delete();

        // TAX tables cleanup (if your system uses these relations)
        // delete amounts for brackets first
        $bracketIds = TaxTableNameModel::where('deduction', $deduction->id)->pluck('id')->toArray();
        if (!empty($bracketIds)) {
            TaxTableAmount::whereIn('taxtablename', $bracketIds)->delete();
        }
        TaxTableNameModel::where('deduction', $deduction->id)->delete();
        TaxTableNoModel::where('deduction', $deduction->id)->delete();

        // delete main deduction
        $deduction->delete();

        LogHistory::create([
            'uid'        => auth()->id(),
            'activity'   => "Deleted Deduction: ID={$validated['id']}, Old=" . json_encode($old, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'logdate'    => now(),
            'actionType' => "Delete"
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Deduction deleted successfully!',
        ], 200);

    } catch (ValidationException $e) {
        return response()->json([
            'success' => false,
            'message' => 'Validation failed',
            'errors'  => $e->errors()
        ], 422);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => 'Something went wrong!',
            'error'   => $e->getMessage()
        ], 500);
    }
}

}
