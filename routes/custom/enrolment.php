<?php

use App\Http\Controllers\EnrolmentController;
use App\Http\Middleware\HandleUserAdmin;
use Illuminate\Support\Facades\Route;

Route::resource('enrolment', EnrolmentController::class)->middleware(['auth', HandleUserAdmin::class]);

