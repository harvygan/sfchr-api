<?php

namespace App\Http\Controllers\Pages\Report\DtrPost;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DtrPostOvertimeSalary extends Controller
{
    /**
     * UI cutoff -> DB paytype (old system)
     * UI: 15, 30, 1530
     * DB:  1,  2,   3
     */
    private function cutoffToPaytype(?string $cutoff): ?int
    {
        if ($cutoff === null || $cutoff === '') return null;

        return match ((string)$cutoff) {
            '15'   => 1,
            '30'   => 2,
            '1530' => 3,
            '1','2','3' => (int)$cutoff, // allow old values too
            default => null,
        };
    }

    /**
     * Latest period (fallback) from emotadd
     */
    private function latestPeriod(): ?object
    {
        return DB::table('emotadd')
            ->select('payyr', 'paymon', 'paytype')
            ->whereNotNull('payyr')->where('payyr', '!=', '')
            ->whereNotNull('paymon')->where('paymon', '!=', '')
            ->whereNotNull('paytype')
            ->orderByDesc('payyr')
            ->orderByDesc('paymon')
            ->orderByDesc('paytype')
            ->first();
    }

    /**
     * Base query
     */
    private function buildQuery(?string $month, ?string $year, ?int $paytype)
    {
        return DB::table('emotadd as ot')
            ->join('employee as e', 'e.id', '=', 'ot.emid')
            // ✅ FIX: benefit has name/code, NOT bename
            ->leftJoin('benefit as b', 'b.id', '=', 'ot.benid')
            ->selectRaw("
                ot.id as ot_id,
                ot.emid,
                e.lname, e.fname, e.mname,
                ot.payeeamt,
                ot.benid,
                ot.paymon, ot.payyr, ot.paytype,
                b.code as benefit_code,
                b.name as benefit_name
            ")
            ->when($month, fn($q) => $q->where('ot.paymon', $month))
            ->when($year, fn($q) => $q->where('ot.payyr', $year))
            ->when($paytype !== null, fn($q) => $q->where('ot.paytype', $paytype))
            ->orderBy('e.lname');
    }

    /**
     * Page view (loads OT benefit list for the modal)
     */
    public function index()
    {
        // OT-related benefits (based on your seed: code like OT-... or name like Overtime...)
        $benefits = DB::table('benefit')
            ->select('id', 'code', 'name')
            ->where(function($q){
                $q->where('code', 'like', 'OT-%')
                  ->orWhere('name', 'like', 'Overtime%');
            })
            ->orderBy('name')
            ->get();

        return view('pages.report.DTRPost.OvertimeSalary', compact('benefits'));
    }

    /**
     * List JSON
     */
    public function list(Request $request)
    {
        $month   = $request->month ? str_pad((string)(int)$request->month, 2, '0', STR_PAD_LEFT) : null; // 01..12
        $year    = $request->year ? (string)(int)$request->year : null;
        $paytype = $this->cutoffToPaytype($request->cutoff);

        // Try user's filters
        $rows = $this->buildQuery($month, $year, $paytype)->get();

        // Fallback to latest existing period if empty (super helpful for “data not showing”)
        if ($rows->isEmpty()) {
            $latest = $this->latestPeriod();
            if ($latest) {
                $month   = $latest->paymon;
                $year    = $latest->payyr;
                $paytype = (int)$latest->paytype;

                $rows = $this->buildQuery($month, $year, $paytype)->get();
            }
        }

        $data = $rows->map(function($r){
            $name = trim(
                ($r->lname ?? '') . ', ' . ($r->fname ?? '') . (empty($r->mname) ? '' : ' ' . $r->mname)
            );

            return [
                'ot_id'         => $r->ot_id,
                'employee_name' => $name ?: 'N/A',
                'amount'        => (float)($r->payeeamt ?? 0),
                'benid'         => $r->benid,
                'benefit_name'  => $r->benefit_name ?: ($r->benefit_code ?: 'N/A'),
                'paymon'        => $r->paymon,
                'payyr'         => $r->payyr,
                'paytype'       => $r->paytype,
            ];
        });

        return response()->json([
            'status' => true,
            'data'   => $data,
            'used'   => ['month'=>$month, 'year'=>$year, 'paytype'=>$paytype],
        ]);
    }

    /**
     * Download CSV (same filter + fallback behavior)
     */
    public function download(Request $request)
    {
        $month   = $request->month ? str_pad((string)(int)$request->month, 2, '0', STR_PAD_LEFT) : null;
        $year    = $request->year ? (string)(int)$request->year : null;
        $paytype = $this->cutoffToPaytype($request->cutoff);

        $rows = $this->buildQuery($month, $year, $paytype)->get();

        if ($rows->isEmpty()) {
            $latest = $this->latestPeriod();
            if ($latest) {
                $month   = $latest->paymon;
                $year    = $latest->payyr;
                $paytype = (int)$latest->paytype;
                $rows = $this->buildQuery($month, $year, $paytype)->get();
            }
        }

        return response()->streamDownload(function () use ($rows) {
            $h = fopen('php://output', 'w');
            fputcsv($h, ['Employee Name', 'Amount', 'Benefits', 'Month', 'Year', 'Cutoff']);

            foreach ($rows as $r) {
                $name = trim(
                    ($r->lname ?? '') . ', ' . ($r->fname ?? '') . (empty($r->mname) ? '' : ' ' . $r->mname)
                );

                fputcsv($h, [
                    $name ?: 'N/A',
                    number_format((float)($r->payeeamt ?? 0), 2),
                    $r->benefit_name ?: ($r->benefit_code ?: 'N/A'),
                    $r->paymon ?? '',
                    $r->payyr ?? '',
                    $r->paytype ?? '',
                ]);
            }

            fclose($h);
        }, 'DTR_Overtime.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * ✅ Update OT row (EDIT/SAVE from modal)
     */
    public function update(Request $request)
    {
        $v = Validator::make($request->all(), [
            'id'     => ['required','integer'],
            'benid'  => ['nullable','integer'],
            'amount' => ['required','numeric'],
            'month'  => ['nullable'], // allow empty (will keep old)
            'year'   => ['nullable'],
            'cutoff' => ['nullable'],
        ]);

        if ($v->fails()) {
            return response()->json(['success'=>false,'message'=>$v->errors()->first()], 422);
        }

        $id = (int)$request->id;

        $row = DB::table('emotadd')->where('id', $id)->first();
        if (!$row) {
            return response()->json(['success'=>false,'message'=>'Record not found.'], 404);
        }

        $month = $request->month !== null && $request->month !== ''
            ? str_pad((string)(int)$request->month, 2, '0', STR_PAD_LEFT)
            : $row->paymon;

        $year = $request->year !== null && $request->year !== ''
            ? (string)(int)$request->year
            : $row->payyr;

        $paytype = $request->cutoff !== null && $request->cutoff !== ''
            ? $this->cutoffToPaytype($request->cutoff)
            : (int)$row->paytype;

        DB::table('emotadd')
            ->where('id', $id)
            ->update([
                'payeeamt' => $request->amount,
                'benid'    => $request->benid ?: null,

                // keep both sets consistent (your table has paymon/payyr/paytype AND monot/yrot/typeot)
                'paymon'   => $month,
                'payyr'    => $year,
                'paytype'  => $paytype,

                'monot'    => $month,
                'yrot'     => $year,
                'typeot'   => $paytype,
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Overtime updated successfully.',
        ]);
    }

    /**
     * ✅ Delete OT row (REAL delete from DB)
     */
    public function delete(Request $request)
    {
        $id = (int)$request->id;

        $exists = DB::table('emotadd')->where('id', $id)->exists();
        if (!$exists) {
            return response()->json(['success'=>false,'message'=>'Record not found.'], 404);
        }

        DB::table('emotadd')->where('id', $id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Overtime deleted successfully.',
        ]);
    }
}