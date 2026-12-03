<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tipo de proyecto (catálogo editable, p. ej. «Página web», «SEO»): su lista de
 * etapas se precarga como tareas —con subtareas y plazos relativos al inicio—
 * al crear un proyecto de ese tipo.
 *
 * @property list<array{title: string, description?: ?string, type?: string, priority?: string, duration?: ?int, due_offset?: ?int, subtasks?: list<string>}> $tasks
 */
class ProjectTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tasks' => 'array',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class, 'project_template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Crea un tipo con las tareas del proyecto como etapas, con su duración en días.
     */
    public static function fromProject(Project $project, string $name, ?string $description = null): self
    {
        $start = ($project->starts_on ?? $project->created_at ?? today())->copy()->startOfDay();

        // Las fechas se convierten en duraciones encadenadas: días desde la etapa anterior.
        $cursor = $start->copy();
        $tasks = [];

        foreach ($project->tasks()->with('subtasks')->stageOrder()->get() as $task) {
            $duration = $task->duration_days;

            if ($duration === null && $task->due_on) {
                $duration = max(0, (int) $cursor->diffInDays($task->due_on, false));
            }

            if ($task->due_on && $task->due_on->gt($cursor)) {
                $cursor = $task->due_on->copy();
            }

            $tasks[] = [
                'title' => $task->title,
                'description' => $task->description,
                'type' => $task->type->value,
                'priority' => $task->priority->value,
                'duration' => $duration,
                'subtasks' => $task->subtasks->pluck('title')->values()->all(),
            ];
        }

        return static::create([
            'name' => $name,
            'description' => $description,
            'color' => $project->color,
            'tasks' => $tasks,
            'position' => (int) static::max('position') + 1,
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Agrega las etapas del tipo al final del proyecto, como pendientes y sin
     * responsable. Las fechas se calculan en cadena desde el inicio del proyecto
     * (o desde hoy): cada etapa vence al sumar su duración a la anterior.
     */
    public function applyTo(Project $project): int
    {
        $start = ($project->starts_on ?? today())->copy()->startOfDay();
        // Si ya hay etapas con fecha, las nuevas se encadenan después de la última.
        $lastDue = $project->tasks()->max('due_on');
        $cursor = $lastDue && Carbon::parse($lastDue)->gt($start) ? Carbon::parse($lastDue) : $start->copy();

        return DB::transaction(function () use ($project, $start, $cursor) {
            $count = 0;

            foreach ($this->tasks ?? [] as $item) {
                $duration = is_numeric($item['duration'] ?? null) ? max(0, (int) $item['duration']) : null;
                $offset = $item['due_offset'] ?? null;
                $due = null;

                if ($duration !== null) {
                    $cursor = $cursor->copy()->addDays($duration);
                    $due = $cursor->toDateString();
                } elseif (is_int($offset)) {
                    $due = $start->copy()->addDays($offset)->toDateString(); // tipos guardados antes de las duraciones
                }

                $task = $project->tasks()->create([
                    'title' => (string) $item['title'],
                    'description' => $item['description'] ?? null,
                    'type' => TaskType::tryFrom((string) ($item['type'] ?? '')) ?? TaskType::Task,
                    'priority' => TaskPriority::tryFrom((string) ($item['priority'] ?? '')) ?? TaskPriority::Medium,
                    'duration_days' => $duration,
                    'due_on' => $due,
                ]);

                foreach ($item['subtasks'] ?? [] as $title) {
                    $task->subtasks()->create(['title' => (string) $title]);
                }

                $count++;
            }

            return $count;
        });
    }

    /**
     * Nombres de las etapas en orden.
     *
     * @return list<string>
     */
    public function stageTitles(): array
    {
        return array_values(array_map(fn (array $item) => (string) ($item['title'] ?? ''), $this->tasks ?? []));
    }

    /**
     * Suma de las duraciones de las etapas, en días.
     */
    public function totalDays(): int
    {
        return (int) array_sum(array_map(fn (array $item) => is_numeric($item['duration'] ?? null) ? (int) $item['duration'] : 0, $this->tasks ?? []));
    }

    public function taskCount(): int
    {
        return count($this->tasks ?? []);
    }
}
