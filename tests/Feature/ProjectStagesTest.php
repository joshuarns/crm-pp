<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Notifications\TaskNotification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProjectStagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_stages_view_is_default_and_lists_stages_in_order_with_progress(): void
    {
        $user = $this->userWithRole('colaborador');
        $project = Project::factory()->for(Client::factory())->create();
        foreach (['Cotización', 'Aprobación', 'Diseño', 'Entrega'] as $title) {
            $project->tasks()->create(['title' => $title]);
        }
        $project->tasks()->where('title', 'Cotización')->first()->update(['status' => TaskStatus::Done]);

        Volt::actingAs($user)->test('projects.show', ['project' => $project])
            ->assertSet('view', 'etapas')
            ->assertSeeInOrder(['Cotización', 'Aprobación', 'Diseño', 'Entrega'])
            ->assertSee(['25%', '1 de 4 etapas terminadas', 'Etapa actual: ']);
    }

    public function test_checking_a_stage_moves_progress_and_alerts_next_assignee(): void
    {
        $coordinator = $this->userWithRole('coordinador');
        $designer = $this->userWithRole('colaborador');
        $project = Project::factory()->for(Client::factory())->create();
        $quote = $project->tasks()->create(['title' => 'Cotización']);
        $design = $project->tasks()->create(['title' => 'Diseño', 'assignee_id' => $designer->id]);
        $designer->notifications()->delete(); // ignora el aviso de asignación

        $component = Volt::actingAs($coordinator)->test('projects.show', ['project' => $project])
            ->call('toggleDone', $quote->id)
            ->assertDispatched('toast')
            ->assertSee('50%');

        $this->assertSame(TaskStatus::Done, $quote->fresh()->status);

        $notification = $designer->notifications()->sole();
        $this->assertSame(TaskNotification::YOUR_TURN, $notification->data['kind']);
        $this->assertSame($design->id, $notification->data['task_id']);
        $this->assertStringStartsWith('Te toca:', TaskNotification::message($notification->data));

        // Desmarcar la regresa a pendiente
        $component->call('toggleDone', $quote->id);
        $this->assertSame(TaskStatus::Todo, $quote->fresh()->status);
    }

    public function test_no_alert_when_next_stage_has_no_assignee_or_is_yours(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory())->create();
        $first = $project->tasks()->create(['title' => 'Uno']);
        $project->tasks()->create(['title' => 'Dos', 'assignee_id' => $user->id]);
        $user->notifications()->delete();

        Volt::actingAs($user)->test('projects.show', ['project' => $project])->call('toggleDone', $first->id);

        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_stage_can_be_assigned_and_dated_inline(): void
    {
        $coordinator = $this->userWithRole('coordinador');
        $designer = $this->userWithRole('colaborador');
        $project = Project::factory()->for(Client::factory())->create();
        $stage = $project->tasks()->create(['title' => 'Diseño']);

        $component = Volt::actingAs($coordinator)->test('projects.show', ['project' => $project])
            ->call('assignStage', $stage->id, (string) $designer->id)
            ->assertDispatched('toast')
            ->call('setStageDue', $stage->id, '2027-02-01');

        $stage->refresh();
        $this->assertSame($designer->id, $stage->assignee_id);
        $this->assertSame('2027-02-01', $stage->due_on->toDateString());
        $this->assertSame(TaskNotification::ASSIGNED, $designer->notifications()->sole()->data['kind']);

        $component->call('assignStage', $stage->id, '')->call('setStageDue', $stage->id, '');
        $this->assertNull($stage->fresh()->assignee_id);
        $this->assertNull($stage->fresh()->due_on);

        $component->call('setStageDue', $stage->id, 'mañana')->assertStatus(422);
    }

    public function test_cannot_touch_stages_of_another_project(): void
    {
        $user = $this->userWithRole('coordinador');
        $project = Project::factory()->for(Client::factory())->create();
        $foreign = Project::factory()->for(Client::factory())->create()->tasks()->create(['title' => 'Ajena']);

        $this->expectException(ModelNotFoundException::class);

        Volt::actingAs($user)->test('projects.show', ['project' => $project])->call('toggleDone', $foreign->id);
    }
}
