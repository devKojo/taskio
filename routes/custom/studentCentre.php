<?php

use App\Http\Controllers\StudentCentreController;
use Illuminate\Support\Facades\Route;


Route::resource('portal', StudentCentreController::class)->middleware(['auth']);
