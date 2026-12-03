<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Support\TaskNotifier;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Tarea de un proyecto. Al crearla recibe un consecutivo por proyecto y
 * cada cambio relevante (estado, responsable, prioridad, fecha) queda en su historial.
 */
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    protected $guarded = ['id', 'number'];

    /**
     * Valores por defecto (iguales a los de la migración) para que una tarea
     * recién creada ya los tenga sin recargarla de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'todo',
        'priority' => 'medium',
        'type' => 'task',
    ];

    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'type' => TaskType::class,
            'due_on' => 'date',
            'completed_at' => 'datetime',
            'stage_position' => 'integer',
            'duration_days' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Task $task) {
            $task->number = (int) static::query()->where('project_id', $task->project_id)->max('number') + 1;

            if (! $task->stage_position) {
                $task->stage_position = (int) static::query()->where('project_id', $task->project_id)->max('stage_position') + 1;
            }
            $task->reporter_id ??= auth()->id();

            $status = $task->status;
            $task->position = (int) static::query()
                ->where('project_id', $task->project_id)
                ->where('status', $status->value)
                ->max('position') + 1;

            if ($status === TaskStatus::Done) {
                $task->completed_at ??= now();
            }
        });

        // Los adjuntos se borran en cascada en la BD; aquí se borran sus archivos.
        static::deleting(function (Task $task) {
            Storage::disk('local')->deleteDirectory(TaskAttachment::directoryFor($task->id));
        });

        static::created(function (Task $task) {
            $task->logEvent('creó la tarea');

            if ($task->assignee_id) {
                TaskNotifier::assigned($task);
            }
        });

        static::updating(function (Task $task) {
            if ($task->isDirty('status')) {
                $task->completed_at = $task->status === TaskStatus::Done ? now() : null;
            }
        });

        static::updated(function (Task $task) {
            if ($task->wasChanged('status')) {
                $from = TaskStatus::tryFrom((string) $task->getRawOriginal('status'))?->label();
                $task->logEvent("cambió el estado de «{$from}» a «{$task->status->label()}»");

                if ($task->status === TaskStatus::Done) {
                    TaskNotifier::stageCompleted($task);
                }
            }

            if ($task->wasChanged('assignee_id')) {
                $name = $task->assignee()->first()?->name;
                $task->logEvent($name ? "asignó la tarea a {$name}" : 'quitó el responsable');
                TaskNotifier::assigned($task);
            }

            if ($task->wasChanged('priority')) {
                $task->logEvent("cambió la prioridad a «{$task->priority->label()}»");
            }

            if ($task->wasChanged('due_on')) {
                $task->logEvent($task->due_on ? 'cambió la fecha límite al '.$task->due_on->format('d/m/Y') : 'quitó la fecha límite');
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class);
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(TaskSubtask::class)->orderBy('position')->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TaskAttachment::class)->latest()->orderByDesc('id');
    }

    /**
     * @param  Builder<Task>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('tasks.status', TaskStatus::openValues());
    }

    /**
     * @param  Builder<Task>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->open()->whereNotNull('tasks.due_on')->whereDate('tasks.due_on', '<', today());
    }

    /**
     * Clave visible, p. ej. WEB-12.
     */
    public function key(): string
    {
        return ($this->project?->key ?? 'T').'-'.$this->number;
    }

    /**
     * Número de etapa dentro del proyecto (1, 2, 3…) y total de etapas.
     *
     * @return array{index: int, total: int}
     */
    public function stagePlace(): array
    {
        $siblings = static::query()->where('project_id', $this->project_id);

        return [
            'index' => (clone $siblings)
                ->where(fn ($query) => $query->where('stage_position', '<', $this->stage_position)
                    ->orWhere(fn ($query) => $query->where('stage_position', $this->stage_position)->where('id', '<', $this->id)))
                ->count() + 1,
            'total' => $siblings->count(),
        ];
    }

    /**
     * Ordena por etapa: posición y, en empate, por creación.
     */
    public function scopeStageOrder(Builder $query): void
    {
        $query->orderBy('tasks.stage_position')->orderBy('tasks.id');
    }

    public function isOverdue(): bool
    {
        return $this->status !== TaskStatus::Done && $this->due_on !== null && $this->due_on->lt(today());
    }

    public function logEvent(string $description): void
    {
        $this->events()->create([
            'user_id' => auth()->id(),
            'description' => $description,
        ]);
    }
}
