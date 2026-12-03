<?php

namespace Tests\Feature;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TaskBulkActionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<Task>
     */
    private function tasks(int $count = 3): array
    {
        $project = Project::factory()->for(Client::factory())->create();

        return collect(range(1, $count))->map(fn ($i) => $project->tasks()->create(['title' => "Tarea {$i}"]))->all();
    }

    public function test_status_priority_assignee_and_date_apply_to_selected_tasks_only(): void
    {
        $user = $this->userWithRole('coordinador');
        $other = $this->userWithRole('colaborador');
        [$a, $b, $c] = $this->tasks();

        $component = Volt::actingAs($user)->test('tasks.index')
            ->set('selected', [(string) $a->id, (string) $b->id])
            ->assertSee('2 seleccionadas')
            ->call('applyBulk', 'status', 'in_progress')
            ->assertSet('selected', [])
            ->assertDispatched('toast');

        $this->assertSame(TaskStatus::InProgress, $a->fresh()->status);
        $this->assertSame(TaskStatus::InProgress, $b->fresh()->status);
        $this->assertSame(TaskStatus::Todo, $c->fresh()->status);
        $this->assertDatabaseHas('task_events', ['task_id' => $a->id, 'description' => 'cambió el estado de «Pendiente» a «En progreso»']);

        $component->set('selected', [(string) $a->id, (string) $c->id])->call('applyBulk', 'priority', 'urgent');
        $this->assertSame(TaskPriority::Urgent, $c->fresh()->priority);

        $component->set('selected', [(string) $a->id, (string) $c->id])->call('applyBulk', 'assignee', (string) $other->id);
        $this->assertSame($other->id, $a->fresh()->assignee_id);
        $this->assertSame(2, $other->notifications()->count());

        $component->set('selected', [(string) $a->id])->call('applyBulk', 'due_on', '2027-01-15');
        $this->assertSame('2027-01-15', $a->fresh()->due_on->toDateString());

        $component->set('selected', [(string) $a->id])->call('applyBulk', 'due_on', '');
        $this->assertNull($a->fresh()->due_on);

        $component->set('selected', [(string) $a->id])->call('applyBulk', 'assignee', 'nadie');
        $this->assertNull($a->fresh()->assignee_id);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $user = $this->userWithRole('coordinador');
        [$a] = $this->tasks(1);

        foreach ([['status', 'inventado'], ['due_on', 'mañana'], ['assignee', '99999'], ['title', 'x']] as [$field, $value]) {
            Volt::actingAs($user)->test('tasks.index')
                ->set('selected', [(string) $a->id])
                ->call('applyBulk', $field, $value)
                ->assertStatus(422);
        }

        $this->assertSame(TaskStatus::Todo, $a->fresh()->status);
    }

    public function test_toggle_page_selects_and_unselects_visible_tasks(): void
    {
        $user = $this->userWithRole('coordinador');
        $this->tasks(3);

        $component = Volt::actingAs($user)->test('tasks.index')->call('togglePage');
        $this->assertCount(3, $component->get('selected'));

        $component->call('togglePage')->assertSet('selected', []);
    }

    public function test_changing_filters_clears_selection(): void
    {
        $user = $this->userWithRole('coordinador');
        [$a] = $this->tasks(1);

        Volt::actingAs($user)->test('tasks.index')
            ->set('selected', [(string) $a->id])
            ->set('priority', 'high')
            ->assertSet('selected', []);
    }

    public function test_delete_requires_permission(): void
    {
        [$a, $b] = $this->tasks(2);

        Volt::actingAs($this->userWithRole('colaborador'))->test('tasks.index')
            ->set('selected', [(string) $a->id])
            ->call('deleteSelected')
            ->assertForbidden();
        $this->assertModelExists($a);

        Volt::actingAs($this->userWithRole('administrador'))->test('tasks.index')
            ->set('selected', [(string) $a->id, (string) $b->id])
            ->call('deleteSelected')
            ->assertDispatched('toast');
        $this->assertModelMissing($a);
        $this->assertModelMissing($b);
    }
}
