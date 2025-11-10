<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class StudentSubmission extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'id','assignment_document_id','user_id','file_url','submission_attempts',
        'grade','remark','graded_by','graded_at','status'
    ];

    protected $casts = [
        'graded_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(fn ($m) => $m->id = $m->id ?? Str::uuid()->toString());
    }

    public function document()
    {
        return $this->belongsTo(AssignmentDocument::class, 'assignment_document_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function grader()
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function getDownloadUrlAttribute()
    {
        if (! $this->file_url) return null;
        $disk = config('filesystems.default', 's3');
        if (! Storage::disk($disk)->exists($this->file_url)) return null;

        if ($disk === 's3') {
            return Storage::disk($disk)->temporaryUrl($this->file_url, now()->addMinutes(60));
        }
        return Storage::disk($disk)->url($this->file_url);
    }
}
