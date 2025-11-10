<?php

namespace App\Http\Controllers;

use App\Models\ClassGroup;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

class EnrolmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $enrolments = Enrolment::with([
            'classGroup' => function ($q) {
                $q->select('id', 'name', 'created_at', 'created_by');
            },
            'classGroup.createdBy' => function ($q) {
                $q->select('id', 'name', 'email');
            },
            'user' => function ($q) {
            $q->select('id', 'name', 'email');
            }
        ])
            ->latest()
            ->get();

        return Inertia::render('custom/Enrolment', ['enrolments' => $enrolments]);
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
