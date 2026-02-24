<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Pages\Setup\BranchController;


Route::get('/branches', [BranchController::class, 'getBranches'])
    ->name('api.branches.index');