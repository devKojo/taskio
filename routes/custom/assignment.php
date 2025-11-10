<?php


use App\Http\Controllers\AssignmentController;
use App\Http\Middleware\HandleUserAdmin;
use Illuminate\Support\Facades\Route;

Route::resource('assignments', AssignmentController::class)->middleware(['auth', HandleUserAdmin::class]);
