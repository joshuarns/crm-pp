<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\TaskAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProjectDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_is_deleted_with_its_tasks_and_files_after_typing_its_key(): void
    {
        Storage::fake('local');
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory())->create(['key' => 'PW', 'name' => 'Página Web']);
        $task = $project->tasks()->create(['title' => 'Diseño']);
        $task->comments()->create(['body' => 'Hola', 'user_id' => $user->id]);
        Storage::disk('local')->put(TaskAttachment::directoryFor($task->id).'/logo.png', 'x');
        $other = Project::factory()->for(Client::factory())->create();

        $component = Volt::actingAs($user)->test('projects.index')
            ->call('confirmDelete', $project->id)
            ->assertSee('Eliminar proyecto')
            ->set('deleteConfirm', 'XX')
            ->call('destroy')
            ->assertHasErrors('deleteConfirm');
        $this->assertModelExists($project);

        $component->set('deleteConfirm', 'pw') // sin distinguir mayúsculas
            ->call('destroy')
            ->assertHasNoErrors()
            ->assertSet('deletingId', null)
            ->assertDispatched('toast');

        $this->assertModelMissing($project);
        $this->assertModelMissing($task);
        $this->assertDatabaseMissing('task_comments', ['task_id' => $task->id]);
        Storage::disk('local')->assertMissing(TaskAttachment::directoryFor($task->id).'/logo.png');
        $this->assertModelExists($other);
    }

    public function test_colaborador_cannot_delete_projects(): void
    {
        $project = Project::factory()->for(Client::factory())->create();

        Volt::actingAs($this->userWithRole('colaborador'))->test('projects.index')
            ->call('confirmDelete', $project->id)
            ->assertForbidden();

        $this->assertModelExists($project);
    }
}
