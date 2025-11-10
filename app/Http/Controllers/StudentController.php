<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudentRequest;
use App\Mail\StudentEnrolled;
use App\Models\ClassGroup;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class StudentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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

    public function store(StudentRequest $request): JsonResponse|RedirectResponse
    {
        $data = $request->validated();

        $classId = $data['class'] ?? null;


        DB::beginTransaction();
        try {
            // Create user
            $user = new User();
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->status = $data['status'] ?? 'active';

            // generate password and persist hashed password
            $generatedPassword = Str::random(8);
            $user->password = Hash::make($generatedPassword);

            $user->save();

            $enrolment = null;

            // If a class id was provided, create the enrolment
            if (!empty($classId)) {
                // Adjust fields to match your Enrolment model
               $payload = [
                    'class_id' => $classId,
                    'user_id'   => $user->id,
                    'status'   => $user->status,
                ];
                try{

                $enrolment = Enrolment::create($payload);

                    $classGroup = ClassGroup::query()->find($classId);
                    if ($classGroup->id) {
                            Mail::to($user->email)->queue(new StudentEnrolled($user, $classGroup));
                    }

                }
                catch (\Exception $exception){
//                    return back()->with('error', 'Failed to create student.');
                    dd($exception->getMessage());
                }
            }


            DB::commit();



            // Return JSON or redirect as before (include enrolment if created)
            return $request->wantsJson()
                ? response()->json(['student' => $user, 'enrolment' => $enrolment])
                : back()->with('success', 'Student created.' . ($enrolment ? 'Enrolled successfully.' : ''));


        } catch (\Throwable $e) {
            DB::rollBack();

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => 'Failed to create student',
                    'error'   => $e->getMessage(),
                ], 500);
            }

            return back()->with('error', 'Failed to create student.');
        }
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
    public function update(StudentRequest $request, User $student): RedirectResponse | JsonResponse
    {

        $data = $request->validated();

        $user = User::query()->find($request->input('id'));

        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->status = $data['status'];

        $user->save();

        return $request->wantsJson()
            ? response()->json(['student' => $student])
            : redirect()->route('users.index')->with('success', 'Student updated.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
