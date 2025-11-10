<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClassGroupRequest;
use App\Models\ClassGroup;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class ClassGroupController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        $classes =  ClassGroup::with([
            'createdBy:id,name,email',
            'updatedBy:id,name,email',
            'enrolments.user:id,name,email'
        ])
        ->latest()
            ->get();
        return Inertia::render('custom/Classes', [
            'classes' => $classes,
            'users' => User::all()
        ]);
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
    public function store(ClassGroupRequest $request, ClassGroup $classGroup): JsonResponse|RedirectResponse
    {
        $data = $request->validated();


        $class = new ClassGroup();

        $class->name = $data['name'];
        $class->code = $data['code'];
        $class->description = $data['description'];
        $class->semester = $data['semester'] ?? null;
        $class->year = $data['year'];
        $class->created_by = auth()->id();
        $class->is_active = $data['is_active'];


        $class->save();


        return $request->wantsJson()
            ? response()->json(['student' => $classGroup])
            : redirect()->route('classes.index')->with('success', 'Class created.');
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
    public function update(ClassGroupRequest $request, ClassGroup $classGroup): JsonResponse|RedirectResponse
    {
        $data = $request->validated();

        $class = ClassGroup::query()->find($request->input('id'));

        $class->name = $data['name'];
        $class->code = $data['code'];
        $class->description = $data['description'];
        $class->semester = $data['semester'] ?? null;
        $class->year = $data['year'];
        $class->updated_by = auth()->id();
        $class->is_active = $data['is_active'];


        $class->save();

        return $request->wantsJson()
            ? response()->json(['student' => $classGroup])
            : redirect()->route('classes.index')->with('success', 'Class updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ClassGroupRequest $request, ClassGroup $classGroup, string $id): JsonResponse|RedirectResponse
    {
        $class = ClassGroup::query()->findOrFail($id);
        $class->delete();

        return $request->wantsJson()
            ? response()->json(['class' => $classGroup])
            : redirect()->route('classes.index')->with('success', 'Class deleted.');
    }
}
