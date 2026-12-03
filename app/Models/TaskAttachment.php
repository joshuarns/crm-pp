<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Archivo adjunto a una tarea. Se guarda en el disco privado (no es público)
 * y se sirve solo a usuarios autenticados a través de una ruta.
 */
class TaskAttachment extends Model
{
    /** Imágenes que se pueden mostrar en línea (SVG queda fuera: puede llevar scripts). */
    public const PREVIEWABLE_IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::deleted(function (TaskAttachment $attachment) {
            Storage::disk('local')->delete($attachment->path);
        });
    }

    public static function directoryFor(int $taskId): string
    {
        return 'attachments/tasks/'.$taskId;
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, self::PREVIEWABLE_IMAGES, true);
    }

    /**
     * Se puede abrir en el navegador (imágenes seguras y PDF); el resto se descarga.
     */
    public function isInline(): bool
    {
        return $this->isImage() || $this->mime_type === 'application/pdf';
    }

    public function extension(): string
    {
        return mb_strtoupper(pathinfo($this->name, PATHINFO_EXTENSION) ?: 'archivo');
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->size;

        return match (true) {
            $bytes >= 1048576 => number_format($bytes / 1048576, 1).' MB',
            $bytes >= 1024 => number_format($bytes / 1024).' KB',
            default => $bytes.' B',
        };
    }

    public function url(bool $download = false): string
    {
        return route('tasks.attachments.show', ['task' => $this->task_id, 'attachment' => $this->id] + ($download ? ['descargar' => 1] : []));
    }
}
