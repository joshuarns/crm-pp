<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Subtarea (paso del checklist) de una tarea.
 */
class TaskSubtask extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'done' => 'boolean',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (TaskSubtask $subtask) {
            $subtask->position = (int) static::query()->where('task_id', $subtask->task_id)->max('position') + 1;
        });

        static::saving(function (TaskSubtask $subtask) {
            if ($subtask->isDirty('done')) {
                $subtask->completed_at = $subtask->done ? now() : null;
            }
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
