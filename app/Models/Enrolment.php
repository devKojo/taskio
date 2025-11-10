<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Enrolment extends Model
{

    public $incrementing = false;
    protected $keyType = 'string';

    protected $table = 'classes_enrolments';

    protected $fillable = [
        'class_id',
        'user_id',
        'status',
    ];
    public $timestamps = true;
    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->{$model->getKeyName()})) {
                $model->{$model->getKeyName()} = (string) Str::uuid();
            }
        });
    }


    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }


    public function classGroup(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_id', 'id');
    }
}
