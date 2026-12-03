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
