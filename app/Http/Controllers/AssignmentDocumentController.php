<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\AssignmentPublished;
use App\Models\AssignmentDocument;
use App\Models\ClassGroup;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Aws\S3\S3Client;
use Aws\Exception\AwsException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;

class AssignmentDocumentController extends Controller
{
    /**
     * Server-side upload (simple): client posts file -> Laravel stores to S3 and creates DB record.
     */
    public function store(Request $request)
    {
        // $this->authorize('uploadAssignment', AssignmentDocument::class);

        $v = Validator::make($request->all(), [
            'file' => 'required|file|max:15360|mimes:pdf,doc,docx,png,jpg,jpeg',
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'max_submissions' => 'nullable|integer|min:1',
            'allocate_to' => 'nullable',
            'allocate_to.*' => 'uuid|exists:classes,id',
            'student_id' => 'nullable|uuid|exists:users,id',
            'status' => 'nullable|string|in:draft,published,archived',
        ]);

        if ($v->fails()) {
            return response()->json(['message' => 'Validation failed', 'errors' => $v->errors()], 422);
        }

        $file = $request->file('file');
        if (! $file->isValid()) {
            return response()->json(['message' => 'Uploaded file is not valid'], 422);
        }

        $uuid = Str::uuid()->toString();
        $ext = $file->getClientOriginalExtension();
        $filename = $uuid . '.' . $ext;
        $disk = config('filesystems.default', 's3');

        try {
            // store with disk (S3)
            $stored = Storage::disk($disk)->putFileAs('assignments', $file, $filename);

            if (! $stored) {
                Log::error('Storage returned falsy when storing assignment file.', ['disk' => $disk, 'filename' => $filename]);
                return response()->json(['message' => 'Failed to store file'], 500);
            }
        } catch (\Exception $e) {
            Log::error('Storage exception when storing assignment file: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(['message' => 'Failed to store file', 'error' => $e->getMessage()], 500);
        }

        // DB create: use transaction to avoid partial state
        try {
            $doc = DB::transaction(function () use ($request, $disk, $stored) {
                $doc = AssignmentDocument::create([
                    'title' => $request->input('title'),
                    'description' => $request->input('description'),
                    'file_url' => $stored,
                    'status' => $request->input('status', 'draft'),
                    'due_date' => $request->input('due_date'),
                    'max_submissions' => $request->input('max_submissions'),
                    'uploaded_by' => $request->user()?->id,
                    'uploaded_at' => now(),
                ]);

                if ($request->filled('allocate_to')) {
                    $allocateTo = Arr::wrap($request->input('allocate_to'));
                    foreach ($allocateTo as $classId) {
                        $doc->allocations()->create([
                            'class_id' => $classId,
                            'published_by' => $request->user()?->id,
                        ]);
                    }
                }

                return $doc;
            });
        } catch (\Exception $e) {
            // If DB fails, attempt to delete the uploaded file to avoid orphaned file
            try {
                Storage::disk($disk)->delete($stored);
            } catch (\Throwable $inner) {
                Log::warning('Failed to delete file after DB error', ['file' => $stored, 'error' => $inner->getMessage()]);
            }
            Log::error('DB transaction failed for assignment document: ' . $e->getMessage(), ['exception' => $e]);
            return response()->json(['message' => 'Failed to create assignment record', 'error' => $e->getMessage()], 500);
        }

        return response()->json([
            'data' => [
                'id' => $doc->id,
                'title' => $doc->title,
                'download_url' => $doc->download_url,
            ],
        ], 201);
    }

    /**
     * Generate presigned PUT URL for direct upload from browser -> S3.
     * Client will PUT file to that URL, then call /assignments/docs/complete with metadata & key.
     */
    public function presign(Request $request)
    {
//        $this->authorize('uploadAssignment', AssignmentDocument::class);

        $v = Validator::make($request->all(), [
            'filename' => 'required|string|max:255',
            'content_type' => 'required|string',
            'expires_in' => 'nullable|integer|min:60|max:3600',
        ]);

        if ($v->fails()) {
            return response()->json(['message' => 'Validation failed', 'errors' => $v->errors()], 422);
        }

        $filename = $request->input('filename');
        $contentType = $request->input('content_type');
        $expiresIn = (int)($request->input('expires_in', 900)); // seconds default 15 minutes

        // Optional: restrict content types server-side
        $allowedTypes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/png', 'image/jpeg'];
        if (! in_array($contentType, $allowedTypes)) {
            // not fatal — but return validation
            return response()->json(['message' => 'Content type not allowed'], 422);
        }

        // Read S3 config from filesystems.php / env
        $diskConfig = config('filesystems.disks.s3', []);
        $bucket = $diskConfig['bucket'] ?? env('AWS_BUCKET');
        $region = $diskConfig['region'] ?? env('AWS_DEFAULT_REGION');

        if (! $bucket) {
            return response()->json(['message' => 'S3 bucket not configured'], 500);
        }

        // Build safe object key
        $safe = preg_replace('/[^A-Za-z0-9\-\_\.]/', '_', basename($filename));
        $objectKey = 'assignments/' . Str::uuid()->toString() . '-' . $safe;

        // Build S3 client config
        $s3Config = [
            'version' => 'latest',
            'region' => $region ?? 'us-east-1',
            'credentials' => [
                'key' => $diskConfig['key'] ?? env('AWS_ACCESS_KEY_ID'),
                'secret' => $diskConfig['secret'] ?? env('AWS_SECRET_ACCESS_KEY'),
            ],
        ];

        if (!empty($diskConfig['endpoint'])) {
            $s3Config['endpoint'] = $diskConfig['endpoint'];
        }
        if (isset($diskConfig['use_path_style_endpoint'])) {
            $s3Config['use_path_style_endpoint'] = (bool)$diskConfig['use_path_style_endpoint'];
        }

        try {
            $client = new S3Client($s3Config);

            $cmd = $client->getCommand('PutObject', [
                'Bucket' => $bucket,
                'Key' => $objectKey,
                'ContentType' => $contentType,
            ]);

            $presignedRequest = $client->createPresignedRequest($cmd, "+{$expiresIn} seconds");
            $presignedUrl = (string) $presignedRequest->getUri();

            return response()->json([
                'data' => [
                    'url' => $presignedUrl,
                    'key' => $objectKey,
                    'expires_in' => $expiresIn,
                ],
            ]);
        } catch (AwsException $e) {
            Log::error('S3 presign error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to create presigned url', 'error' => $e->getMessage()], 500);
        } catch (\Exception $e) {
            Log::error('Presign unexpected error: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to create presigned url', 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Complete presigned flow: register stored object in DB as AssignmentDocument.
     * Client should call this AFTER successful PUT to S3.
     */
    public function complete(Request $request): JsonResponse
    {
        // $this->authorize('uploadAssignment', AssignmentDocument::class);

        $v = Validator::make($request->all(), [
            'key' => 'required|string',
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'max_submissions' => 'nullable|integer|min:1',
            'allocate_to' => 'nullable',
            'allocate_to.*' => 'uuid|exists:classes,id',
            'student_id' => 'nullable|uuid|exists:users,id',
            'status' => 'nullable|string|in:draft,published,archived',
        ]);

        if ($v->fails()) {
            return response()->json(['message' => 'Validation failed', 'errors' => $v->errors()], 422);
        }

        $key = $request->input('key');
        $diskName = 's3';
//        $disk = config('filesystems.default', 's3');

//         verify object exists in S3
        try {
            $disk = Storage::disk($diskName);

            // normalize key (remove leading slash if provided)
            $key = ltrim($key, '/');

            // Quick exists check via Laravel Storage
            if (! $disk->exists($key)) {
                // diagnostic: try direct AWS headObject to get exact AWS error code/message
                $s3Config = config('filesystems.disks.s3', []);
                $clientConfig = [
                    'version' => 'latest',
                    'region' => $s3Config['region'] ?? env('AWS_DEFAULT_REGION'),
                    'credentials' => [
                        'key' => $s3Config['key'] ?? env('AWS_ACCESS_KEY_ID'),
                        'secret' => $s3Config['secret'] ?? env('AWS_SECRET_ACCESS_KEY'),
                    ],
                ];
                if (!empty($s3Config['endpoint'])) {
                    $clientConfig['endpoint'] = $s3Config['endpoint'];
                    $clientConfig['use_path_style_endpoint'] = $s3Config['use_path_style_endpoint'] ?? false;
                }

                $s3 = new S3Client($clientConfig);

                try {
                    $s3->headObject([
                        'Bucket' => $s3Config['bucket'] ?? env('AWS_BUCKET'),
                        'Key' => $key,
                    ]);
                    // if headObject succeeded but Storage::exists returned false, log a warning
                    Log::warning('S3 headObject succeeded but Storage::exists returned false', ['key' => $key, 'disk' => $diskName]);
                } catch (AwsException $awsEx) {
                    // AWS-level response (NotFound, AccessDenied, etc.)
                    $awsCode = $awsEx->getAwsErrorCode();
                    $awsMsg = $awsEx->getAwsErrorMessage();
                    Log::info('S3 headObject aws error', ['key' => $key, 'code' => $awsCode, 'message' => $awsMsg]);
                    return response()->json([
                        'message' => 'Uploaded object not found on S3',
                        'aws_code' => $awsCode,
                        'aws_message' => $awsMsg,
                    ], 404);
                }
            }

            // If we reach here, object exists (or headObject succeeded)
            $size = $disk->size($key);
            $mime = $disk->mimeType($key);
        } catch (\Exception $e) {
            Log::error('S3 verify error: '.$e->getMessage(), ['key' => $key, 'disk' => $diskName]);
            return response()->json(['message' => 'Failed to verify uploaded object', 'error' => $e->getMessage()], 500);
        }

        try {
            $doc = DB::transaction(function () use ($request, $key) {
                $doc = AssignmentDocument::create([
                    'title' => $request->input('title'),
                    'description' => $request->input('description'),
                    'file_url' => $key,
                    'status' => $request->input('status', 'draft'),
                    'due_date' => $request->input('due_date'),
                    'max_submissions' => $request->input('max_submissions'),
                    'uploaded_by' => $request->user()?->id,
                    'uploaded_at' => now(),
                ]);

                if ($request->filled('allocate_to')) {
                    $allocateTo = Arr::wrap($request->input('allocate_to'));
                    foreach ($allocateTo as $classId) {
                        $doc->allocations()->create([
                            'class_id' => $classId,
                            'published_by' => $request->user()?->id,
                        ]);
                    }
                }

                return $doc;
            });

            // --- Notifications: compute allocated classes & enrolments mapping ---
            $allocatedClassIds = $doc->allocations()
                ->pluck('class_id')
                ->unique()
                ->filter()
                ->values()
                ->all();

            // Always return created JSON; notifications are best-effort and should not break the response.
            // But we will still dispatch notifications in the background (queued).
            $responsePayload = [
                'data' => [
                    'id' => $doc->id,
                    'download_url' => $doc->download_url,
                    'size' => $size ?? null,
                    'mime' => $mime ?? null,
                ],
            ];

            // If no allocations, just return created response (no notifications)
            if (empty($allocatedClassIds)) {
                return response()->json($responsePayload, 201);
            }

            // Optionally: only notify when doc is published
            // Change this to your desired rule.
            if ($doc->status !== 'published') {
                // You might choose to return here or still notify; currently we skip notifications.
                return response()->json($responsePayload, 201);
            }

            // Load classes map once
            $classes = ClassGroup::whereIn('id', $allocatedClassIds)->get()->keyBy('id');

            // Build enrolment map: user_id => [class_id, ...]
            $enrolments = Enrolment::query()
                ->whereIn('class_id', $allocatedClassIds)
                ->whereNotNull('user_id')
                ->get(['user_id', 'class_id'])
                ->groupBy('user_id');

            if ($enrolments->isEmpty()) {
                return response()->json($responsePayload, 201);
            }

            // Prepare user IDs to notify
            $userIds = $enrolments->keys()->all();

            // Stream users via chunk to avoid loading all users at once
            User::whereIn('id', $userIds)
                ->whereNotNull('email')
                // optional: ->where('receive_emails', true)
                ->select(['id', 'email', 'name'])
                ->chunk(100, function ($usersChunk) use ($doc, $classes, $enrolments) {
                    foreach ($usersChunk as $student) {
                        try {
                            // derive first class for this user (personalized). fallback null.
                            $userEnrols = $enrolments->get($student->id);
                            $firstClass = null;
                            if ($userEnrols && $userEnrols->isNotEmpty()) {
                                $firstClassId = $userEnrols->first()->class_id;
                                $firstClass = $classes->get($firstClassId);
                            }

                            // queue the mailable (your mailable should implement ShouldQueue)
                            Mail::to($student->email)
                                ->queue(
                                    (new AssignmentPublished($doc, $firstClass))
                                        ->with(['user' => $student]) // so Blade mail view can use $user
                                );
                        } catch (\Throwable $mailEx) {
                            Log::error('Failed to queue assignment mail', [
                                'user_id' => $student->id,
                                'email' => $student->email,
                                'doc_id' => $doc->id,
                                'err' => $mailEx->getMessage(),
                            ]);
                        }
                    }
                });

            // Finally return the created response
            return response()->json($responsePayload, 201);


        } catch (\Exception $e) {
            Log::error('Failed to create assignment record after presigned upload: ' . $e->getMessage(), ['key' => $key]);
            return response()->json(['message' => 'Failed to create assignment record', 'error' => $e->getMessage()], 500);
        }

//        return response()->json([
//            'data' => [
//                'id' => $doc->id,
//                'download_url' => $doc->download_url,
//                'size' => $size,
//                'mime' => $mime,
//            ],
//        ], 201);
    }

    // index & destroy omitted for brevity (you likely have them already)

    public function destroy($id): JsonResponse
    {
        $document = AssignmentDocument::find($id);
        if (! $document) {
            return response()->json(['message' => 'Document not found'], 404);
        }

        $rawFileRef = $document->file_url;

        // Convert the stored value (full URL or key) to the S3 key expected by the adapter
        $key = $this->resolveS3KeyFromStoredValue($rawFileRef);

        $disk = Storage::disk('s3');
        $bucket = config('filesystems.disks.s3.bucket');

        // Try deleting the object (skip exists() to avoid false negatives)
        if ($key) {
            try {
                $deleted = $disk->delete($key);
                if (! $deleted) {
                    // delete() sometimes returns false when nothing was deleted.
                    Log::warning('S3 delete returned false (object may not have existed)', [
                        'key' => $key, 'bucket' => $bucket, 'document_id' => $id
                    ]);
                } else {
                    Log::info('S3 object deleted', ['key' => $key, 'bucket' => $bucket, 'document_id' => $id]);
                }

                // If you use versioning and want to remove all versions, see note below.
            } catch (AwsException $e) {
                Log::error('AWS S3 exception while deleting object', [
                    'message' => $e->getMessage(), 'key' => $key, 'document_id' => $id
                ]);
                return response()->json(['message' => 'Failed to delete file from S3', 'error' => $e->getMessage()], 500);
            } catch (\Exception $e) {
                Log::error('Exception while deleting S3 object', [
                    'message' => $e->getMessage(), 'key' => $key, 'document_id' => $id
                ]);
                return response()->json(['message' => 'Failed to delete file from S3', 'error' => $e->getMessage()], 500);
            }
        } else {
            Log::warning('No S3 key resolved from stored file_url; skipping s3 delete', [
                'stored_value' => $rawFileRef, 'document_id' => $id
            ]);
        }

        // Delete DB record (or soft delete if you prefer). You may want to wrap this in a transaction.
        try {
            $document->delete();
        } catch (\Exception $e) {
            Log::error('Error deleting document from database', ['message' => $e->getMessage(), 'document_id' => $id]);
            return response()->json(['message' => 'Failed to delete document from database', 'error' => $e->getMessage()], 500);
        }

        return response()->json(['message' => 'Document deleted successfully'], 200);
    }

    /**
     * Resolve an S3 "key" from whatever is stored in file_url.
     * - Handles full URLs (https://bucket.s3.amazonaws.com/path/to/key)
     * - Handles presigned URLs (strip query string)
     * - Handles "virtual host" and path-style endpoints.
     */
    protected function resolveS3KeyFromStoredValue(?string $stored): ?string
    {
        if (empty($stored)) {
            return null;
        }

        // If it's already a simple key (no scheme), return it
        if (! str_starts_with($stored, 'http://') && ! str_starts_with($stored, 'https://')) {
            return ltrim($stored, '/');
        }

        // Parse URL and derive key portion
        $parts = parse_url($stored);
        $path = $parts['path'] ?? '';
        $path = rawurldecode($path); // decode encoded characters

        // Remove leading slash
        $path = ltrim($path, '/');

        // If the URL uses path-style with bucket in path: s3.amazonaws.com/{bucket}/{key}
        $bucket = config('filesystems.disks.s3.bucket');
        if ($bucket && str_starts_with($path, $bucket . '/')) {
            $path = substr($path, strlen($bucket) + 1);
        }

        // Some endpoints may put bucket in host: bucket.s3.amazonaws.com -> path is already the key
        // return the resulting path as the key (without query string)
        return $path ?: null;
    }
}
