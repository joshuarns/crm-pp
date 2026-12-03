<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return $this->userWithRole('administrador');
    }

    public function test_admin_can_create_a_user_with_role(): void
    {
        $admin = $this->admin();

        Volt::actingAs($admin)
            ->test('users.index')
            ->set('name', 'Nueva Colaboradora')
            ->set('email', 'nueva@demo.test')
            ->set('role', 'colaborador')
            ->set('password', 'secret123')
            ->call('save')
            ->assertHasNoErrors();

        $user = User::where('email', 'nueva@demo.test')->first();

        $this->assertNotNull($user);
        $this->assertTrue($user->active);
        $this->assertTrue($user->hasRole('colaborador'));
        $this->assertTrue(Hash::check('secret123', $user->password));
    }

    public function test_password_is_required_on_create(): void
    {
        Volt::actingAs($this->admin())
            ->test('users.index')
            ->set('name', 'Sin Clave')
            ->set('email', 'sinclave@demo.test')
            ->set('role', 'colaborador')
            ->call('save')
            ->assertHasErrors(['password']);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'repetido@demo.test']);

        Volt::actingAs($this->admin())
            ->test('users.index')
            ->set('name', 'Otro')
            ->set('email', 'repetido@demo.test')
            ->set('role', 'colaborador')
            ->set('password', 'secret123')
            ->call('save')
            ->assertHasErrors(['email']);
    }

    public function test_editing_without_password_keeps_it(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['password' => Hash::make('original1')]);
        $user->assignRole('colaborador');

        Volt::actingAs($admin)
            ->test('users.index')
            ->call('edit', $user->id)
            ->set('name', 'Nombre Editado')
            ->set('password', '')
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('Nombre Editado', $user->name);
        $this->assertTrue(Hash::check('original1', $user->password));
    }

    public function test_admin_can_deactivate_another_user_but_not_self(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create(['active' => true]);
        $member->assignRole('colaborador');

        $component = Volt::actingAs($admin)->test('users.index');

        $component->call('toggle', $member->id);
        $this->assertFalse($member->fresh()->active);

        $component->call('toggle', $admin->id);
        $this->assertTrue($admin->fresh()->active); // no puede desactivarse a sí mismo
    }

    public function test_team_page_shows_workload_to_everyone(): void
    {
        $member = $this->userWithRole('colaborador');
        $project = Project::factory()->for(Client::factory())->create();
        $project->tasks()->create(['title' => 'Diseñar banner', 'assignee_id' => $member->id]);
        $project->tasks()->create(['title' => 'Atrasada', 'assignee_id' => $member->id, 'due_on' => today()->subDay()]);

        $this->actingAs($member)->get(route('users.index'))
            ->assertOk()
            ->assertSee(['Colaboradores', $member->name, 'Diseñar banner', 'Ver sus 2 tareas'])
            ->assertDontSee('Nuevo colaborador');

        $user = Volt::actingAs($member)->test('users.index')->instance()->users()->firstWhere('id', $member->id);
        $this->assertSame(2, $user->open_count);
        $this->assertSame(1, $user->overdue_count);
    }

    public function test_colaborador_cannot_manage_users(): void
    {
        $member = $this->userWithRole('colaborador');
        $other = $this->userWithRole('colaborador');

        Volt::actingAs($member)->test('users.index')->call('startCreate')->assertForbidden();
        Volt::actingAs($member)->test('users.index')->call('edit', $other->id)->assertForbidden();
        Volt::actingAs($member)->test('users.index')
            ->set('name', 'Intruso')->set('email', 'x@demo.test')->set('role', 'administrador')->set('password', 'secret123')
            ->call('save')->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'x@demo.test']);
    }

    public function test_old_users_url_redirects(): void
    {
        $this->actingAs($this->admin())->get('/usuarios')->assertRedirect('/colaboradores');
    }
}
