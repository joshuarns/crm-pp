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
