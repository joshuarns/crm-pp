<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectTemplate;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

class StageEditingTest extends TestCase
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

    /**
     * @return list<string>
     */
    private function order(Project $project): array
    {
        return $project->tasks()->stageOrder()->pluck('title')->all();
    }

    public function test_stages_can_be_added_inserted_moved_renamed_and_deleted(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory())->create();

        $component = Volt::actingAs($user)->test('projects.show', ['project' => $project])
            ->call('addStage', 'Cotización')
            ->call('addStage', 'Diseño')
            ->call('addStage', '   ');
        $this->assertSame(['Cotización', 'Diseño'], $this->order($project));

        $quote = $project->tasks()->where('title', 'Cotización')->first();
        $component->call('addStage', 'Aprobación', $quote->id);
        $this->assertSame(['Cotización', 'Aprobación', 'Diseño'], $this->order($project));

        $design = $project->tasks()->where('title', 'Diseño')->first();
        $component->call('moveStage', $design->id, -1);
        $this->assertSame(['Cotización', 'Diseño', 'Aprobación'], $this->order($project));

        $component->call('moveStage', $quote->id, -1); // ya es la primera: no cambia
        $this->assertSame(['Cotización', 'Diseño', 'Aprobación'], $this->order($project));

        $component->call('renameStage', $design->id, 'Diseño de home');
        $this->assertSame('Diseño de home', $design->fresh()->title);

        $component->call('deleteStage', $quote->id);
        $this->assertSame(['Diseño de home', 'Aprobación'], $this->order($project));

        // Una tarea creada después queda al final
        $project->tasks()->create(['title' => 'Entrega']);
        $this->assertSame(['Diseño de home', 'Aprobación', 'Entrega'], $this->order($project));
    }

    public function test_colaborador_cannot_delete_stages(): void
    {
        $project = Project::factory()->for(Client::factory())->create();
        $stage = $project->tasks()->create(['title' => 'Uno']);

        Volt::actingAs($this->userWithRole('colaborador'))->test('projects.show', ['project' => $project])
            ->call('deleteStage', $stage->id)
            ->assertForbidden();

        $this->assertModelExists($stage);
    }

    public function test_stages_of_a_type_load_into_empty_project_with_chained_dates(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory())->create(['starts_on' => '2027-01-04', 'project_template_id' => null]);
        $type = ProjectTemplate::create(['name' => 'Página web', 'tasks' => [
            ['title' => 'Cotización', 'duration' => 2],
            ['title' => 'Aprobación', 'duration' => 3],
            ['title' => 'Reunión', 'duration' => null],
            ['title' => 'Diseño', 'duration' => 5],
        ]]);

        Volt::actingAs($user)->test('projects.show', ['project' => $project])
            ->assertSee('Este proyecto aún no tiene etapas')
            ->call('loadType', (string) $type->id)
            ->assertDispatched('toast');

        $stages = $project->tasks()->stageOrder()->get();
        $this->assertSame(['Cotización', 'Aprobación', 'Reunión', 'Diseño'], $stages->pluck('title')->all());
        $this->assertSame(['2027-01-06', '2027-01-09', null, '2027-01-14'], $stages->map(fn (Task $t) => $t->due_on?->toDateString())->all());
        $this->assertSame([2, 3, null, 5], $stages->pluck('duration_days')->all());
        $this->assertSame($type->id, $project->fresh()->project_template_id);
    }

    public function test_reschedule_recalculates_open_stages_from_project_start(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory())->create(['starts_on' => '2027-03-01']);
        $a = $project->tasks()->create(['title' => 'A', 'duration_days' => 2, 'due_on' => '2026-12-31', 'status' => TaskStatus::Done]);
        $b = $project->tasks()->create(['title' => 'B', 'duration_days' => 3, 'due_on' => '2026-12-31']);
        $c = $project->tasks()->create(['title' => 'C', 'due_on' => '2027-03-20']); // sin duración: conserva su fecha
        $d = $project->tasks()->create(['title' => 'D', 'duration_days' => 1]);

        Volt::actingAs($user)->test('projects.show', ['project' => $project])
            ->call('rescheduleStages')
            ->assertDispatched('toast');

        $this->assertSame('2026-12-31', $a->fresh()->due_on->toDateString()); // terminada: no cambia
        $this->assertSame('2027-03-06', $b->fresh()->due_on->toDateString()); // 1 mar + 2 + 3
        $this->assertSame('2027-03-20', $c->fresh()->due_on->toDateString());
        $this->assertSame('2027-03-21', $d->fresh()->due_on->toDateString()); // sigue desde C
    }

    public function test_task_page_shows_its_place_and_finishing_alerts_next_person(): void
    {
        $coordinator = $this->userWithRole('coordinador');
        $designer = $this->userWithRole('colaborador');
        $project = Project::factory()->for(Client::factory())->create(['name' => 'Página Web']);
        $quote = $project->tasks()->create(['title' => 'Cotización']);
        $design = $project->tasks()->create(['title' => 'Diseño', 'assignee_id' => $designer->id]);
        $designer->notifications()->delete();

        Volt::actingAs($coordinator)->test('tasks.show', ['task' => $quote])
            ->assertSee(['Etapa 1 de 2', 'Siguiente: Diseño', 'Terminar etapa y avisar a'])
            ->call('completeStage')
            ->assertDispatched('toast')
            ->assertSee('Terminada');

        $this->assertSame(TaskStatus::Done, $quote->fresh()->status);
        $this->assertSame(1, $designer->notifications()->count());

        Volt::actingAs($coordinator)->test('tasks.show', ['task' => $design])
            ->assertSee(['Etapa 2 de 2', 'Anterior: Cotización']);
    }

    public function test_task_list_shows_stage_number(): void
    {
        $user = $this->userWithRole('colaborador');
        $project = Project::factory()->for(Client::factory())->create();
        $project->tasks()->create(['title' => 'Uno']);
        $project->tasks()->create(['title' => 'Dos']);

        Volt::actingAs($user)->test('tasks.index')->assertSee(['Etapa 1/2', 'Etapa 2/2']);
    }
}
