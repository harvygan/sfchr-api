<?php

namespace App\Http\Controllers\Pages\Transactions\Schedules;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\DeductionScheduleModel;
use App\Models\DeductionModel;
use Illuminate\Support\Facades\DB;
use Exception;

class ScheduleOfDeductions extends Controller
{
    public function index(){
        abort_unless(auth()->user()?->can('transched deducsched'), 403);
        return view('pages.transaction.schedule.schedule_of_deductions');
    }

    public function load(Request $request){
        abort_unless(auth()->user()?->can('transched deducsched'), 403);
        $period = $request->period;

        $data = DeductionScheduleModel::select(
            'deducsched.id',
            'deduction.name',
            'deducsched.econtri',
            'deducsched.emcontri'
        )
            ->join('deduction', 'deduction.id', '=', 'deducsched.deducid')
            ->where('deducsched.schedtype', $period)
            ->orderBy('deduction.name', 'asc')
            ->get();

        $mapped = collect($data)->map(function ($r) {
            return [
                'id'   => $r->id,
                'name' => $r->name ?? '',
                'eme'  => (string) ($r->econtri ?? 100),
                'emr'  => (string) ($r->emcontri ?? 100),
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $mapped
            ]
        ]);

    }

    public function options(Request $request){
        abort_unless(auth()->user()?->can('transched deducsched add'), 403);

        $data = DeductionModel::select(
            'id',
            'code',
            'name'
        )
        ->whereNotNull('id')
        ->orderBy('name')
        ->get();

        $mapped = collect($data)->map(function ($r) {
            return [
                'id'   => $r->id,
                'code' => $r->code ?? '',
                'name'  => $r->name ?? '',
            ];
        });
        
        return response()->json([
            'status' => true,
            'data'   => [
                'list' => $mapped
            ]
        ]);

    }

    public function add(Request $request){
        abort_unless(auth()->user()?->can('transched deducsched add'), 403);
        $id = $request->deduction_id;
        $period = $request->period;

        if(!$id){
            return response()->json([
                'status'  => false,
                'message' => 'Deduction ID is missing.',
            ]);
        }

        $exist = DeductionScheduleModel::where([
            ['deducid', '=', $id],
            ['schedtype', '=', $period]
        ])->exists();

        if($exist){
            return response()->json([
                'status'  => false,
                'message' => 'Deduction is already exist.',
            ]);
        }

        $status = DeductionScheduleModel::create([
            'deducid'=>$id,
            'schedtype'=>$period,
            'econtri'=> 0,
            'emcontri'=>0
        ]);

        if($status){
            return response()->json([
            'status'  => true,
            'message' => 'Deduction added successfully.',
        ]);
        }

        return response()->json([
            'status'  => false,
            'message' => 'Something went wrong.',
        ]);

    }

    public function saveRate(Request $request){
        abort_unless(auth()->user()?->can('transched deducsched upd'), 403);
        $id  = $request->id;
        $eme = $request->eme;
        $emr = $request->emr;

        if (!$id) {
            return response()->json([
                'status' => false,
                'message' => 'Schedule ID is missing.',
            ]);
        }

        try {
            $status = DeductionScheduleModel::where('id', $id)
                ->update([
                    'econtri'  => $eme,
                    'emcontri' => $emr
                ]);

            if ($status) {
                return response()->json([
                    'status'  => true,
                    'message' => 'Rate updated successfully.',
                ]);
            }

            return response()->json([
                'status'  => false,
                'message' => 'No changes were made. The values may be the same.',
            ]);

        } catch (Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Error: ' . $e->getMessage(),
            ]);
        }

    } 

    public function deleteRow($id){
        abort_unless(auth()->user()?->can('transched deducsched del'), 403);
        try{

            if(!$id){
                return response()->json([
                    'status'  => false,
                    'message' => 'ID is missing',
                ]);
            }

            $status = DeductionScheduleModel::where('id', $id)
            ->delete();

            if($status){
                return response()->json([
                    'status'  => true,
                    'message' => 'Deleted successfully',
                ]);
            }

            return response()->json([
                'status'  => false,
                'message' => 'Failed to delete',
            ]);

        } catch (Exception $e) {
            return response()->json([
                'status'  => false,
                'message' => 'Error: ' . $e->getMessage(),
            ]);
        }

        
    }


}
    // Route::resource('schedule_of_deductions', ScheduleOfDeductions::class);
    // Route::get('schedule_of_deductions/load', [ScheduleOfDeductions::class, 'load'])->name('schedule_of_deductions.load');
    // Route::get('schedule_of_deductions/options', [ScheduleOfDeductions::class, 'options'])->name('schedule_of_deductions.options');
    // Route::post('schedule_of_deductions/add', [ScheduleOfDeductions::class, 'add'])->name('schedule_of_deductions.add');
    // Route::post('schedule_of_deductions/rate', [ScheduleOfDeductions::class, 'saveRate'])->name('schedule_of_deductions.save-rate');
    // Route::delete('schedule_of_deductions/delete/{id}', [ScheduleOfDeductions::class, 'deleteRow'])->name('schedule_of_deductions.delete');
