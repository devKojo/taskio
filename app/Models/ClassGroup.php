<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class ClassGroup extends Model
{
    protected $table = 'classes';
    use HasFactory, Notifiable, TwoFactorAuthenticatable, HasUuids;

    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['name','code','description','semester','year','created_by','is_active'];
    protected $casts = [
        'id' => 'string',
    ];
    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class, 'class_id', 'id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }

    public function assignmentAllocations(): HasMany
    {
        return $this->hasMany(AssignmentAllocation::class, 'class_id', 'id');
    }
    

}
