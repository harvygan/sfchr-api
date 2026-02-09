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

     public function loadBranch(): JsonResponse
    {

        $branches = ComBranch::with('head')->get();

        return response()->json([
            'status' => true,
            'code'   => 200,
            'data'   => [
            'branches' => $branches
            ]
        ]);
    }

}
