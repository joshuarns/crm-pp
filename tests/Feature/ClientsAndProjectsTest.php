<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ClientsAndProjectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinator_creates_client_in_own_company(): void
    {
        $user = $this->companyUser('coordinador');

        Volt::actingAs($user)->test('clients.index')
            ->call('create')
            ->set('name', 'Mueblería Norte')
            ->set('email', 'contacto@norte.test')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('clients', ['name' => 'Mueblería Norte', 'company_id' => $user->company_id]);
    }

    public function test_colaborador_cannot_create_clients(): void
    {
        $user = $this->companyUser('colaborador');

        Volt::actingAs($user)->test('clients.index')
            ->set('name', 'X')
            ->call('save')
            ->assertForbidden();
    }

    public function test_project_creation_suggests_key_and_redirects_to_board(): void
    {
        $user = $this->companyUser('coordinador');
        $client = Client::factory()->for($user->company)->create();

        $component = Volt::actingAs($user)->test('projects.index')
            ->call('create')
            ->set('client_id', (string) $client->id)
            ->set('name', 'Sitio Web Corporativo')
            ->assertSet('key', 'SWC')
            ->call('save')
            ->assertHasNoErrors();

        $project = Project::sole();
        $component->assertRedirect(route('projects.show', $project));
        $this->assertSame($user->company_id, $project->company_id);
    }

    public function test_project_key_is_unique_per_company_only(): void
    {
        $user = $this->companyUser('coordinador');
        $client = Client::factory()->for($user->company)->create();
        Project::factory()->for($client)->create(['key' => 'WEB']);
        Project::factory()->create(['key' => 'APP']); // otra empresa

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
            ->assertHasNoErrors();
    }

    public function test_project_cannot_use_client_from_another_company(): void
    {
        $user = $this->companyUser('coordinador');
        $foreignClient = Client::factory()->create();

        Volt::actingAs($user)->test('projects.index')
            ->set('client_id', (string) $foreignClient->id)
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
