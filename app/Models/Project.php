<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Proyecto de un cliente. Sus tareas se numeran con su clave (p. ej. WEB-12).
 */
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'starts_on' => 'date',
            'due_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Las tareas se borran en cascada en la BD; aquí se borran sus archivos adjuntos.
        static::deleting(function (Project $project) {
            foreach ($project->tasks()->pluck('id') as $taskId) {
                Storage::disk('local')->deleteDirectory(TaskAttachment::directoryFor($taskId));
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Tipo de proyecto (p. ej. «Página web») con el que se creó.
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ProjectTemplate::class, 'project_template_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function openTasks(): HasMany
    {
        return $this->tasks()->whereIn('status', TaskStatus::openValues());
    }

    /**
     * Recalcula en cadena las fechas de las etapas abiertas que tienen duración:
     * cada una vence al sumar su duración a la fecha de la etapa anterior,
     * empezando en la fecha de inicio del proyecto (o hoy). Las etapas sin
     * duración conservan su fecha, y la cadena sigue desde ella.
     *
     * @return int Etapas con fecha cambiada.
     */
    public function scheduleStages(): int
    {
        $cursor = ($this->starts_on ?? today())->copy()->startOfDay();
        $changed = 0;

        foreach ($this->tasks()->stageOrder()->get() as $task) {
            if ($task->duration_days !== null) {
                $cursor = $cursor->copy()->addDays($task->duration_days);

                if ($task->status !== TaskStatus::Done && ! $task->due_on?->isSameDay($cursor)) {
                    $task->update(['due_on' => $cursor->toDateString()]);
                    $changed++;
                }
            } elseif ($task->due_on && $task->due_on->gt($cursor)) {
                $cursor = $task->due_on->copy();
            }
        }

        return $changed;
    }

    /**
     * Porcentaje de tareas terminadas (requiere tasks_count y done_tasks_count cargados).
     */
    public function progress(): int
    {
        $total = (int) ($this->tasks_count ?? 0);

        return $total === 0 ? 0 : (int) round(((int) ($this->done_tasks_count ?? 0)) * 100 / $total);
    }

    /**
     * Sugiere una clave a partir del nombre: iniciales o primeras letras, en mayúsculas.
     */
    public static function suggestKey(string $name): string
    {
        $words = collect(preg_split('/\s+/', Str::upper(Str::ascii(trim($name)))))
            ->map(fn (string $word) => preg_replace('/[^A-Z0-9]/', '', $word))
            ->filter();

        $key = $words->count() > 1
            ? $words->take(4)->map(fn (string $word) => $word[0])->implode('')
            : Str::substr((string) $words->first(), 0, 4);

        return $key !== '' ? $key : 'PRY';
    }
}
