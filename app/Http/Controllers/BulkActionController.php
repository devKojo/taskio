<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkActionRequest;
use App\Jobs\SendEnrollmentEmail;
use App\Mail\StudentEnrolled;
use App\Models\ClassGroup;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Ramsey\Uuid\Uuid;

class BulkActionController extends Controller
{
    public function bulkDeleteUsers(BulkActionRequest $request, User $users): RedirectResponse|JsonResponse
    {
        $data = $request->validated();

        $ids = $data['ids'] ?? [];

        $currentId = (string)$request->user()->getKey();

        // Remove current user's id if present
        $filtered = array_values(array_filter($ids, function ($id) use ($currentId) {
            return (string)$id !== $currentId;
        }));

        // Delete in chunks to avoid very long queries
        DB::transaction(function () use ($filtered) {
            $chunks = array_chunk($filtered, 200);
            foreach ($chunks as $chunk) {
                User::query()->whereIn('id', $chunk)->delete();
            }
        });

        return $request->wantsJson()
            ? response()->json(['users' => $users])
            : redirect()->route('users.index')->with('success', 'Student updated.');
    }

    public function bulkEnrolStudents(BulkActionRequest $request, ClassGroup $classGroup, User $user): RedirectResponse|JsonResponse
    {
        // Return currently assigned if no ids provided
        if (! $request->has('ids')) {
            $assigned = DB::table('classes_enrolments')
                ->where('class_id', $classGroup->id)
                ->pluck('user_id')
                ->all();

            return response()->json(['assigned' => $assigned]);
        }

        $validated = $request->validate([
            'ids.*' => ['required', 'string', 'distinct', 'exists:users,id'],
        ]);

        // Normalize and dedupe incoming ids
        $newIds = array_values(array_unique(array_map('strval', $validated['ids'] ?? [])));

        // will be populated inside transaction and used after commit
        $insertedUserIds = [];

        DB::transaction(function () use ($classGroup, $newIds, $insertedUserIds): void {
            $currentIds = DB::table('classes_enrolments')
                ->where('class_id', $classGroup->id)
                ->lockForUpdate()
                ->pluck('user_id')
                ->map(fn ($v) => (string) $v)
                ->all();

            $toAttach = array_values(array_diff($newIds, $currentIds));

            if (empty($toAttach)) {
                return;
            }

            // Pre-check and remove any already-existing ids (best-effort)
            $existing = DB::table('classes_enrolments')
                ->where('class_id', $classGroup->id)
                ->whereIn('user_id', $toAttach)
                ->pluck('user_id')
                ->map(fn ($v) => (string) $v)
                ->all();

            $toInsertIds = array_values(array_diff($toAttach, $existing));

            if (empty($toInsertIds)) {
                return;
            }

            $now = now();

            $rows = array_map(
                fn ($studentId) => [
                    'id'         => Uuid::uuid4()->toString(),
                    'class_id'   => $classGroup->id,
                    'user_id'    => (string) $studentId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $toInsertIds
            );

            // Use insertOrIgnore if you have a unique index on (class_id, user_id)
            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table('classes_enrolments')->insertOrIgnore($chunk);
            }

            // record inserted IDs to email after commit
            $insertedUserIds = $toInsertIds;
        });

        // Fetch fresh assigned IDs (always do this regardless of emails)
        $assigned = DB::table('classes_enrolments')
            ->where('class_id', $classGroup->id)
            ->pluck('user_id')
            ->all();

        // AFTER transaction commits: queue mailables (if any)
        if (!empty($insertedUserIds)) {
            $users = User::query()->whereIn('id', $insertedUserIds)->get();

            foreach (array_chunk($users->all(), 100) as $chunk) {
                foreach ($chunk as $user) {
                    $mailable = (new StudentEnrolled($user, $classGroup));
                    Mail::to($user->email)->queue($mailable->afterCommit());
                }
            }
        }

        return $request->wantsJson()
            ? response()->json(['assigned' => $assigned])
            : redirect()->route('classes.index')->with('success', 'Students updated.');
    }
}
