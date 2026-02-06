<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use App\Models\ComBranch;

class BranchController extends Controller
{
      public function index(){
            return view('pages.setup.branch');
        }


     public function getBranches(): JsonResponse
        {
    return response()->json([
        'status' => 200,
        'message' => 'Branch List',
        'data' => ComBranch::all(),
    ]);
            }

}
