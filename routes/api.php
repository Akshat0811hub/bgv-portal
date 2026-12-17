<?php

use App\Http\Controllers\HrmsController;
use Illuminate\Support\Facades\Route;

Route::post('/hrms/candidates', [HrmsController::class, 'import'])
    ->middleware('throttle:hrms-import')->name('hrms.import');
