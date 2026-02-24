<?php

namespace App\Http\Controllers\Pages\Report;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;

use App\Models\ComBranch;
use App\Models\DepartmentModel;

class ContributionReportController extends Controller
{
    public function index(){

        $branches = ComBranch::orderBy('name', 'asc')->get();
        $departments = DepartmentModel::orderBy('name', 'asc')->get();

        return view('pages.report.contribution.contribution', compact('branches', 'departments'));
    }

    public function list(){

    }

    public function download(){

    }

}
