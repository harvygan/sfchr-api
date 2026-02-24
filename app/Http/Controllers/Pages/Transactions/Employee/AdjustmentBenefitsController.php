<?php

namespace App\Http\Controllers\Pages\Transactions\Employee;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdjustmentBenefitsController extends Controller
{
    public function index()
    {
        return view('pages.transaction.employee.adjustment_benefits');
    }

    public function list(Request $request)
    {
        try {
            $month  = $request->month ?? null;
            $year   = $request->year ?? null;
            $period = $request->period ?? null;

            $query = DB::table('adjustment_benefits as ab')
                ->leftJoin('employees as e', 'e.id', '=', 'ab.employee_id')
                ->select(
                    'ab.id',
                    'ab.amount',
                    'ab.benefit as benefit_name',
                    'ab.month',
                    'ab.year',
                    'ab.period',
                    'e.id as employee_id',
                    'e.name as employee_name',
                    'e.code as employee_code'
                );

            if ($month) {
                $query->where('ab.month', $month);
            }
            if ($year) {
                $query->where('ab.year', $year);
            }
            if ($period) {
                $query->where('ab.period', $period);
            }

            $benefits = $query->orderBy('ab.id', 'desc')->get();

            return response()->json([
                'data' => $benefits->map(function($r){
                    return [
                        'id' => $r->id ?? '',
                        'employee_id' => $r->employee_id ?? '',
                        'employee_name' => $r->employee_name ?? '',
                        'employee_code' => $r->employee_code ?? '',
                        'amount' => $r->amount ?? 0,
                        'benefit' => $r->benefit_name ?? '',
                        'month' => $r->month ?? '',
                        'year' => $r->year ?? '',
                        'period' => $r->period ?? '',
                    ];
                })
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], 500);
        }
    }

}
