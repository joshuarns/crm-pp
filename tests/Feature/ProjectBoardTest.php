<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProjectBoardTest extends TestCase
{
    use RefreshDatabase;

    private function projectFor(User $user): Project
    {
        return Project::factory()->for(Client::factory()->for($user->company))->create(['key' => 'WEB']);
    }

    public function test_board_renders_tasks_in_their_columns(): void
    {
        $user = $this->companyUser('colaborador');
        $project = $this->projectFor($user);
        $project->tasks()->create(['title' => 'Diseñar home', 'status' => TaskStatus::InProgress]);

        $this->actingAs($user)->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('Diseñar home')
            ->assertSee('WEB-1');
    }

    public function test_moving_a_task_changes_status_order_and_logs_history(): void
    {
        $user = $this->companyUser('colaborador');
        $project = $this->projectFor($user);
        $a = $project->tasks()->create(['title' => 'A', 'status' => TaskStatus::Review]);
        $b = $project->tasks()->create(['title' => 'B']);

        Volt::actingAs($user)->test('projects.show', ['project' => $project])
            ->call('moveTask', $b->id, 'review', [$b->id, $a->id]);

        $b->refresh();
        $this->assertSame(TaskStatus::Review, $b->status);
        $this->assertSame(0, $b->position);
        $this->assertSame(1, $a->fresh()->position);
        $this->assertDatabaseHas('task_events', ['task_id' => $b->id, 'user_id' => $user->id, 'description' => 'cambió el estado de «Pendiente» a «En revisión»']);
    }

    public function test_moving_to_done_sets_completed_at(): void
    {
        $user = $this->companyUser('colaborador');
        $task = $this->projectFor($user)->tasks()->create(['title' => 'A']);

        Volt::actingAs($user)->test('projects.show', ['project' => $task->project])
            ->call('moveTask', $task->id, 'done', [$task->id]);

        $this->assertNotNull($task->fresh()->completed_at);
    }

    public function test_cannot_move_a_task_from_another_project(): void
    {
        $user = $this->companyUser('colaborador');
        $project = $this->projectFor($user);
        $foreign = Task::factory()->create();

        $this->expectException(ModelNotFoundException::class);

        Volt::actingAs($user)->test('projects.show', ['project' => $project])
            ->call('moveTask', $foreign->id, 'done', [$foreign->id]);
    }

    public function test_quick_add_creates_task_in_column(): void
    {
        $user = $this->companyUser('colaborador');
        $project = $this->projectFor($user);

        Volt::actingAs($user)->test('projects.show', ['project' => $project])
            ->call('quickAdd', 'in_progress', '  Revisar SEO  ');

        $task = $project->tasks()->sole();
        $this->assertSame('Revisar SEO', $task->title);
        $this->assertSame(TaskStatus::InProgress, $task->status);
        $this->assertSame($user->id, $task->reporter_id);
    }

    public function test_create_modal_validates_assignee_belongs_to_company(): void
    {
        $user = $this->companyUser('colaborador');
        $project = $this->projectFor($user);
        $outsider = User::factory()->create();

        Volt::actingAs($user)->test('tasks.create', ['projectId' => $project->id])
            ->call('openModal')
            ->set('title', 'Nueva')
            ->set('assignee_id', (string) $outsider->id)
            ->call('save')
            ->assertHasErrors('assignee_id');

        Volt::actingAs($user)->test('tasks.create', ['projectId' => $project->id])
            ->call('openModal', 'review')
            ->set('title', 'Nueva')
            ->set('assignee_id', (string) $user->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('task-created');

        $this->assertDatabaseHas('tasks', ['project_id' => $project->id, 'title' => 'Nueva', 'status' => 'review', 'assignee_id' => $user->id]);
    }
}
