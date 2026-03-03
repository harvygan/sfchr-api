<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Models\SalaryGrade;
use App\Models\BenefitModel;
use App\Models\SalaryGradeBenefit;

class SalaryGradeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }


    public function index()
    {
        abort_unless(auth()->user()?->can('view salarygrade'), 403);

        return view('pages.setup.salarygrade.index');
    }

    /* =========================
       LOAD TABLE
    ========================== */
    public function loadSalaryGrade()
    {
        abort_unless(auth()->user()?->can('view salarygrade'), 403);

        $rows = SalaryGrade::orderBy('id', 'asc')->get();

        return response()->json([
            'success' => true,
            'data' => [
                'salarygrade' => $rows
            ]
        ]);
    }

    /* =========================
       CREATE
    ========================== */
    public function createSalaryGrade(Request $request)
    {
        abort_unless(auth()->user()?->can('create salarygrade'), 403);

        $request->validate([
            'code'     => 'required|string|max:15',
            'sgamount' => 'nullable|numeric',
            'sghalf'   => 'nullable|numeric',
            'dayamt'   => 'nullable|numeric',
            'hramt'    => 'nullable|numeric',
            'mnamt'    => 'nullable|numeric',
        ]);

        $dup = SalaryGrade::where('code', $request->code)->exists();

        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => 'Salary Grade code already exists.'
            ], 409);
        }

        SalaryGrade::create([
            'code'     => $request->code,
            'sgamount' => $request->sgamount ?? 0,
            'sghalf'   => $request->sghalf ?? 0,
            'dayamt'   => $request->dayamt ?? 0,
            'hramt'    => $request->hramt ?? 0,
            'mnamt'    => $request->mnamt ?? 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Saved successfully.'
        ]);
    }

    /* =========================
       UPDATE
    ========================== */
    public function updateSalaryGrade(Request $request)
    {
        abort_unless(auth()->user()?->can('update salarygrade'), 403);

        $request->validate([
            'id'       => 'required|integer',
            'code'     => 'required|string|max:15',
            'sgamount' => 'nullable|numeric',
            'sghalf'   => 'nullable|numeric',
            'dayamt'   => 'nullable|numeric',
            'hramt'    => 'nullable|numeric',
            'mnamt'    => 'nullable|numeric',
        ]);

        $dup = SalaryGrade::where('code', $request->code)
            ->where('id', '!=', $request->id)
            ->exists();

        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => 'Salary Grade code already exists.'
            ], 409);
        }

        SalaryGrade::where('id', $request->id)->update([
            'code'     => $request->code,
            'sgamount' => $request->sgamount ?? 0,
            'sghalf'   => $request->sghalf ?? 0,
            'dayamt'   => $request->dayamt ?? 0,
            'hramt'    => $request->hramt ?? 0,
            'mnamt'    => $request->mnamt ?? 0,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Updated successfully.'
        ]);
    }

    /* =========================
       DELETE
    ========================== */
    public function deleteSalaryGrade(Request $request)
    {
        abort_unless(auth()->user()?->can('delete salarygrade'), 403);

        $request->validate([
            'id' => 'required|integer'
        ]);

        DB::beginTransaction();

        try {
            SalaryGradeBenefit::where('sgid', $request->id)->delete();
            SalaryGrade::where('id', $request->id)->delete();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Deleted successfully.'
            ]);

        } catch (\Throwable $e) {

            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Delete failed.'
            ], 500);
        }
    }

    /* =========================
       LOAD BENEFITS MODAL
    ========================== */
    public function salaryGradeBenefits($id)
    {
        abort_unless(auth()->user()?->can('view salarygradebenefits'), 403);

        $sg = SalaryGrade::find($id);

        if (!$sg) {
            return response()->json([
                'success' => false,
                'message' => 'Salary Grade not found.'
            ], 404);
        }

        $benefits = BenefitModel::select(
                'benefit.id as benid',
                'benefit.name',
                DB::raw('COALESCE(salarygradebeni.sgamnt,0) as amount')
            )
            ->leftJoin('salarygradebeni', function ($join) use ($id) {
                $join->on('salarygradebeni.benid', '=', 'benefit.id')
                     ->where('salarygradebeni.sgid', '=', $id);
            })
            ->orderBy('benefit.id', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'salarygrade' => $sg,
                'benefits' => $benefits
            ]
        ]);
    }

    /* =========================
       SAVE BENEFITS
    ========================== */
    public function updateSalaryGradeBenefits(Request $request)
    {
        abort_unless(auth()->user()?->can('update salarygradebenefits'), 403);

        $request->validate([
            'sgid' => 'required|integer',
            'items' => 'required|array',
            'items.*.benid' => 'required|integer',
            'items.*.amount' => 'nullable|numeric',
        ]);

        DB::beginTransaction();

        try {

            foreach ($request->items as $item) {

                SalaryGradeBenefit::updateOrCreate(
                    [
                        'sgid'  => $request->sgid,
                        'benid' => $item['benid']
                    ],
                    [
                        'sgamnt' => $item['amount'] ?? 0
                    ]
                );
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Benefits saved.'
            ]);

        } catch (\Throwable $e) {

            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Failed to save benefits.'
            ], 500);
        }
    }
}
