<?php

namespace App\Models;

use App\Support\TaskNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskComment extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::created(fn (TaskComment $comment) => TaskNotifier::commented($comment));
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
