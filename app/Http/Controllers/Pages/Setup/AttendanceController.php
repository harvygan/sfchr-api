<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
        public function index(){
        return view('pages.setup.attendance.index');
    }
}
