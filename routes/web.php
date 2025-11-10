<?php

use App\Http\Middleware\HandleUserAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::get('dashboard', function () {
    return Inertia::render('custom/Dashboard');
})->middleware(['auth', 'verified', HandleUserAdmin::class])->name('dashboard');





require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__ . '/custom/user.php';
require __DIR__ . '/custom/student.php';
require __DIR__ . '/custom/classGroup.php';
require __DIR__ . '/custom/test.php';
require __DIR__ . '/custom/enrolment.php';
require __DIR__ . '/custom/assignment.php';
require __DIR__ . '/custom/assignmentDocument.php';
require __DIR__ . '/custom/studentCentre.php';
