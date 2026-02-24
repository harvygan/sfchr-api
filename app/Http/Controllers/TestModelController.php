<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\DeductionMemberModel;
use App\Models\DeductionModel;

class TestModelController extends Controller
{
    public function index(){
        return DeductionModel::count();
    }   
}
