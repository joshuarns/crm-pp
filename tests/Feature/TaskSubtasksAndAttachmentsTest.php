<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskAttachment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class TaskSubtasksAndAttachmentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function task(): Task
    {
        $project = Project::factory()->for(Client::factory())->create();

        return $project->tasks()->create(['title' => 'Sitio']);
    }

    public function test_subtasks_can_be_added_completed_renamed_and_deleted(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task();

        $component = Volt::actingAs($user)->test('tasks.show', ['task' => $task])
            ->set('newSubtask', 'Diseñar home')
            ->call('addSubtask')
            ->assertHasNoErrors()
            ->assertSet('newSubtask', '')
            ->set('newSubtask', 'Maquetar')
            ->call('addSubtask')
            ->assertSee(['Diseñar home', 'Maquetar', '0/2']);

        [$first, $second] = $task->subtasks()->get()->all();
        $this->assertSame([1, 2], [$first->position, $second->position]);

        $component->call('toggleSubtask', $first->id)->assertSee('1/2');
        $this->assertTrue($first->fresh()->done);
        $this->assertNotNull($first->fresh()->completed_at);
        $this->assertDatabaseHas('task_events', ['task_id' => $task->id, 'description' => 'completó la subtarea «Diseñar home»']);

        $component->call('toggleSubtask', $first->id);
        $this->assertFalse($first->fresh()->done);
        $this->assertNull($first->fresh()->completed_at);

        $component->call('renameSubtask', $second->id, '  Maquetar catálogo ');
        $this->assertSame('Maquetar catálogo', $second->fresh()->title);

        $component->call('renameSubtask', $second->id, '   ');
        $this->assertSame('Maquetar catálogo', $second->fresh()->title);

        $component->call('deleteSubtask', $second->id);
        $this->assertDatabaseMissing('task_subtasks', ['id' => $second->id]);
    }

    public function test_empty_subtask_is_rejected(): void
    {
        $user = $this->userWithRole('colaborador');

        Volt::actingAs($user)->test('tasks.show', ['task' => $this->task()])
            ->set('newSubtask', '')
            ->call('addSubtask')
            ->assertHasErrors('newSubtask');
    }

    public function test_board_card_shows_subtask_progress_and_attachment_count(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task();
        $task->subtasks()->create(['title' => 'Uno', 'done' => true]);
        $task->subtasks()->create(['title' => 'Dos']);
        $task->attachments()->create(['name' => 'brief.pdf', 'path' => 'x/brief.pdf', 'mime_type' => 'application/pdf', 'size' => 10]);

        $tasks = Volt::actingAs($user)->test('projects.show', ['project' => $task->project])
            ->assertSee('1/2')
            ->instance()->tasks();

        $this->assertSame(1, $tasks->first()->attachments_count);
    }

    public function test_files_are_uploaded_stored_privately_and_logged(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task();

        Volt::actingAs($user)->test('tasks.show', ['task' => $task])
            ->set('uploads', [
                UploadedFile::fake()->image('arte final.png', 200, 200),
                UploadedFile::fake()->create('brief.pdf', 300, 'application/pdf'),
            ])
            ->assertHasNoErrors()
            ->assertSet('uploads', [])
            ->assertSee(['arte final.png', 'brief.pdf']);

        $this->assertSame(2, $task->attachments()->count());

        $attachment = $task->attachments()->where('name', 'brief.pdf')->first();
        $this->assertSame($user->id, $attachment->user_id);
        $this->assertStringStartsWith('attachments/tasks/'.$task->id.'/', $attachment->path);
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertDatabaseHas('task_events', ['task_id' => $task->id, 'description' => 'adjuntó «arte final.png», «brief.pdf»']);
    }

    public function test_upload_over_20_mb_is_rejected(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task();

        Volt::actingAs($user)->test('tasks.show', ['task' => $task])
            ->set('uploads', [UploadedFile::fake()->create('video.mp4', 21000)])
            ->assertHasErrors('uploads.0');

        $this->assertSame(0, $task->attachments()->count());
    }

    public function test_attachment_is_served_inline_or_as_download(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task();
        Storage::disk('local')->put('attachments/tasks/'.$task->id.'/a.png', 'png-bytes');
        Storage::disk('local')->put('attachments/tasks/'.$task->id.'/b.html', '<script>alert(1)</script>');

        $image = $task->attachments()->create(['name' => 'logo.png', 'path' => 'attachments/tasks/'.$task->id.'/a.png', 'mime_type' => 'image/png', 'size' => 9]);
        $html = $task->attachments()->create(['name' => 'pagina.html', 'path' => 'attachments/tasks/'.$task->id.'/b.html', 'mime_type' => 'text/html', 'size' => 25]);

        $this->actingAs($user)->get($image->url())
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename=logo.png');

        $this->actingAs($user)->get($image->url(download: true))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=logo.png');

        // HTML nunca se sirve en línea (evita ejecutar scripts en el dominio).
        $this->actingAs($user)->get($html->url())
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('Content-Disposition', 'attachment; filename=pagina.html');
    }

    public function test_attachment_requires_login_and_matching_task(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task();
        $otherTask = $this->task();
        $attachment = $task->attachments()->create(['name' => 'a.pdf', 'path' => 'p/a.pdf', 'mime_type' => 'application/pdf', 'size' => 1]);

        $this->get($attachment->url())->assertRedirect(route('login'));

        $this->actingAs($user)
            ->get(route('tasks.attachments.show', ['task' => $otherTask->id, 'attachment' => $attachment->id]))
            ->assertNotFound();
    }

    public function test_uploader_can_delete_attachment_and_its_file(): void
    {
        $user = $this->userWithRole('colaborador');
        $task = $this->task();

        $component = Volt::actingAs($user)->test('tasks.show', ['task' => $task])
            ->set('uploads', [UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')]);

        $attachment = $task->attachments()->first();
        Storage::disk('local')->assertExists($attachment->path);

        $component->call('deleteAttachment', $attachment->id);

        $this->assertDatabaseMissing('task_attachments', ['id' => $attachment->id]);
        Storage::disk('local')->assertMissing($attachment->path);
    }

    public function test_other_colaborador_cannot_delete_someone_elses_attachment(): void
    {
        $owner = $this->userWithRole('colaborador');
        $other = $this->userWithRole('colaborador');
        $task = $this->task();
        $attachment = $task->attachments()->create(['user_id' => $owner->id, 'name' => 'a.pdf', 'path' => 'p/a.pdf', 'mime_type' => 'application/pdf', 'size' => 1]);

        Volt::actingAs($other)->test('tasks.show', ['task' => $task])
            ->call('deleteAttachment', $attachment->id)
            ->assertForbidden();

        $this->assertDatabaseHas('task_attachments', ['id' => $attachment->id]);
    }

    public function test_deleting_task_or_company_removes_attachment_files(): void
    {
        $task = $this->task();
        $other = $this->task();
        $dir = TaskAttachment::directoryFor($task->id);
        $otherDir = TaskAttachment::directoryFor($other->id);
        Storage::disk('local')->put($dir.'/a.pdf', 'x');
        Storage::disk('local')->put($otherDir.'/b.pdf', 'y');

        $task->delete();
        Storage::disk('local')->assertMissing($dir.'/a.pdf');
        Storage::disk('local')->assertExists($otherDir.'/b.pdf');

        $other->project->client->delete();
        Storage::disk('local')->assertMissing($otherDir.'/b.pdf');
    }
}
