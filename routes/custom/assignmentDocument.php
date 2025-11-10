<?php


use App\Http\Controllers\Api\AssignmentDocumentController;
use App\Http\Controllers\StudentSubmissionController;
use App\Http\Middleware\HandleUserAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', HandleUserAdmin::class])->group(function () {

    // Assignment documents (docs) - RESTful-ish endpoints
    Route::get('/assignments/docs', [AssignmentDocumentController::class, 'index']);
    Route::post('/assignments/docs', [AssignmentDocumentController::class, 'store']);        // server-side upload (optional)
    Route::delete('/assignments/docs/{assignment}', [AssignmentDocumentController::class, 'destroy']);

    // Presigned (direct-to-S3) upload flow
    Route::post('/assignments/docs/presign', [AssignmentDocumentController::class, 'presign']);   // returns { url, key, expires_in }
    Route::post('/assignments/docs/complete', [AssignmentDocumentController::class, 'complete']); // registers the object by key

    // Allocation publishing (keep this separate if you prefer)
    Route::post('/assignments/allocations/{allocation}/publish', [AssignmentDocumentController::class, 'publishAllocation']);

    // Student submissions (nested under docs for clarity)
    Route::post('/assignments/docs/{assignment}/submissions', [StudentSubmissionController::class, 'store']);
    Route::post('/assignments/docs/submissions/{submission}/grade', [StudentSubmissionController::class, 'grade']);
    Route::delete('/assignments/docs/submissions/{submission}', [StudentSubmissionController::class, 'destroy']);
});
