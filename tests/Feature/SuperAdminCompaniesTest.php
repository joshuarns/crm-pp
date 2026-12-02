<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Company;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\TestCase;

class SuperAdminCompaniesTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::factory()->create(['is_super_admin' => true, 'company_id' => null]);
    }

    private function company(string $name = 'ACME'): Company
    {
        return Company::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.uniqid(),
            'brand_color' => '#4f46e5',
            'timezone' => 'America/Mexico_City',
            'active' => true,
        ]);
    }

    public function test_delete_requires_exact_name_confirmation(): void
    {
        $company = $this->company('ACME');

        Volt::actingAs($this->superAdmin())
            ->test('superadmin.companies')
            ->call('confirmDelete', $company->id)
            ->set('deleteConfirm', 'nombre incorrecto')
            ->call('destroy')
            ->assertHasErrors('deleteConfirm');

        $this->assertDatabaseHas('companies', ['id' => $company->id]);
    }

    public function test_super_admin_can_delete_company_and_its_data(): void
    {
        $company = $this->company('ACME');

        $task = Task::factory()->for(Project::factory()->for(Client::factory()->for($company)))->create();

        Volt::actingAs($this->superAdmin())
            ->test('superadmin.companies')
            ->call('confirmDelete', $company->id)
            ->set('deleteConfirm', 'ACME')
            ->call('destroy')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('companies', ['id' => $company->id]);
        $this->assertDatabaseMissing('tasks', ['id' => $task->id]); // cascada
        $this->assertDatabaseMissing('projects', ['id' => $task->project_id]);
    }
}
