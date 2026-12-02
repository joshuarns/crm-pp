<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TaskManagementTest extends TestCase
{
    use RefreshDatabase;

    private function taskFor(User $user, array $attributes = []): Task
    {
        $project = Project::factory()->for(Client::factory()->for($user->company))->create();

        return $project->tasks()->create(['title' => 'Tarea', ...$attributes]);
    }

    public function test_changing_assignee_saves_and_logs_it(): void
    {
        $user = $this->companyUser('colaborador');
        $task = $this->taskFor($user);

        Volt::actingAs($user)->test('tasks.show', ['task' => $task])
            ->set('assignee_id', (string) $user->id)
            ->assertHasNoErrors();

        $this->assertSame($user->id, $task->fresh()->assignee_id);
        $this->assertDatabaseHas('task_events', ['task_id' => $task->id, 'description' => "asignó la tarea a {$user->name}"]);
    }

    public function test_can_comment_on_a_task(): void
    {
        $user = $this->companyUser('colaborador');
        $task = $this->taskFor($user);

        Volt::actingAs($user)->test('tasks.show', ['task' => $task])
            ->set('comment', 'Listo para revisión')
            ->call('addComment')
            ->assertHasNoErrors()
            ->assertSee('Listo para revisión');

        $this->assertDatabaseHas('task_comments', ['task_id' => $task->id, 'user_id' => $user->id, 'company_id' => $user->company_id]);
    }

    public function test_colaborador_cannot_delete_tasks_but_coordinador_can(): void
    {
        $member = $this->companyUser('colaborador');
        $task = $this->taskFor($member);

        Volt::actingAs($member)->test('tasks.show', ['task' => $task])
            ->call('delete')
            ->assertForbidden();

        $coordinator = User::factory()->create(['company_id' => $member->company_id]);
        $coordinator->assignRole('coordinador');

        Volt::actingAs($coordinator)->test('tasks.show', ['task' => $task])
            ->call('delete')
            ->assertRedirect(route('projects.show', $task->project_id));

        $this->assertModelMissing($task);
    }

    public function test_pending_list_filters_mine_and_overdue(): void
    {
        $user = $this->companyUser('colaborador');
        $this->taskFor($user, ['title' => 'Mía vencida', 'assignee_id' => $user->id, 'due_on' => today()->subDay()]);
        $this->taskFor($user, ['title' => 'Mía al día', 'assignee_id' => $user->id, 'due_on' => today()->addDay()]);
        $this->taskFor($user, ['title' => 'De otro']);
        $this->taskFor($user, ['title' => 'Mía terminada', 'assignee_id' => $user->id, 'status' => TaskStatus::Done]);
        Task::factory()->create(['title' => 'Otra empresa']);

        Volt::actingAs($user)->test('tasks.index')
            ->assertSee(['Mía vencida', 'Mía al día', 'De otro'])
            ->assertDontSee(['Mía terminada', 'Otra empresa'])
            ->set('assignee', 'yo')
            ->assertSee('Mía al día')
            ->assertDontSee('De otro')
            ->set('overdueOnly', true)
            ->assertSee('Mía vencida')
            ->assertDontSee('Mía al día');
    }

    public function test_complete_from_list_marks_task_done(): void
    {
        $user = $this->companyUser('colaborador');
        $task = $this->taskFor($user);

        Volt::actingAs($user)->test('tasks.index')->call('complete', $task->id);

        $this->assertSame(TaskStatus::Done, $task->fresh()->status);
    }

    public function test_dashboard_loads_with_counts(): void
    {
        $user = $this->companyUser('colaborador');
        $this->taskFor($user, ['title' => 'Urgente de hoy', 'assignee_id' => $user->id, 'due_on' => today()->subDays(2)]);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Urgente de hoy')
            ->assertSee('Vencidas del equipo');
    }
}
