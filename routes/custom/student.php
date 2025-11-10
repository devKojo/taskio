<?php

use \App\Http\Controllers\StudentController;
use App\Http\Middleware\HandleUserAdmin;
use Illuminate\Support\Facades\Route;


Route::resource('students', StudentController::class)->middleware(['auth', HandleUserAdmin::class]);;
