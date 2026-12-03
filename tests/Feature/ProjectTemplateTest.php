<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProjectTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sourceProject(): Project
    {
        $project = Project::factory()->for(Client::factory())->create([
            'name' => 'Sitio Mantelek', 'starts_on' => '2026-11-01', 'color' => '#10b981',
        ]);
        $home = $project->tasks()->create([
            'title' => 'Diseñar home', 'type' => TaskType::Design, 'priority' => TaskPriority::High,
            'due_on' => '2026-11-08', 'status' => TaskStatus::Done, 'assignee_id' => $this->userWithRole('colaborador')->id,
        ]);
        $home->subtasks()->create(['title' => 'Wireframe']);
        $home->subtasks()->create(['title' => 'Mockup']);
        $project->tasks()->create(['title' => 'Publicar', 'description' => 'Subir a producción']);

        return $project;
    }

    public function test_project_can_be_saved_as_template(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = $this->sourceProject();

        Volt::actingAs($user)->test('projects.show', ['project' => $project])
            ->call('openTemplateForm')
            ->assertSet('template_name', 'Sitio Mantelek')
            ->set('template_name', 'Sitio web estándar')
            ->call('saveAsTemplate')
            ->assertHasNoErrors()
            ->assertDispatched('toast');

        $template = ProjectTemplate::sole();
        $this->assertSame('Sitio web estándar', $template->name);
        $this->assertSame('#10b981', $template->color);
        $this->assertSame([
            ['title' => 'Diseñar home', 'description' => null, 'type' => 'design', 'priority' => 'high', 'due_offset' => 7, 'subtasks' => ['Wireframe', 'Mockup']],
            ['title' => 'Publicar', 'description' => 'Subir a producción', 'type' => 'task', 'priority' => 'medium', 'due_offset' => null, 'subtasks' => []],
        ], $template->tasks);
    }

    public function test_new_project_from_template_copies_tasks_subtasks_and_relative_dates(): void
    {
        $user = $this->userWithRole('coordinador');
        $this->actingAs($user);
        $template = ProjectTemplate::fromProject($this->sourceProject(), 'Sitio web estándar');
        $client = Client::factory()->create();

        Volt::test('projects.index')
            ->call('create')
            ->set('template_id', (string) $template->id)
            ->assertSet('color', '#10b981')
            ->set('client_id', (string) $client->id)
            ->set('name', 'Sitio Nuevo')
            ->set('key', 'NUE')
            ->set('starts_on', '2027-01-10')
            ->call('save')
            ->assertHasNoErrors();

        $project = Project::where('key', 'NUE')->sole();
        $tasks = $project->tasks()->with('subtasks')->orderBy('number')->get();

        $this->assertSame(['Diseñar home', 'Publicar'], $tasks->pluck('title')->all());
        $home = $tasks->first();
        $this->assertSame(TaskStatus::Todo, $home->status);
        $this->assertNull($home->assignee_id);
        $this->assertSame(TaskType::Design, $home->type);
        $this->assertSame('2027-01-17', $home->due_on->toDateString());
        $this->assertSame(['Wireframe', 'Mockup'], $home->subtasks->pluck('title')->all());
        $this->assertFalse($home->subtasks->first()->done);
        $this->assertNull($tasks->last()->due_on);
        $this->assertSame('NUE-1', $home->key());
        $this->assertSame($template->id, $project->project_template_id);
    }

    public function test_existing_project_can_still_be_edited(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory())->create(['name' => 'Viejo']);

        Volt::actingAs($user)->test('projects.index')
            ->call('edit', $project->id)
            ->set('name', 'Nuevo nombre')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Nuevo nombre', $project->fresh()->name);
    }

    public function test_save_as_type_requires_permission(): void
    {
        Volt::actingAs($this->userWithRole('colaborador'))
            ->test('projects.show', ['project' => Project::factory()->for(Client::factory())->create()])
            ->call('openTemplateForm')
            ->assertForbidden();
    }

    public function test_without_start_date_offsets_count_from_today(): void
    {
        $this->actingAs($this->userWithRole('coordinador'));
        $template = ProjectTemplate::create(['name' => 'T', 'tasks' => [
            ['title' => 'Kickoff', 'due_offset' => 2, 'subtasks' => []],
        ]]);
        $project = Project::factory()->for(Client::factory())->create(['starts_on' => null]);

        $this->assertSame(1, $template->applyTo($project));
        $this->assertSame('2026-12-04', $project->tasks()->first()->due_on->toDateString());
    }
}
