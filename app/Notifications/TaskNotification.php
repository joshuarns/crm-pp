<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Aviso dentro del sistema (campana) sobre una tarea.
 * Tipos: assigned, comment, mention, due_soon, overdue, your_turn.
 */
class TaskNotification extends Notification
{
    public const ASSIGNED = 'assigned';

    public const COMMENT = 'comment';

    public const MENTION = 'mention';

    public const DUE_SOON = 'due_soon';

    public const OVERDUE = 'overdue';

    /** Terminaron la etapa anterior: ya puede empezar la suya. */
    public const YOUR_TURN = 'your_turn';

    public function __construct(
        public Task $task,
        public string $kind,
        public ?User $actor = null,
        public ?string $excerpt = null,
        public ?string $dedupe = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->task->loadMissing('project');

        return [
            'kind' => $this->kind,
            'task_id' => $this->task->id,
            'task_key' => $this->task->key(),
            'task_title' => $this->task->title,
            'project_name' => $this->task->project?->name,
            'actor_name' => $this->actor?->name,
            'excerpt' => $this->excerpt,
            'dedupe' => $this->dedupe,
        ];
    }

    /**
     * Texto del aviso a partir de los datos guardados.
     *
     * @param  array<string, mixed>  $data
     */
    public static function message(array $data): string
    {
        $actor = $data['actor_name'] ?? 'Alguien';
        $task = trim(($data['task_key'] ?? '').' · '.($data['task_title'] ?? ''), ' ·');

        return match ($data['kind'] ?? null) {
            self::ASSIGNED => "{$actor} te asignó {$task}",
            self::COMMENT => "{$actor} comentó en {$task}",
            self::MENTION => "{$actor} te mencionó en {$task}",
            self::DUE_SOON => "{$task} vence mañana",
            self::OVERDUE => "{$task} está vencida",
            self::YOUR_TURN => "Te toca: {$task}. {$actor} terminó la etapa anterior",
            default => $task,
        };
    }
}
