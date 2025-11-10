<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AssignmentDocument extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'id','title','description','file_url','status','due_date','max_submissions',
        'uploaded_by','uploaded_at','published_by','published_at'
    ];

    protected $casts = [
        'due_date' => 'datetime',
        'uploaded_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(fn ($m) => $m->id = $m->id ?? Str::uuid()->toString());
    }

    // relationships
    public function allocations()
    {
        return $this->hasMany(AssignmentAllocation::class, 'assignment_document_id');
    }

    public function submissions()
    {
        return $this->hasMany(StudentSubmission::class, 'assignment_document_id');
    }

    public function document()
    {
        return $this->hasMany(AssignmentAllocation::class, 'assignment_document_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function publisher()
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    // Storage helper — returns temporary URL for S3 or absolute url for public disk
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
