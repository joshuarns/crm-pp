<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ClientsAndProjectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinator_creates_company_client(): void
    {
        $user = $this->userWithRole('coordinador');

        Volt::actingAs($user)->test('clients.index')
            ->call('create')
            ->set('name', 'Mueblería Norte')
            ->set('email', 'contacto@norte.test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('clients', ['name' => 'Mueblería Norte']);
    }

    public function test_colaborador_cannot_create_clients(): void
    {
        $user = $this->userWithRole('colaborador');

        Volt::actingAs($user)->test('clients.index')
            ->set('name', 'X')
            ->call('save')
            ->assertForbidden();
    }

    public function test_coordinator_deletes_company_with_its_projects_and_tasks(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create(['name' => 'Mantelek']);
        $project = Project::factory()->for($client)->create();
        $task = Task::factory()->for($project)->create();
        $other = Client::factory()->create();

        $component = Volt::actingAs($user)->test('clients.index')
            ->call('confirmDelete', $client->id)
            ->set('deleteConfirm', 'Otro nombre')
            ->call('destroy')
            ->assertHasErrors('deleteConfirm');

        $this->assertDatabaseHas('clients', ['id' => $client->id]);

        $component->set('deleteConfirm', 'Mantelek')
            ->call('destroy')
            ->assertHasNoErrors()
            ->assertSet('deletingId', null);

        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $this->assertDatabaseMissing('tasks', ['id' => $task->id]);
        $this->assertDatabaseHas('clients', ['id' => $other->id]);
    }

    public function test_colaborador_cannot_delete_companies(): void
    {
        $user = $this->userWithRole('colaborador');
        $client = Client::factory()->create();

        Volt::actingAs($user)->test('clients.index')
            ->call('confirmDelete', $client->id)
            ->assertForbidden();

        $this->assertDatabaseHas('clients', ['id' => $client->id]);
    }

    public function test_project_creation_suggests_key_and_redirects_to_board(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create();

        $component = Volt::actingAs($user)->test('projects.index')
            ->call('create')
            ->set('client_id', (string) $client->id)
            ->set('name', 'Sitio Web Corporativo')
            ->assertSet('key', 'SWC')
            ->call('save')
            ->assertHasNoErrors();

        $project = Project::sole();
        $component->assertRedirect(route('projects.show', $project));
    }

    public function test_project_key_is_unique(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create();
        Project::factory()->for($client)->create(['key' => 'WEB']);
        Project::factory()->create(['key' => 'APP']); // otra empresa (cliente)

        Volt::actingAs($user)->test('projects.index')
            ->set('client_id', (string) $client->id)
            ->set('name', 'Otro')
            ->set('key', 'web')
            ->call('save')
            ->assertHasErrors('key');

        Volt::actingAs($user)->test('projects.index')
            ->set('client_id', (string) $client->id)
            ->set('name', 'App móvil')
            ->set('key', 'APP')
            ->call('save')
            ->assertHasErrors('key');

        Volt::actingAs($user)->test('projects.index')
            ->set('client_id', (string) $client->id)
            ->set('name', 'App móvil')
            ->set('key', 'MOV')
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_project_requires_existing_client(): void
    {
        $user = $this->userWithRole('coordinador');

        Volt::actingAs($user)->test('projects.index')
            ->set('client_id', '999999')
            ->set('name', 'Intruso')
            ->set('key', 'INT')
            ->call('save')
            ->assertHasErrors('client_id');
    }

    public function test_suggest_key(): void
    {
        $this->assertSame('TIEN', Project::suggestKey('Tienda'));
        $this->assertSame('CBF', Project::suggestKey('Campaña Black Friday'));
        $this->assertSame('PRY', Project::suggestKey('  '));
    }
}
