<?php


use App\Http\Controllers\BulkActionController;
use App\Http\Controllers\ClassGroupController;
use \App\Http\Controllers\StudentController;
use App\Http\Middleware\HandleUserAdmin;
use Illuminate\Support\Facades\Route;


Route::resource('classes', ClassGroupController::class)->middleware(['auth', HandleUserAdmin::class]);
Route::put('/classes/{classGroup}/assign', [BulkActionController::class, 'bulkEnrolStudents'])
    ->middleware(['auth', HandleUserAdmin::class]);



