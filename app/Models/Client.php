<?php

namespace App\Models;

use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\Storage;

/**
 * Cliente de la empresa. Agrupa sus proyectos.
 */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // Proyectos y tareas se borran en cascada en la BD; aquí se borran los archivos adjuntos.
        static::deleting(function (Client $client) {
            foreach ($client->tasks()->pluck('tasks.id') as $taskId) {
                Storage::disk('local')->deleteDirectory(TaskAttachment::directoryFor($taskId));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(ClientContact::class)->orderByDesc('is_primary')->orderBy('name');
    }

    public function links(): HasMany
    {
        return $this->hasMany(ClientLink::class)->orderBy('label');
    }

    public function tasks(): HasManyThrough
    {
        return $this->hasManyThrough(Task::class, Project::class);
    }

    /**
     * Iniciales para el avatar (máx. 2 letras).
     */
    public function initials(): string
    {
        return mb_strtoupper(collect(preg_split('/\s+/', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $word) => mb_substr($word, 0, 1))
            ->implode(''));
    }
}
