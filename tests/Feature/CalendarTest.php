<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Volt\Volt;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00'); // miércoles
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function task(string $title, ?string $dueOn, array $attributes = [], ?Project $project = null): Task
    {
        $project ??= Project::factory()->for(Client::factory())->create();

        return $project->tasks()->create(['title' => $title, 'due_on' => $dueOn, ...$attributes]);
    }

    public function test_page_loads_from_sidebar_route(): void
    {
        $this->actingAs($this->userWithRole('colaborador'))
            ->get(route('calendar.index'))
            ->assertOk()
            ->assertSee('Calendario');
    }

    public function test_month_grid_covers_full_weeks_and_shows_tasks_of_visible_days(): void
    {
        $user = $this->userWithRole('colaborador');
        $this->task('En diciembre', '2026-12-15');
        $this->task('Fin de noviembre visible', '2026-11-30'); // lunes de la primera semana
        $this->task('Enero fuera', '2027-01-05');
        $this->task('Sin fecha', null);

        $component = Volt::actingAs($user)->test('calendar.index');

        $days = $component->instance()->days();
        $this->assertSame('2026-11-30', $days[0]->toDateString());
        $this->assertSame('2027-01-03', end($days)->toDateString());
        $this->assertCount(35, $days);

        $component->assertSee(['En diciembre', 'Fin de noviembre visible'])
            ->assertDontSee(['Enero fuera', 'Sin fecha'])
            ->call('nextMonth')
            ->assertSet('month', '2027-01')
            ->assertSee('Enero fuera')
            ->call('thisMonth')
            ->assertSet('month', '');
    }

    public function test_filters_by_assignee_company_and_done(): void
    {
        $user = $this->userWithRole('colaborador');
        $mueble = Client::factory()->create();
        $project = Project::factory()->for($mueble)->create();

        $this->task('Mía', '2026-12-10', ['assignee_id' => $user->id], $project);
        $this->task('De nadie', '2026-12-10');
        $this->task('Terminada', '2026-12-11', ['status' => TaskStatus::Done], $project);

        Volt::actingAs($user)->test('calendar.index')
            ->set('assignee', 'yo')
            ->assertSee('Mía')->assertDontSee('De nadie')
            ->set('assignee', '')
            ->set('client', (string) $mueble->id)
            ->assertSee(['Mía', 'Terminada'])->assertDontSee('De nadie')
            ->set('hideDone', true)
            ->assertDontSee('Terminada');
    }

    public function test_dragging_task_changes_due_date_and_logs_it(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task('Mover', '2026-12-10');

        Volt::actingAs($user)->test('calendar.index')
            ->call('moveTask', $task->id, '2026-12-18')
            ->assertDispatched('toast');

        $this->assertSame('2026-12-18', $task->fresh()->due_on->toDateString());
        $this->assertDatabaseHas('task_events', ['task_id' => $task->id, 'description' => 'cambió la fecha límite al 18/12/2026']);
    }

    public function test_invalid_date_is_rejected(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task('Mover', '2026-12-10');

        Volt::actingAs($user)->test('calendar.index')
            ->call('moveTask', $task->id, 'mañana')
            ->assertStatus(422);

        $this->assertSame('2026-12-10', $task->fresh()->due_on->toDateString());
    }

    public function test_new_task_modal_can_be_prefilled_with_a_date(): void
    {
        $user = $this->userWithRole('colaborador');

        Volt::actingAs($user)->test('tasks.create')
            ->call('openModal', null, '2026-12-24')
            ->assertSet('due_on', '2026-12-24')
            ->call('openModal', null, 'no-es-fecha')
            ->assertSet('due_on', '');
    }
}
