<?php

namespace App\Console\Commands;

use App\Models\Task;
use App\Notifications\TaskNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Avisa al responsable de cada tarea abierta que vence mañana o que venció ayer.
 * Pensado para correr una vez al día (cron de cPanel). Si se corre de nuevo el
 * mismo día no duplica avisos.
 */
class NotifyDueTasks extends Command
{
    protected $signature = 'tasks:notify-due';

    protected $description = 'Avisa de tareas que vencen mañana o que acaban de vencer';

    public function handle(): int
    {
        $sent = $this->notify(today()->addDay(), TaskNotification::DUE_SOON)
            + $this->notify(today()->subDay(), TaskNotification::OVERDUE);

        $this->info("Avisos enviados: {$sent}");

        return self::SUCCESS;
    }

    private function notify(Carbon $date, string $kind): int
    {
        $sent = 0;

        $tasks = Task::open()
            ->whereDate('due_on', $date)
            ->whereNotNull('assignee_id')
            ->with(['assignee', 'project'])
            ->get();

        foreach ($tasks as $task) {
            $assignee = $task->assignee;
            if (! $assignee?->active) {
                continue;
            }

            $dedupe = "{$kind}:{$task->id}:{$task->due_on->toDateString()}";
            if ($assignee->notifications()->where('data->dedupe', $dedupe)->exists()) {
                continue;
            }

            $assignee->notify(new TaskNotification($task, $kind, dedupe: $dedupe));
            $sent++;
        }

        return $sent;
    }
}
