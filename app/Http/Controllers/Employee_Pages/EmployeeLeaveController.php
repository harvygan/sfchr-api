<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeLeaveController extends Controller
{
    public function index()
    {
        return view('pages.employee_page.filling.leave.index');
    }

    public function list(Request $request)
    {
        $from = $request->get('from');
        $to   = $request->get('to');

        // replace this later with your real Leave model query
        $rows = [];

        return response()->json([
            'success' => true,
            'data' => $rows
        ]);
    }

    public function create()
    {
        return view('employee_pages.filling.leave.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'date_from'   => ['required', 'date'],
            'date_to'     => ['required', 'date', 'after_or_equal:date_from'],
            'leave_day'   => ['required', 'string', 'max:50'],
            'reason'      => ['nullable', 'string', 'max:1000'],
        ]);

        // save logic here

        return redirect()
            ->route('employee_page.filling.leave.index')
            ->with('success', 'Leave application submitted successfully.');
    }
}