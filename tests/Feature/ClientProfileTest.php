<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ClientProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_shows_projects_stats_and_activity(): void
    {
        $user = $this->userWithRole('colaborador');
        $this->actingAs($user);
        $client = Client::factory()->create(['name' => 'Mantelek']);
        $project = Project::factory()->for($client)->create(['name' => 'Página Web', 'key' => 'PW']);
        $project->tasks()->create(['title' => 'Home', 'due_on' => today()->subDay()]);
        $project->tasks()->create(['title' => 'Contacto', 'status' => TaskStatus::Done]);
        $other = Project::factory()->for(Client::factory())->create(['name' => 'Ajeno']);
        $other->tasks()->create(['title' => 'No es de Mantelek']);

        $this->get(route('clients.show', $client))->assertOk()->assertSee('Mantelek');

        $component = Volt::test('clients.show', ['client' => $client])
            ->assertSee(['Página Web', 'PW-1', '50%'])
            ->assertDontSee(['Ajeno', 'No es de Mantelek']);

        $this->assertSame(['projects' => 1, 'open' => 1, 'overdue' => 1, 'done30' => 1], $component->instance()->stats());
    }

    public function test_contacts_can_be_added_edited_with_single_primary_and_deleted(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create();

        $component = Volt::actingAs($user)->test('clients.show', ['client' => $client])
            ->call('newContact')
            ->assertSet('contact_primary', true) // el primero se propone como principal
            ->set('contact_name', 'Laura Gómez')
            ->set('contact_position', 'Marketing')
            ->set('contact_email', 'laura@mantelek.test')
            ->call('saveContact')
            ->assertHasNoErrors()
            ->call('newContact')
            ->assertSet('contact_primary', false)
            ->set('contact_name', 'Pedro Ruiz')
            ->set('contact_primary', true)
            ->call('saveContact')
            ->assertSee(['Laura Gómez', 'Pedro Ruiz', 'Marketing']);

        $laura = $client->contacts()->where('name', 'Laura Gómez')->first();
        $pedro = $client->contacts()->where('name', 'Pedro Ruiz')->first();
        $this->assertFalse($laura->is_primary);
        $this->assertTrue($pedro->is_primary);

        $component->call('editContact', $laura->id)
            ->assertSet('contact_name', 'Laura Gómez')
            ->set('contact_phone', '55 1234 5678')
            ->call('saveContact');
        $this->assertSame('55 1234 5678', $laura->fresh()->phone);

        $component->call('deleteContact', $pedro->id);
        $this->assertDatabaseMissing('client_contacts', ['id' => $pedro->id]);
    }

    public function test_contact_validation(): void
    {
        $user = $this->userWithRole('coordinador');

        Volt::actingAs($user)->test('clients.show', ['client' => Client::factory()->create()])
            ->call('newContact')
            ->set('contact_name', '')
            ->set('contact_email', 'no-es-correo')
            ->call('saveContact')
            ->assertHasErrors(['contact_name', 'contact_email']);
    }

    public function test_links_are_normalized_validated_and_deleted(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create();

        $component = Volt::actingAs($user)->test('clients.show', ['client' => $client])
            ->set('link_label', 'Instagram')
            ->set('link_url', 'www.instagram.com/mantelek')
            ->call('saveLink')
            ->assertHasNoErrors()
            ->assertSee(['Instagram', 'instagram.com']);

        $link = $client->links()->first();
        $this->assertSame('https://www.instagram.com/mantelek', $link->url);

        $component->set('link_label', 'Malo')
            ->set('link_url', 'javascript:alert(1)')
            ->call('saveLink')
            ->assertHasErrors('link_url');

        $component->call('deleteLink', $link->id);
        $this->assertSame(0, $client->links()->count());
    }

    public function test_general_info_can_be_edited(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create(['name' => 'Viejo']);

        Volt::actingAs($user)->test('clients.show', ['client' => $client])
            ->call('editInfo')
            ->assertSet('name', 'Viejo')
            ->set('name', 'Mantelek')
            ->set('notes', 'Cliente desde 2024')
            ->call('saveInfo')
            ->assertHasNoErrors()
            ->assertSet('editingInfo', false);

        $this->assertSame('Mantelek', $client->fresh()->name);
        $this->assertSame('Cliente desde 2024', $client->fresh()->notes);
    }

    public function test_colaborador_can_view_but_not_edit(): void
    {
        $user = $this->userWithRole('colaborador');
        $client = Client::factory()->create();

        Volt::actingAs($user)->test('clients.show', ['client' => $client])
            ->assertDontSee('Editar datos')
            ->call('newContact')
            ->assertForbidden();

        Volt::actingAs($user)->test('clients.show', ['client' => $client])
            ->set('link_label', 'Sitio')
            ->set('link_url', 'https://mantelek.test')
            ->call('saveLink')
            ->assertForbidden();

        $this->assertSame(0, $client->links()->count());
    }

    public function test_cannot_touch_contacts_of_another_company(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create();
        $foreign = Client::factory()->create()->contacts()->create(['name' => 'Ajeno']);

        $this->expectException(ModelNotFoundException::class);

        Volt::actingAs($user)->test('clients.show', ['client' => $client])
            ->call('deleteContact', $foreign->id);
    }
}
