<?php

namespace App\Http\Controllers\Pages\Transactions\DailyTimeRecord;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DtrLateRecordController extends Controller
{
    public function index()
    {
        $branches = DB::table('combranch')->orderBy('name')->get();
        $departments = DB::table('comoffice')->orderBy('name')->get();

        return view('pages.transaction.daily_time_record.late_record', compact([
            'branches', 'departments'
        ]));
    }

public function load(Request $request)
{
    $branch     = $request->branch ?? null;
    $department = $request->department ?? null;
    $month      = $request->month;
    $year       = $request->year;
    $cutoff     = $request->cutoff ?? 1;

    // Determine cutoff period
    if ($cutoff == 1) {
        $startDay = 1;
        $endDay   = 15;
    } else if ($cutoff == 2) {
        $startDay = 16;
        $endDay   = cal_days_in_month(CAL_GREGORIAN, $month, $year);
    }

    // Build the SQL query
$sql = "
SELECT 
    em.id AS emp_id,
    CONCAT(em.lname, ', ', em.fname, ' ', em.mname) AS emp_name,
    
    COALESCE(SUM(et.nlateam + et.nlateoutam + et.nlatepm + et.nlateoutpm),0) AS total_late_minutes,
    
    MAX(COALESCE(lr.total_late,0)) AS total_accum_late,
    MAX(COALESCE(lrp.total_posted_late,0)) AS total_posted_late,
    MAX(COALESCE(lr.total_late,0)) - MAX(COALESCE(lrp.total_posted_late,0)) AS acc_late_minutes

FROM employee AS em

LEFT JOIN evaltime AS et 
    ON et.emdtrid = em.dtrid
    AND YEAR(et.ddate) = ?
    AND MONTH(et.ddate) = ?
    AND DAY(et.ddate) BETWEEN ? AND ?

LEFT JOIN (
    SELECT emid, SUM(nolate) AS total_late
    FROM laterecord
    WHERE recyr = ?
    GROUP BY emid
) lr ON lr.emid = em.dtrid

LEFT JOIN (
    SELECT emid, SUM(nolate) AS total_posted_late
    FROM laterecordpost
    WHERE recyr = ?
    GROUP BY emid
) lrp ON lrp.emid = em.dtrid

WHERE 1=1
";

    // Parameters for the placeholders
    $params = [$year, $month, $startDay, $endDay, $year, $year];

    // Apply optional filters
    if ($branch) {
        $sql .= " AND em.branch = ? ";
        $params[] = $branch;
    }
    if ($department) {
        $sql .= " AND em.dept = ? ";
        $params[] = $department;
    }

    $sql .= " GROUP BY em.id, em.lname, em.fname, em.mname
              ORDER BY em.lname, em.fname ";

    // Execute query
    $employees = DB::select($sql, $params);

    // Format minutes to 0d 0h 0m style
    $formatted = collect($employees)->map(function($r) {
        return [
            'emp_id'    => $r->emp_id,
            'name'      => $r->emp_name,
            'no_late'   => $this->formatMinutes($r->total_late_minutes),
            'post_late' => $this->formatMinutes($r->total_posted_late),
            'acc_late'  => $this->formatMinutes($r->acc_late_minutes),
        ];
    });

    return response()->json([
        'status' => true,
        'list'   => $formatted
    ]);
}

/**
 * Convert minutes into 0d 0h 0m format (like old PHP gdayhrmin)
 */
private function formatMinutes($minutes)
{
    $minutes = (int)$minutes;
    if ($minutes <= 0) return '0d 0h 0m';

    $days = floor($minutes / 480);
    $hours = floor(($minutes - ($days * 480)) / 60);
    $mins = $minutes - ($days * 480) - ($hours * 60);

    if($days > 0) return "{$days}d {$hours}h {$mins}m";
    if($hours > 0) return "{$hours}h {$mins}m";
    if($mins > 0) return "{$mins}m";
    return '0d 0h 0m';
}
}