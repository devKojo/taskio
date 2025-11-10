<?php

namespace App\Http\Controllers;

use App\Models\AssignmentAllocation;
use App\Models\ClassGroup;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class StudentCentreController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 401);

        $isAdmin = $user->role === 'administrator';

        // Classes: all for admin, otherwise only classes the student is enrolled in
        if ($isAdmin) {
            to_route('dashboard');
        } else {
            $classIds = Enrolment::query()
                ->where('user_id', $user->id)   // change to student_id if your column differs
                ->pluck('class_id')
                ->filter()
                ->unique()
                ->values()
                ->all();

            // return empty collections if student is not enrolled anywhere
            if (empty($classIds)) {
                return Inertia::render('custom/StudentPortal', [
                    'assignmentAllocations' => collect(),
                    'classes'               => collect(),
                    'user'                  => $user,
                    'isAdmin'               => $isAdmin,
                ]);
            }

        $classAllocations = ClassGroup::query()
            ->with([
                'enrolments' => function ($q) {
                $q->select('id', 'class_id', 'user_id', 'status', 'created_at');
                },
                'assignmentAllocations' => function ($q) {
                    $q->select('id', 'assignment_document_id', 'class_id', 'published_by');
                },
                'assignmentAllocations.document' => function ($q) {
                $q->select('id', 'title', 'description', 'file_url', 'due_date', 'max_submissions', 'uploaded_at');
                }
            ]);

        // If not admin, restrict by the student's class ids
//        if (!$isAdmin) {
            $classAllocations->whereIn('id', $classIds);
//        }
        $allocations = $classAllocations->latest('created_at')->get();


        return Inertia::render('custom/StudentPortal', [
            'assignmentAllocation' => $allocations,
            'user'                  => $user,
            'isAdmin'               => $isAdmin,
        ]);
    }
    }



    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
