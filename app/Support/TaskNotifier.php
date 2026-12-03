<?php

namespace App\Support;

use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Decide a quién avisar (campana) ante cambios en las tareas.
 * Nunca se avisa a quien hizo la acción ni a usuarios desactivados.
 */
class TaskNotifier
{
    public static function assigned(Task $task): void
    {
        $assignee = $task->assignee()->first();

        if ($assignee && $assignee->active && $assignee->id !== auth()->id()) {
            $assignee->notify(new TaskNotification($task, TaskNotification::ASSIGNED, auth()->user()));
        }
    }

    /**
     * Al terminar una etapa, avisa al responsable de la siguiente etapa
     * abierta del proyecto (en el orden en que se crearon) que ya le toca.
     */
    public static function stageCompleted(Task $task): void
    {
        $next = Task::query()
            ->where('project_id', $task->project_id)
            ->where(fn ($query) => $query->where('stage_position', '>', $task->stage_position)
                ->orWhere(fn ($query) => $query->where('stage_position', $task->stage_position)->where('id', '>', $task->id)))
            ->open()
            ->stageOrder()
            ->with('assignee')
            ->first();

        $assignee = $next?->assignee;

        if ($assignee && $assignee->active && $assignee->id !== auth()->id()) {
            $assignee->notify(new TaskNotification($next, TaskNotification::YOUR_TURN, auth()->user(), $task->title));
        }
    }

    /**
     * Menciones (@Nombre) reciben «te mencionó»; responsable, quien creó la
     * tarea y quienes ya comentaron reciben «comentó».
     */
    public static function commented(TaskComment $comment): void
    {
        $task = $comment->task;
        $author = $comment->user;
        $excerpt = Str::limit(trim($comment->body), 140);

        $mentioned = self::mentionedUsers($comment->body)
            ->reject(fn (User $user) => $user->id === $author?->id);

        Notification::send($mentioned, new TaskNotification($task, TaskNotification::MENTION, $author, $excerpt));

        $participantIds = collect([$task->assignee_id, $task->reporter_id])
            ->merge($task->comments()->whereKeyNot($comment->id)->pluck('user_id'))
            ->filter()
            ->unique()
            ->reject(fn ($id) => $id === $author?->id || $mentioned->contains('id', $id));

        $participants = User::whereIn('id', $participantIds)->where('active', true)->get();

        Notification::send($participants, new TaskNotification($task, TaskNotification::COMMENT, $author, $excerpt));
    }

    /**
     * Usuarios activos mencionados como «@Nombre Completo» (sin distinguir mayúsculas).
     *
     * @return Collection<int, User>
     */
    public static function mentionedUsers(string $body): Collection
    {
        if (! str_contains($body, '@')) {
            return collect();
        }

        $users = User::where('active', true)->get();
        $byName = $users->keyBy(fn (User $user) => mb_strtolower($user->name));

        // Nombres más largos primero: «@Ana López» no menciona también a «Ana».
        $pattern = $byName->keys()
            ->sortByDesc(fn ($name) => mb_strlen($name))
            ->map(fn ($name) => preg_quote($name, '/'))
            ->implode('|');

        if ($pattern === '' || ! preg_match_all('/@('.$pattern.')(?![\p{L}\p{N}])/iu', $body, $matches)) {
            return collect();
        }

        return collect($matches[1])
            ->map(fn ($name) => $byName->get(mb_strtolower($name)))
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * Texto de un comentario, escapado, con las menciones resaltadas.
     *
     * @param  iterable<string>  $names
     */
    public static function highlightMentions(string $body, iterable $names): string
    {
        $html = e($body);

        // Una sola pasada con los nombres más largos primero (evita resaltar «@Ana» dentro de «@Ana López»).
        $pattern = collect($names)->filter()->unique()
            ->sortByDesc(fn ($name) => mb_strlen($name))
            ->map(fn ($name) => preg_quote(e($name), '/'))
            ->implode('|');

        if ($pattern !== '') {
            $html = preg_replace('/@(?:'.$pattern.')(?![\p{L}\p{N}])/iu', '<span class="mention">$0</span>', $html);
        }

        return $html;
    }
}
