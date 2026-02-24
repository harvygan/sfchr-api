<?php

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrFillingTravelOrderController extends Controller
{
    /**
     * List travel orders with optional filters (AJAX / JSON)
     */
    public function list(Request $request)
    {
        $query = DB::table('travel_orders');

        // Filter by date range safely
        if (!empty($request->date_from)) {
            $query->whereDate('date_filed', '>=', $request->date_from);
        }

        if (!empty($request->date_to)) {
            $query->whereDate('date_filed', '<=', $request->date_to);
        }

        // Filter by branch if provided
        if (!empty($request->branch)) {
            $query->where('branch', $request->branch);
        }

        // Filter by department if provided
        if (!empty($request->department)) {
            $query->where('department', $request->department);
        }

        // Filter by employee name safely
        if (!empty($request->employee)) {
            $query->where('employee_name', 'like', '%' . $request->employee . '%');
        }

        // Fetch results
        $data = $query->orderBy('date_filed', 'desc')->get();

        return response()->json([
            'data' => $data ?? []
        ]);
    }
}
