<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProjectTypesTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_requires_projects_permission(): void
    {
        $this->actingAs($this->userWithRole('colaborador'))
            ->get(route('settings.project-types'))
            ->assertForbidden();

        $this->actingAs($this->userWithRole('coordinador'))
            ->get(route('settings.project-types'))
            ->assertOk()
            ->assertSee('Tipos de proyecto');
    }

    public function test_type_is_created_with_pasted_and_typed_stages(): void
    {
        $user = $this->userWithRole('coordinador');

        Volt::actingAs($user)->test('settings.project-types')
            ->call('create')
            ->set('name', 'Página web')
            ->set('description', 'Sitio nuevo o rediseño')
            ->set('newStage', 'Cotización → aprobación → contenidos')
            ->call('addStage')
            ->assertCount('stages', 3)
            ->set('newStage', 'publicación')
            ->call('addStage')
            ->set('stages.1.duration', '3')
            ->call('moveStage', 3, -1) // publicación antes que contenidos
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee(['Página web', 'Sitio nuevo o rediseño', 'Cotización → Aprobación → Publicación → Contenidos']);

        $type = ProjectTemplate::sole();
        $this->assertSame(['Cotización', 'Aprobación', 'Publicación', 'Contenidos'], $type->stageTitles());
        $this->assertSame(3, $type->tasks[1]['duration']);
        $this->assertNull($type->tasks[0]['duration']);
    }

    public function test_stage_description_is_saved_edited_and_copied_to_project(): void
    {
        $user = $this->userWithRole('coordinador');

        $component = Volt::actingAs($user)->test('settings.project-types')
            ->call('create')
            ->set('name', 'Página web')
            ->set('newStage', "Cotización\nDiseño")
            ->call('addStage')
            ->set('stages.0.description', '  Enviar propuesta con alcance y precio  ')
            ->call('save')
            ->assertHasNoErrors();

        $type = ProjectTemplate::sole();
        $this->assertSame('Enviar propuesta con alcance y precio', $type->tasks[0]['description']);
        $this->assertNull($type->tasks[1]['description']);

        $component->call('edit', $type->id)
            ->assertSet('stages.0.description', 'Enviar propuesta con alcance y precio')
            ->set('stages.1.description', 'Home y secciones interiores')
            ->call('save');

        $project = Project::factory()->for(Client::factory())->create();
        $type->fresh()->applyTo($project);

        $this->assertSame(
            ['Enviar propuesta con alcance y precio', 'Home y secciones interiores'],
            $project->tasks()->stageOrder()->pluck('description')->all(),
        );
    }

    public function test_stages_are_unlimited(): void
    {
        Volt::actingAs($this->userWithRole('coordinador'))->test('settings.project-types')
            ->call('create')
            ->set('name', 'Proyecto largo')
            ->set('newStage', implode("\n", array_map(fn ($i) => "Etapa {$i}", range(1, 150))))
            ->call('addStage')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertCount(150, ProjectTemplate::sole()->tasks);
    }

    public function test_new_project_button_from_company_opens_form_with_company(): void
    {
        $user = $this->userWithRole('coordinador');
        $client = Client::factory()->create(['name' => 'Mantelek']);
        ProjectTemplate::create(['name' => 'SEO', 'tasks' => [['title' => 'Auditoría'], ['title' => 'Reporte']]]);

        $this->actingAs($user)->get(route('clients.show', $client))
            ->assertSee(route('projects.index', ['cliente' => $client->id, 'nuevo' => 1]));

        $this->actingAs($user)->get(route('projects.index', ['cliente' => $client->id, 'nuevo' => 1]))
            ->assertOk()
            ->assertSee(['Nuevo proyecto', 'Tipo de proyecto', 'SEO']);
    }

    public function test_validation_requires_name_and_stages(): void
    {
        Volt::actingAs($this->userWithRole('coordinador'))->test('settings.project-types')
            ->call('create')
            ->call('save')
            ->assertHasErrors(['name', 'stages']);

        $this->assertSame(0, ProjectTemplate::count());
    }

    public function test_type_can_be_edited_keeping_subtasks_of_stages(): void
    {
        $user = $this->userWithRole('coordinador');
        $type = ProjectTemplate::create(['name' => 'SEO', 'tasks' => [
            ['title' => 'Auditoría', 'type' => 'task', 'priority' => 'high', 'due_offset' => 5, 'subtasks' => ['Velocidad', 'Indexación']],
            ['title' => 'Reporte', 'due_offset' => null, 'subtasks' => []],
        ]]);

        Volt::actingAs($user)->test('settings.project-types')
            ->call('edit', $type->id)
            ->assertSet('name', 'SEO')
            ->assertSet('stages.0.duration', '5')
            ->set('stages.0.title', 'Auditoría técnica')
            ->call('removeStage', 1)
            ->call('save')
            ->assertHasNoErrors();

        $tasks = $type->fresh()->tasks;
        $this->assertCount(1, $tasks);
        $this->assertSame('Auditoría técnica', $tasks[0]['title']);
        $this->assertSame(['Velocidad', 'Indexación'], $tasks[0]['subtasks']);
        $this->assertSame('high', $tasks[0]['priority']);
    }

    public function test_types_can_be_reordered(): void
    {
        $user = $this->userWithRole('coordinador');
        $a = ProjectTemplate::create(['name' => 'Página web', 'position' => 1, 'tasks' => []]);
        $b = ProjectTemplate::create(['name' => 'SEO', 'position' => 2, 'tasks' => []]);

        Volt::actingAs($user)->test('settings.project-types')->call('moveType', $b->id, -1);

        $this->assertSame(['SEO', 'Página web'], ProjectTemplate::orderBy('position')->pluck('name')->all());
    }

    public function test_deleting_type_keeps_projects_and_their_tasks(): void
    {
        $user = $this->userWithRole('coordinador');
        $type = ProjectTemplate::create(['name' => 'Video', 'tasks' => [['title' => 'Guion']]]);
        $project = Project::factory()->for(Client::factory())->create(['project_template_id' => $type->id]);
        $type->applyTo($project);

        Volt::actingAs($user)->test('settings.project-types')
            ->call('delete', $type->id)
            ->assertDispatched('toast');

        $this->assertModelMissing($type);
        $this->assertNull($project->fresh()->project_template_id);
        $this->assertSame(1, $project->tasks()->count());
    }

    public function test_colaborador_cannot_manage_types(): void
    {
        $type = ProjectTemplate::create(['name' => 'Video', 'tasks' => []]);

        Volt::actingAs($this->userWithRole('colaborador'))->test('settings.project-types')
            ->call('delete', $type->id)
            ->assertForbidden();

        $this->assertModelExists($type);
    }

    public function test_projects_can_be_filtered_by_type_and_show_it(): void
    {
        $user = $this->userWithRole('colaborador');
        $seo = ProjectTemplate::create(['name' => 'SEO', 'tasks' => []]);
        Project::factory()->for(Client::factory())->create(['name' => 'Posicionamiento', 'project_template_id' => $seo->id]);
        Project::factory()->for(Client::factory())->create(['name' => 'Otro proyecto']);

        Volt::actingAs($user)->test('projects.index')
            ->assertSee(['Posicionamiento', 'Otro proyecto'])
            ->set('typeFilter', (string) $seo->id)
            ->assertSee('Posicionamiento')
            ->assertDontSee('Otro proyecto');
    }
}
