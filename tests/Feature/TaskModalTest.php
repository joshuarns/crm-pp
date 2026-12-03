<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TaskModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_clicking_a_task_opens_it_in_a_modal_and_closes(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory())->create(['key' => 'PW']);
        $task = $project->tasks()->create(['title' => 'Diseño home', 'description' => 'Hero con video']);

        Volt::actingAs($user)->test('tasks.index')
            ->assertDontSee('Página completa')
            ->call('openTask', $task->id)
            ->assertSet('openTaskId', $task->id)
            ->assertSee(['Página completa', 'Hero con video', 'Cerrar'])
            ->call('closeTask')
            ->assertSet('openTaskId', null)
            ->assertDontSee('Página completa');

        // Se puede abrir directo con ?tarea=ID (enlace compartible).
        $this->actingAs($user)->get(route('tasks.index', ['tarea' => $task->id]))->assertOk()->assertSee('Hero con video');
    }

    public function test_unknown_task_does_not_open(): void
    {
        Volt::actingAs($this->userWithRole('colaborador'))->test('tasks.index')
            ->call('openTask', 999)
            ->assertSet('openTaskId', null);
    }

    public function test_deleting_inside_modal_closes_it_without_redirect(): void
    {
        $user = $this->userWithRole('coordinador');
        $task = Project::factory()->for(Client::factory())->create()->tasks()->create(['title' => 'Borrar']);

        Volt::actingAs($user)->test('tasks.show', ['task' => $task, 'modal' => true])
            ->call('delete')
            ->assertNoRedirect()
            ->assertDispatched('task-modal-closed');

        $this->assertModelMissing($task);
    }
}
