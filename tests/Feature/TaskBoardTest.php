<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TaskBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_board_groups_tasks_by_status_and_respects_filters(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory()->create(['name' => 'Mantelek']))->create(['name' => 'Página Web']);
        $project->tasks()->create(['title' => 'Diseño home']);
        $project->tasks()->create(['title' => 'Maquetado', 'status' => TaskStatus::InProgress]);
        $project->tasks()->create(['title' => 'Cotización', 'status' => TaskStatus::Done]);
        $old = $project->tasks()->create(['title' => 'Vieja hecha', 'status' => TaskStatus::Done]);
        $old->forceFill(['completed_at' => now()->subDays(30)])->saveQuietly();
        Project::factory()->for(Client::factory())->create()->tasks()->create(['title' => 'De otra empresa']);

        $component = Volt::actingAs($user)->test('tasks.index')
            ->set('view', 'tablero')
            ->set('project', (string) $project->id)
            ->assertSee(['Tablero', 'Diseño home', 'Maquetado', 'Cotización', 'Mantelek · Página Web'])
            ->assertDontSee(['Vieja hecha', 'De otra empresa']);

        $board = $component->instance()->board();
        $this->assertSame(['Diseño home'], $board[TaskStatus::Todo->value]->pluck('title')->all());
        $this->assertSame(['Maquetado'], $board[TaskStatus::InProgress->value]->pluck('title')->all());

        $this->get(route('tasks.index', ['vista' => 'tablero']))->assertOk();
    }

    public function test_dropping_a_card_changes_its_status(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = Project::factory()->for(Client::factory())->create()->tasks()->create(['title' => 'Diseño']);

        Volt::actingAs($user)->test('tasks.index')
            ->set('view', 'tablero')
            ->call('moveTask', $task->id, TaskStatus::Review->value)
            ->assertDispatched('toast');

        $this->assertSame(TaskStatus::Review, $task->fresh()->status);

        Volt::actingAs($user)->test('tasks.index')
            ->call('moveTask', $task->id, 'no-existe')
            ->assertStatus(422);
    }
}
