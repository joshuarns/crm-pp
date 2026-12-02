<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Company;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\CompanyProvisioner;
use App\Support\Tenancy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class CompanyTenancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_provision_creates_company_admin(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $company = Company::factory()->create();
        $admin = app(CompanyProvisioner::class)->provision($company, [
            'name' => 'Admin Acme', 'email' => 'admin@acme.test', 'password' => 'password12',
        ]);

        $this->assertTrue($admin->hasRole('administrador'));
        $this->assertSame($company->id, $admin->company_id);
    }

    public function test_data_is_isolated_between_companies(): void
    {
        $tenancy = app(Tenancy::class);
        [$first, $second] = Company::factory()->count(2)->create();

        $tenancy->set($first->id);
        Client::create(['name' => 'Cliente Uno']);

        $tenancy->set($second->id);
        Client::create(['name' => 'Cliente Dos']);

        $tenancy->set($first->id);
        $this->assertSame(['Cliente Uno'], Client::pluck('name')->all());

        $tenancy->set($second->id);
        $this->assertSame(['Cliente Dos'], Client::pluck('name')->all());

        // Sin tenant (super-admin) ve ambas.
        $tenancy->set(null);
        $this->assertSame(2, Client::count());
    }

    public function test_task_numbers_are_consecutive_per_project(): void
    {
        $user = $this->companyUser();
        $project = Project::factory()->for(Client::factory()->for($user->company))->create(['key' => 'WEB']);
        $other = Project::factory()->for(Client::factory()->for($user->company))->create(['key' => 'APP']);

        $first = $project->tasks()->create(['title' => 'Uno']);
        $second = $project->tasks()->create(['title' => 'Dos']);
        $elsewhere = $other->tasks()->create(['title' => 'Otro']);

        $this->assertSame('WEB-1', $first->key());
        $this->assertSame('WEB-2', $second->key());
        $this->assertSame('APP-1', $elsewhere->key());
        $this->assertSame($user->company_id, $first->company_id);
    }

    public function test_user_cannot_open_another_companys_project_or_task(): void
    {
        $task = Task::factory()->create();
        $user = $this->companyUser('administrador');

        $this->actingAs($user)->get(route('projects.show', $task->project_id))->assertNotFound();
        $this->actingAs($user)->get(route('tasks.show', $task))->assertNotFound();
    }

    public function test_super_admin_is_sent_to_platform_panel(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)->get(route('dashboard'))->assertRedirect(route('superadmin.companies'));
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = $this->companyUser('colaborador');
        $user->update(['active' => false]);

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasErrors('form.email');

        $this->assertGuest();
    }

    public function test_deactivated_company_logs_out_its_users(): void
    {
        $user = $this->companyUser('colaborador');
        $user->company->update(['active' => false]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
