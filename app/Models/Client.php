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
     * Enlace wa.me con el número solo en dígitos (10 dígitos = México, se antepone 52).
     */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->whatsapp_number);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 10) {
            $digits = '52'.$digits;
        }

        $url = 'https://wa.me/'.$digits;

        return $this->whatsapp_message ? $url.'?text='.rawurlencode($this->whatsapp_message) : $url;
    }

    /**
     * Código HTML del botón para pegar en la web, con el código de clic dentro del onclick.
     */
    public function whatsappButtonHtml(): ?string
    {
        $url = $this->whatsappUrl();

        if (! $url) {
            return null;
        }

        $lines = [
            '<a href="'.e($url).'"',
            '   target="_blank"',
            '   rel="noopener noreferrer"',
        ];

        if (filled($this->whatsapp_onclick)) {
            // Comillas simples quedan tal cual; las dobles, & y < > se escapan para no romper el atributo.
            $lines[] = '   onclick="'.htmlspecialchars(trim($this->whatsapp_onclick), ENT_COMPAT | ENT_HTML5, 'UTF-8').'"';
        }

        $lines[array_key_last($lines)] .= '>';
        $lines[] = '   '.e($this->whatsapp_label ?: 'Contactar por WhatsApp');
        $lines[] = '</a>';

        return implode("\n", $lines);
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
