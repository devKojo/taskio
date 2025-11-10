<?php

use App\Http\Controllers\BulkActionController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\HandleUserAdmin;
use Illuminate\Support\Facades\Route;


Route::resource('users', UserController::class)->middleware(['auth', HandleUserAdmin::class]);
Route::post('users/bulk/delete', [BulkActionController::class, 'bulkDeleteUsers'])->middleware(['auth', HandleUserAdmin::class]);
