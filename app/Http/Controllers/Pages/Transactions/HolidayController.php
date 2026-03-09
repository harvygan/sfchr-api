<?php

namespace App\Http\Controllers\Pages\Transactions;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class HolidayController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->can('transother holiday'), 403);
        return view('pages.transaction.holiday');
    }
    public function branches(){

        $data = DB::table('combranch')
        ->orderBy('name')
        ->get();

        return response()->json([
            'status' => true,
            'data'   => $data
        ]);

    }

    public function load(Request $request){
        abort_unless(auth()->user()?->can('transother holiday'), 403);
        $year = $request->year;

        $query = DB::table('holiday as h')
            ->join('combranch as b', 'b.id', '=', 'h.branchhol')
            ->select(
                'h.id as id',
                'h.typehol AS type',
                'h.ddate AS date',
                'h.title AS description',
                'b.name AS branch',
                'b.id AS branchis'
            )
            ->orderBy('h.ddate');

        if (!empty($year)) {
            $query->whereYear('h.ddate', $year);
        }

        $data = $query->get();

        return response()->json([
            'status' => true,
            'data' => $data
        ]);

    }

    public function add(Request $request){
        abort_unless(auth()->user()?->can('transother holiday add'), 403);

        $request->validate([
            'description'   => 'required|string|max:255',
            'type'          => 'required|integer',
            'branch'        => 'required|integer',
            'holiday_date'  => 'required|date'
        ]);

        $stmt = DB::table('holiday')
        ->insert([
            'ddate'=> $request->holiday_date,
            'typehol'=> $request->type,
            'branchhol'=> $request->branch,
            'title'=> $request->description
        ]);


        return response()->json([
            'status' => true,
            'message' => 'Holiday added successfully'
        ]);

    }

    public function save(Request $request){
        abort_unless(auth()->user()?->can('transother holiday upd'), 403);

        $request->validate([
            'id'            => 'required|integer',
            'description'   => 'required|string|max:255',
            'type'          => 'required|integer',
            'branch'        => 'required|integer',
            'holiday_date'  => 'required|date'
        ]);

        DB::table('holiday')
        ->where('id', $request->id)
        ->update([
            'ddate'      => $request->holiday_date,
            'typehol'    => $request->type,
            'branchhol'  => $request->branch,
            'title'      => $request->description
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Holiday added successfully'
        ]);

    }

    public function destroy(Request $request){
        abort_unless(auth()->user()?->can('transother holiday del'), 403);

        $request->validate([
            'id' => 'required|integer'
        ]);

        DB::table("holiday")
        ->where('id', $request->id)
        ->delete();


    }

}
