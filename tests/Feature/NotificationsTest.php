<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskNotification;
use App\Support\TaskNotifier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function task(array $attributes = []): Task
    {
        $project = Project::factory()->for(Client::factory())->create();

        return $project->tasks()->create(['title' => 'Diseñar home', ...$attributes]);
    }

    /** @return array<int, string> */
    private function kinds(User $user): array
    {
        return $user->fresh()->notifications->pluck('data.kind')->sort()->values()->all();
    }

    public function test_assignee_is_notified_but_not_when_assigning_yourself(): void
    {
        $actor = $this->userWithRole('coordinador');
        $ana = $this->userWithRole('colaborador');
        $this->actingAs($actor);

        $task = $this->task();
        $task->update(['assignee_id' => $ana->id]);

        $this->assertSame([TaskNotification::ASSIGNED], $this->kinds($ana));
        $data = $ana->notifications->first()->data;
        $this->assertSame($task->id, $data['task_id']);
        $this->assertSame($actor->name, $data['actor_name']);
        $this->assertSame("{$actor->name} te asignó {$task->key()} · Diseñar home", TaskNotification::message($data));

        $task->update(['assignee_id' => $actor->id]);
        $this->assertSame([], $this->kinds($actor));
    }

    public function test_task_created_with_assignee_notifies_them(): void
    {
        $actor = $this->userWithRole('coordinador');
        $ana = $this->userWithRole('colaborador');
        $this->actingAs($actor);

        $this->task(['assignee_id' => $ana->id]);

        $this->assertSame([TaskNotification::ASSIGNED], $this->kinds($ana));
    }

    public function test_comment_notifies_participants_except_author(): void
    {
        $reporter = $this->userWithRole('coordinador');
        $assignee = $this->userWithRole('colaborador');
        $earlier = $this->userWithRole('colaborador');
        $author = $this->userWithRole('colaborador');
        $outsider = $this->userWithRole('colaborador');

        $this->actingAs($reporter);
        $task = $this->task(['assignee_id' => $assignee->id]);
        $task->comments()->create(['user_id' => $earlier->id, 'body' => 'Primero']);

        $reporter->notifications()->delete();
        $assignee->notifications()->delete();

        $this->actingAs($author);
        Volt::test('tasks.show', ['task' => $task])
            ->set('comment', 'Listo el boceto')
            ->call('addComment')
            ->assertHasNoErrors();

        $this->assertSame([TaskNotification::COMMENT], $this->kinds($reporter));
        $this->assertSame([TaskNotification::COMMENT], $this->kinds($assignee));
        $this->assertSame([TaskNotification::COMMENT], $this->kinds($earlier));
        $this->assertSame([], $this->kinds($author));
        $this->assertSame([], $this->kinds($outsider));
        $this->assertSame('Listo el boceto', $assignee->fresh()->notifications->first()->data['excerpt']);
    }

    public function test_mention_notifies_mentioned_user_once_with_mention_kind(): void
    {
        $author = $this->userWithRole('colaborador');
        $ana = User::factory()->create(['name' => 'Ana López']);
        $anaShort = User::factory()->create(['name' => 'Ana']);
        $inactive = User::factory()->create(['name' => 'Pedro Ruiz', 'active' => false]);

        $this->actingAs($author);
        $task = $this->task(['assignee_id' => $ana->id]);
        $ana->notifications()->delete();

        $task->comments()->create(['user_id' => $author->id, 'body' => "Revisa esto @ana lópez, y avisa a @Pedro Ruiz.\nGracias @{$author->name}"]);

        // Ana es responsable y mencionada: recibe solo «te mencionó».
        $this->assertSame([TaskNotification::MENTION], $this->kinds($ana));
        // «@Ana López» no menciona también a «Ana».
        $this->assertSame([], $this->kinds($anaShort));
        $this->assertSame([], $this->kinds($inactive));
        $this->assertSame([], $this->kinds($author));
    }

    public function test_highlight_mentions_escapes_html_and_prefers_longest_name(): void
    {
        $html = TaskNotifier::highlightMentions('<b>Hola</b> @Ana López y @Ana', ['Ana', 'Ana López']);

        $this->assertSame(
            '&lt;b&gt;Hola&lt;/b&gt; <span class="mention">@Ana López</span> y <span class="mention">@Ana</span>',
            $html
        );
    }

    public function test_due_command_notifies_due_tomorrow_and_just_overdue_once(): void
    {
        $ana = $this->userWithRole('colaborador');
        $tomorrow = $this->task(['title' => 'Mañana', 'assignee_id' => $ana->id, 'due_on' => today()->addDay()]);
        $this->task(['title' => 'Ayer', 'assignee_id' => $ana->id, 'due_on' => today()->subDay()]);
        $this->task(['title' => 'Hecha', 'assignee_id' => $ana->id, 'due_on' => today()->addDay(), 'status' => TaskStatus::Done]);
        $this->task(['title' => 'Lejana', 'assignee_id' => $ana->id, 'due_on' => today()->addDays(5)]);
        $this->task(['title' => 'Sin responsable', 'due_on' => today()->addDay()]);
        $ana->notifications()->delete();

        $this->artisan('tasks:notify-due')->expectsOutput('Avisos enviados: 2')->assertSuccessful();
        $this->artisan('tasks:notify-due')->expectsOutput('Avisos enviados: 0')->assertSuccessful();

        $this->assertSame([TaskNotification::DUE_SOON, TaskNotification::OVERDUE], $this->kinds($ana));
        $dueSoon = $ana->fresh()->notifications->firstWhere('data.kind', TaskNotification::DUE_SOON);
        $this->assertSame($tomorrow->id, $dueSoon->data['task_id']);
    }

    public function test_bell_shows_unread_and_opening_marks_read_and_redirects(): void
    {
        $actor = $this->userWithRole('coordinador');
        $ana = $this->userWithRole('colaborador');
        $this->actingAs($actor);
        $task = $this->task(['assignee_id' => $ana->id]);
        $notification = $ana->notifications()->first();

        Volt::actingAs($ana)->test('notifications.bell')
            ->assertSee('te asignó')
            ->assertSet('unreadCount', 1)
            ->call('open', $notification->id)
            ->assertRedirect(route('tasks.show', $task));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_mark_all_read_and_deleted_task(): void
    {
        $actor = $this->userWithRole('coordinador');
        $ana = $this->userWithRole('colaborador');
        $this->actingAs($actor);
        $task = $this->task(['assignee_id' => $ana->id]);
        $this->task(['assignee_id' => $ana->id]);
        $first = $ana->notifications()->get()->firstWhere('data.task_id', $task->id);
        $task->delete();

        Volt::actingAs($ana)->test('notifications.bell')
            ->assertSet('unreadCount', 2)
            ->call('open', $first->id)
            ->assertNoRedirect()
            ->assertDispatched('toast')
            ->assertSet('unreadCount', 1)
            ->call('markAllRead')
            ->assertSet('unreadCount', 0);
    }

    public function test_user_cannot_open_someone_elses_notification(): void
    {
        $actor = $this->userWithRole('coordinador');
        $ana = $this->userWithRole('colaborador');
        $other = $this->userWithRole('colaborador');
        $this->actingAs($actor);
        $this->task(['assignee_id' => $ana->id]);

        $this->expectException(ModelNotFoundException::class);

        Volt::actingAs($other)->test('notifications.bell')
            ->call('open', $ana->notifications()->first()->id);
    }

    public function test_opening_task_marks_its_notifications_read(): void
    {
        $actor = $this->userWithRole('coordinador');
        $ana = $this->userWithRole('colaborador');
        $this->actingAs($actor);
        $task = $this->task(['assignee_id' => $ana->id]);
        $this->task(['assignee_id' => $ana->id]);

        Volt::actingAs($ana)->test('tasks.show', ['task' => $task]);

        $this->assertSame(1, $ana->fresh()->unreadNotifications()->count());
    }

    public function test_comment_renders_highlighted_mention(): void
    {
        $user = $this->userWithRole('colaborador');
        $ana = User::factory()->create(['name' => 'Ana López']);
        $this->actingAs($user);
        $task = $this->task();
        $task->comments()->create(['user_id' => $user->id, 'body' => 'Hola @Ana López']);

        Volt::test('tasks.show', ['task' => $task])
            ->assertSeeHtml('<span class="mention">@Ana López</span>');
    }
}
