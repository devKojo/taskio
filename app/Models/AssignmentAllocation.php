<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AssignmentAllocation extends Model
{
    use HasFactory;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id','assignment_document_id','class_id','published_by','notification_sent'];

    protected static function booted()
    {
        static::creating(fn ($m) => $m->id = $m->id ?? Str::uuid()->toString());
    }

    public function document()
    {
        return $this->belongsTo(AssignmentDocument::class, 'assignment_document_id');
    }

    public function classGroup()
    {
        return $this->belongsTo(ClassGroup::class, 'class_id');
    }

    public function publisher()
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
