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
 * @property list<array{title: string, description: ?string, type: string, priority: string, due_offset: ?int, subtasks: list<string>}> $tasks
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
     * Crea una plantilla con las tareas del proyecto. Los plazos se guardan
     * como días desde el inicio del proyecto (o desde su creación si no tiene inicio).
     */
    public static function fromProject(Project $project, string $name, ?string $description = null): self
    {
        $start = ($project->starts_on ?? $project->created_at ?? today())->copy()->startOfDay();

        $tasks = $project->tasks()->with('subtasks')->orderBy('number')->get()->map(fn (Task $task) => [
            'title' => $task->title,
            'description' => $task->description,
            'type' => $task->type->value,
            'priority' => $task->priority->value,
            'due_offset' => $task->due_on ? (int) $start->diffInDays($task->due_on, false) : null,
            'subtasks' => $task->subtasks->pluck('title')->values()->all(),
        ])->values()->all();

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
     * Copia las tareas de la plantilla al proyecto, como pendientes y sin responsable.
     */
    public function applyTo(Project $project): int
    {
        $start = ($project->starts_on ?? today())->copy()->startOfDay();

        return DB::transaction(function () use ($project, $start) {
            $count = 0;

            foreach ($this->tasks ?? [] as $item) {
                $offset = $item['due_offset'] ?? null;

                $task = $project->tasks()->create([
                    'title' => (string) $item['title'],
                    'description' => $item['description'] ?? null,
                    'type' => TaskType::tryFrom((string) ($item['type'] ?? '')) ?? TaskType::Task,
                    'priority' => TaskPriority::tryFrom((string) ($item['priority'] ?? '')) ?? TaskPriority::Medium,
                    'due_on' => is_int($offset) ? Carbon::parse($start)->addDays($offset)->toDateString() : null,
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

    public function taskCount(): int
    {
        return count($this->tasks ?? []);
    }
}
