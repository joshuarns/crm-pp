<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Support\TaskNotifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;

    /** Tamaño máximo por archivo adjunto, en KB (20 MB). */
    public const MAX_ATTACHMENT_KB = 20480;

    public Task $task;

    /** Se muestra dentro de un modal (desde «Todas las tareas») en vez de página completa. */
    public bool $modal = false;

    public bool $editing = false;

    public string $title = '';

    public string $description = '';

    public string $status = '';

    public string $priority = '';

    public string $type = '';

    public string $assignee_id = '';

    public string $due_on = '';

    public string $comment = '';

    public bool $confirmingDelete = false;

    public string $newSubtask = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $uploads = [];

    public function mount(Task $task, bool $modal = false): void
    {
        $this->modal = $modal;
        $this->task = $task->load(['project.client', 'reporter']);
        $this->fillFromTask();

        // Al abrir la tarea, sus avisos pendientes quedan leídos.
        auth()->user()->unreadNotifications()->where('data->task_id', $task->id)->update(['read_at' => now()]);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::where('active', true)->orderBy('name')->get();
    }

    /**
     * Nombres de todo el equipo, para resaltar menciones en los comentarios.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function mentionNames(): array
    {
        return User::pluck('name')->all();
    }

    /**
     * Comentarios e historial mezclados en orden cronológico.
     *
     * @return \Illuminate\Support\Collection<int, array{kind: string, at: \Illuminate\Support\Carbon, user: ?User, text: string, id: int}>
     */
    #[Computed]
    public function timeline(): \Illuminate\Support\Collection
    {
        $comments = $this->task->comments()->with('user')->get()->map(fn ($comment) => [
            'kind' => 'comment', 'id' => $comment->id, 'at' => $comment->created_at, 'user' => $comment->user, 'text' => $comment->body,
        ]);

        $events = $this->task->events()->with('user')->get()->map(fn ($event) => [
            'kind' => 'event', 'id' => $event->id, 'at' => $event->created_at, 'user' => $event->user, 'text' => $event->description,
        ]);

        return $comments->concat($events)->sortBy([['at', 'asc'], ['id', 'asc']])->values();
    }

    /**
     * @return Collection<int, \App\Models\TaskSubtask>
     */
    #[Computed]
    public function subtasks(): Collection
    {
        return $this->task->subtasks()->get();
    }

    /**
     * @return Collection<int, TaskAttachment>
     */
    #[Computed]
    public function attachments(): Collection
    {
        return $this->task->attachments()->with('user')->get();
    }

    // --- Subtareas ---

    public function addSubtask(): void
    {
        $this->authorize('tasks.manage');

        $this->validate(['newSubtask' => ['required', 'string', 'max:255']], [], ['newSubtask' => 'paso']);

        $this->task->subtasks()->create(['title' => trim($this->newSubtask)]);

        $this->newSubtask = '';
        unset($this->subtasks);
    }

    public function toggleSubtask(int $id): void
    {
        $this->authorize('tasks.manage');

        $subtask = $this->task->subtasks()->findOrFail($id);
        $subtask->update(['done' => ! $subtask->done]);

        if ($subtask->done) {
            $this->task->logEvent("completó el paso «{$subtask->title}»");
            unset($this->timeline);
        }

        unset($this->subtasks);
    }

    public function renameSubtask(int $id, string $title): void
    {
        $this->authorize('tasks.manage');

        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 255) {
            return;
        }

        $this->task->subtasks()->findOrFail($id)->update(['title' => $title]);
        unset($this->subtasks);
    }

    public function deleteSubtask(int $id): void
    {
        $this->authorize('tasks.manage');

        $this->task->subtasks()->findOrFail($id)->delete();
        unset($this->subtasks);
    }

    // --- Adjuntos ---

    /**
     * Se suben en cuanto el usuario elige los archivos.
     */
    public function updatedUploads(): void
    {
        $this->authorize('tasks.manage');

        $this->validate([
            'uploads' => ['array', 'max:10'],
            'uploads.*' => ['file', 'max:'.self::MAX_ATTACHMENT_KB],
        ], [
            'uploads.max' => 'Sube como máximo 10 archivos a la vez.',
            'uploads.*.max' => 'Cada archivo puede pesar como máximo 20 MB.',
        ]);

        $names = [];
        foreach ($this->uploads as $file) {
            $name = mb_substr($file->getClientOriginalName(), 0, 255);
            $path = $file->store(TaskAttachment::directoryFor($this->task->id), 'local');

            $this->task->attachments()->create([
                'user_id' => auth()->id(),
                'name' => $name,
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);

            $names[] = "«{$name}»";
        }

        $this->uploads = [];

        if ($names) {
            $this->task->logEvent('adjuntó '.implode(', ', $names));
            unset($this->attachments, $this->timeline);
            $this->dispatch('toast', message: count($names) === 1 ? 'Archivo adjuntado.' : count($names).' archivos adjuntados.');
        }
    }

    public function deleteAttachment(int $id): void
    {
        $attachment = $this->task->attachments()->findOrFail($id);
        abort_unless($attachment->user_id === auth()->id() || auth()->user()->can('tasks.delete'), 403);

        $attachment->delete();
        $this->task->logEvent("eliminó el adjunto «{$attachment->name}»");

        unset($this->attachments, $this->timeline);
    }

    /**
     * Los selectores de la barra lateral se guardan al instante.
     */
    public function updated(string $property): void
    {
        if (! in_array($property, ['status', 'priority', 'type', 'assignee_id', 'due_on'], true)) {
            return;
        }

        $this->authorize('tasks.manage');

        $rules = [
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'type' => ['required', Rule::enum(TaskType::class)],
            'assignee_id' => ['nullable', Rule::exists('users', 'id')],
            'due_on' => ['nullable', 'date'],
        ];

        $value = $this->validateOnly($property, $rules)[$property];
        $this->task->update([$property => $value === '' ? null : $value]);

        unset($this->timeline);
        $this->dispatch('toast', message: 'Cambio guardado.');
    }

    public function edit(): void
    {
        $this->fillFromTask();
        $this->editing = true;
    }

    public function cancelEdit(): void
    {
        $this->fillFromTask();
        $this->editing = false;
    }

    public function saveDetails(): void
    {
        $this->authorize('tasks.manage');

        $data = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
        ]);

        $this->task->update(['title' => $data['title'], 'description' => $data['description'] ?: null]);
        $this->editing = false;
    }

    public function addComment(): void
    {
        $this->authorize('tasks.manage');

        $this->validate(['comment' => ['required', 'string', 'max:5000']], [], ['comment' => 'comentario']);

        $this->task->comments()->create([
            'user_id' => auth()->id(),
            'body' => trim($this->comment),
        ]);

        $this->comment = '';
        unset($this->timeline);
    }

    public function deleteComment(int $id): void
    {
        $comment = $this->task->comments()->findOrFail($id);
        abort_unless($comment->user_id === auth()->id() || auth()->user()->can('tasks.delete'), 403);

        $comment->delete();
        unset($this->timeline);
    }

    public function delete(): void
    {
        $this->authorize('tasks.delete');

        $project = $this->task->project;
        $key = $this->task->key();
        $this->task->delete();

        if ($this->modal) {
            $this->dispatch('toast', message: "Tarea {$key} eliminada.");
            $this->dispatch('task-modal-closed');

            return;
        }

        session()->flash('status', "Tarea {$key} eliminada.");
        $this->redirectRoute('projects.show', $project, navigate: true);
    }

    /**
     * Lugar de la tarea entre las etapas de su proyecto, con la anterior y la siguiente.
     *
     * @return array{index: int, total: int, done: int, previous: ?Task, next: ?Task}
     */
    #[Computed]
    public function stage(): array
    {
        $stages = $this->task->project->tasks()->with('assignee')->stageOrder()->get();
        $index = $stages->search(fn (Task $stage) => $stage->id === $this->task->id);

        return [
            'index' => $index + 1,
            'total' => $stages->count(),
            'done' => $stages->where('status', TaskStatus::Done)->count(),
            'previous' => $stages->get($index - 1),
            'next' => $stages->get($index + 1),
        ];
    }

    /**
     * Termina la etapa (o la reabre). Al terminarla se avisa a quien sigue.
     */
    public function completeStage(): void
    {
        $this->authorize('tasks.manage');

        $done = $this->task->status !== TaskStatus::Done;
        $this->task->update(['status' => $done ? TaskStatus::Done : TaskStatus::Todo]);
        $this->fillFromTask();
        unset($this->stage);

        $next = $this->stage['next'];
        $this->dispatch('toast', message: match (true) {
            ! $done => 'Etapa reabierta.',
            $next?->assignee && $next->assignee->id !== auth()->id() => "Etapa terminada. Avisamos a {$next->assignee->name} que sigue.",
            default => 'Etapa terminada.',
        });
    }

    private function fillFromTask(): void
    {
        $this->title = $this->task->title;
        $this->description = (string) $this->task->description;
        $this->status = $this->task->status->value;
        $this->priority = $this->task->priority->value;
        $this->type = $this->task->type->value;
        $this->assignee_id = (string) $this->task->assignee_id;
        $this->due_on = (string) $this->task->due_on?->toDateString();
    }
}; ?>

<div class="{{ $modal ? 'p-4 sm:p-6' : 'mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8' }}">
    <nav class="flex flex-wrap items-center gap-1.5 text-sm text-muted {{ $modal ? 'pr-20' : '' }}">
        <a href="{{ route('projects.index', ['cliente' => $task->project->client_id]) }}" wire:navigate class="hover:text-slate-700 dark:hover:text-slate-200">{{ $task->project->client->name }}</a>
        <span>/</span>
        <a href="{{ route('projects.show', $task->project) }}" wire:navigate class="hover:text-slate-700 dark:hover:text-slate-200">{{ $task->project->name }}</a>
        <span>/</span>
        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $task->key() }}</span>
        @if ($modal)
            <a href="{{ route('tasks.show', $task) }}" wire:navigate class="ml-2 inline-flex items-center gap-1 text-xs font-medium text-brand-700 hover:underline dark:text-brand-300" title="Abrir en página completa">
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-8 8M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4"/></svg>
                Página completa
            </a>
        @endif
    </nav>

    {{-- Lugar en el proyecto: etapa N de M, anterior/siguiente y terminar --}}
    @php($stage = $this->stage)
    @php($isDone = $task->status === TaskStatus::Done)
    <div class="card mt-4 flex flex-wrap items-center gap-4 p-4">
        <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-slate-900 dark:text-white">
                Etapa {{ $stage['index'] }} de {{ $stage['total'] }}
                <span class="font-normal text-muted">· {{ $task->project->name }} · {{ $task->project->client->name }}</span>
            </p>
            <div class="mt-2 flex items-center gap-2">
                <div class="h-1.5 w-40 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                    <div class="h-full rounded-full bg-emerald-500" style="width: {{ $stage['total'] ? round($stage['done'] * 100 / $stage['total']) : 0 }}%"></div>
                </div>
                <span class="text-xs text-muted">{{ $stage['done'] }}/{{ $stage['total'] }} terminadas</span>
            </div>
            <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs">
                @if ($stage['previous'])
                    <a href="{{ route('tasks.show', $stage['previous']) }}" @if ($modal) @click.prevent="$dispatch('open-task', { id: {{ $stage['previous']->id }} })" @else wire:navigate @endif class="text-muted hover:text-brand-700 dark:hover:text-brand-300">← Anterior: {{ $stage['previous']->title }}</a>
                @endif
                @if ($stage['next'])
                    <a href="{{ route('tasks.show', $stage['next']) }}" @if ($modal) @click.prevent="$dispatch('open-task', { id: {{ $stage['next']->id }} })" @else wire:navigate @endif class="text-muted hover:text-brand-700 dark:hover:text-brand-300">
                        Siguiente: {{ $stage['next']->title }}{{ $stage['next']->assignee ? ' ('.$stage['next']->assignee->name.')' : '' }} →
                    </a>
                @endif
            </p>
        </div>
        @can('tasks.manage')
            @if ($isDone)
                <div class="flex items-center gap-3">
                    <span class="badge-success">✓ Terminada{{ $task->completed_at ? ' el '.$task->completed_at->translatedFormat('d M') : '' }}</span>
                    <button wire:click="completeStage" class="btn-ghost btn-sm">Reabrir</button>
                </div>
            @else
                @php($nextPerson = $stage['next']?->assignee)
                <button wire:click="completeStage" class="btn-primary">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    {{ $nextPerson && $nextPerson->id !== auth()->id() ? 'Terminar etapa y avisar a '.Str::before($nextPerson->name, ' ') : 'Terminar etapa' }}
                </button>
            @endif
        @endcan
    </div>

    <div class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Columna principal: título, descripción y actividad --}}
        <div class="space-y-6 lg:col-span-2">
            <div class="card p-6">
                @if ($editing)
                    <form wire:submit="saveDetails" class="space-y-4">
                        <div>
                            <label class="label">Título</label>
                            <input type="text" wire:model="title" class="input text-base font-semibold">
                            @error('title') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label">Descripción</label>
                            <textarea wire:model="description" rows="8" class="textarea"></textarea>
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" class="btn-primary">Guardar</button>
                            <button type="button" wire:click="cancelEdit" class="btn-ghost">Cancelar</button>
                        </div>
                    </form>
                @else
                    <div class="flex items-start justify-between gap-4">
                        <h1 class="text-xl font-bold text-slate-900 dark:text-white">{{ $task->title }}</h1>
                        @can('tasks.manage')
                            <button wire:click="edit" class="btn-secondary btn-sm shrink-0">Editar</button>
                        @endcan
                    </div>
                    <div class="mt-4 whitespace-pre-line text-sm leading-relaxed text-slate-700 dark:text-slate-300">{{ $task->description ?: 'Sin descripción.' }}</div>
                @endif
            </div>

            {{-- Pasos (subtareas) --}}
            @php($subtasks = $this->subtasks)
            @php($doneCount = $subtasks->where('done', true)->count())
            @php($canManage = auth()->user()->can('tasks.manage'))
            <div class="card p-6">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-slate-800 dark:text-slate-100">Pasos</h3>
                    @if ($subtasks->isNotEmpty())
                        <span class="text-xs font-semibold {{ $doneCount === $subtasks->count() ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted' }}">{{ $doneCount }}/{{ $subtasks->count() }}</span>
                    @endif
                </div>

                @if ($subtasks->isNotEmpty())
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                        <div class="h-full rounded-full bg-emerald-500 transition-all" style="width: {{ round($doneCount / $subtasks->count() * 100) }}%"></div>
                    </div>
                @endif

                <ul class="mt-3 space-y-0.5">
                    @foreach ($subtasks as $subtask)
                        <li wire:key="subtask-{{ $subtask->id }}"
                            x-data="{ editing: false, title: @js($subtask->title) }"
                            class="group flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-slate-50 dark:hover:bg-slate-800/60">
                            <input type="checkbox" @checked($subtask->done) @disabled(! $canManage)
                                   wire:click="toggleSubtask({{ $subtask->id }})"
                                   class="h-4 w-4 shrink-0 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 dark:border-slate-600">
                            <span x-show="!editing" @if ($canManage) @dblclick="editing = true; $nextTick(() => $refs.input.focus())" @endif
                                  class="min-w-0 flex-1 text-sm {{ $subtask->done ? 'text-muted line-through' : 'text-slate-700 dark:text-slate-200' }}">{{ $subtask->title }}</span>
                            @if ($canManage)
                                <input x-show="editing" x-cloak x-ref="input" x-model="title" maxlength="255"
                                       @keydown.enter.prevent="editing = false; $wire.renameSubtask({{ $subtask->id }}, title)"
                                       @keydown.escape="editing = false; title = @js($subtask->title)"
                                       @blur="if (editing) { editing = false; $wire.renameSubtask({{ $subtask->id }}, title) }"
                                       class="input min-w-0 flex-1 py-1 text-sm">
                                <span class="flex shrink-0 gap-0.5 opacity-0 transition group-hover:opacity-100">
                                    <button type="button" @click="editing = true; $nextTick(() => $refs.input.focus())" class="rounded p-1 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" title="Renombrar">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.2 5.2l3.6 3.6M4 20l4.5-1 10.3-10.3a2.5 2.5 0 00-3.5-3.5L5 15.5 4 20z"/></svg>
                                    </button>
                                    <button type="button" wire:click="deleteSubtask({{ $subtask->id }})" class="rounded p-1 text-slate-400 hover:text-red-600" title="Eliminar">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                @if ($subtasks->isEmpty() && ! $canManage)
                    <p class="mt-2 text-sm text-muted">Sin pasos. Divide la etapa en pasos para llevar el control.</p>
                @endif

                @if ($canManage)
                    <form wire:submit="addSubtask" class="mt-2 flex gap-2">
                        <input type="text" wire:model="newSubtask" maxlength="255" placeholder="Agregar paso… (Enter)" class="input flex-1 text-sm">
                        <button type="submit" class="btn-secondary btn-sm">Agregar</button>
                    </form>
                    @error('newSubtask') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                @endif
            </div>

            {{-- Adjuntos --}}
            @php($attachments = $this->attachments)
            <div class="card p-6"
                 x-data="{ over: false }"
                 @if ($canManage)
                     @dragover.prevent="over = true" @dragleave.prevent="over = false"
                     @drop.prevent="over = false; $refs.files.files = $event.dataTransfer.files; $refs.files.dispatchEvent(new Event('change'))"
                 @endif
                 :class="over ? 'ring-2 ring-brand-500' : ''">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-slate-800 dark:text-slate-100">
                        Adjuntos
                        @if ($attachments->isNotEmpty())
                            <span class="ml-1 text-xs font-semibold text-muted">{{ $attachments->count() }}</span>
                        @endif
                    </h3>
                    @if ($canManage)
                        <label class="btn-secondary btn-sm cursor-pointer">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21.4 11.1l-9.2 9.2a6 6 0 01-8.5-8.5l9.2-9.2a4 4 0 015.7 5.7l-9.2 9.2a2 2 0 01-2.8-2.8l8.5-8.5"/></svg>
                            Adjuntar
                            <input type="file" x-ref="files" wire:model="uploads" multiple class="hidden">
                        </label>
                    @endif
                </div>

                <div wire:loading wire:target="uploads" class="mt-3 text-sm text-muted">Subiendo archivos…</div>
                @error('uploads') <p class="mt-2 text-xs text-red-600">{{ $message }}</p> @enderror
                @error('uploads.*') <p class="mt-2 text-xs text-red-600">{{ $message }}</p> @enderror

                @if ($attachments->isNotEmpty())
                    <ul class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach ($attachments as $attachment)
                            <li wire:key="attachment-{{ $attachment->id }}" class="group flex items-center gap-3 rounded-xl border border-slate-200 p-2.5 dark:border-slate-700">
                                <a href="{{ $attachment->url() }}" target="_blank" rel="noopener" class="shrink-0">
                                    @if ($attachment->isImage())
                                        <img src="{{ $attachment->url() }}" alt="" loading="lazy" class="h-12 w-12 rounded-lg object-cover">
                                    @else
                                        <span class="grid h-12 w-12 place-items-center rounded-lg surface-muted text-[10px] font-bold text-slate-500 dark:text-slate-400">{{ Str::limit($attachment->extension(), 4, '') }}</span>
                                    @endif
                                </a>
                                <div class="min-w-0 flex-1">
                                    <a href="{{ $attachment->url() }}" target="_blank" rel="noopener" class="block truncate text-sm font-medium text-slate-800 hover:text-brand-700 dark:text-slate-100 dark:hover:text-brand-300" title="{{ $attachment->name }}">{{ $attachment->name }}</a>
                                    <p class="truncate text-xs text-muted">{{ $attachment->humanSize() }} · {{ $attachment->user?->name ?? 'Usuario eliminado' }} · {{ $attachment->created_at->diffForHumans() }}</p>
                                </div>
                                <div class="flex shrink-0 gap-0.5">
                                    <a href="{{ $attachment->url(download: true) }}" class="rounded p-1.5 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" title="Descargar">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16"/></svg>
                                    </a>
                                    @if ($attachment->user_id === auth()->id() || auth()->user()->can('tasks.delete'))
                                        <button type="button" wire:click="deleteAttachment({{ $attachment->id }})" wire:confirm="¿Eliminar «{{ $attachment->name }}»? No se puede deshacer."
                                                class="rounded p-1.5 text-slate-400 hover:text-red-600" title="Eliminar">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2m-7 0v12a1 1 0 001 1h6a1 1 0 001-1V7"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @elseif ($canManage)
                    <p class="mt-3 rounded-lg border border-dashed border-slate-300 px-4 py-6 text-center text-sm text-muted dark:border-slate-700">
                        Arrastra archivos aquí o usa «Adjuntar». Máximo 20 MB por archivo.
                    </p>
                @else
                    <p class="mt-2 text-sm text-muted">Sin adjuntos.</p>
                @endif
            </div>

            <div class="card p-6">
                <h3 class="font-semibold text-slate-800 dark:text-slate-100">Actividad</h3>

                <ol class="mt-4 space-y-4">
                    @forelse ($this->timeline as $item)
                        <li wire:key="{{ $item['kind'] }}-{{ $item['id'] }}" class="flex gap-3">
                            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full text-[11px] font-semibold {{ $item['kind'] === 'comment' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' }}">
                                {{ $item['user']?->initials() ?? '·' }}
                            </span>
                            <div class="min-w-0 flex-1">
                                @if ($item['kind'] === 'comment')
                                    <div class="flex items-center gap-2 text-xs">
                                        <span class="font-semibold text-slate-800 dark:text-slate-100">{{ $item['user']?->name ?? 'Usuario eliminado' }}</span>
                                        <span class="text-muted" title="{{ $item['at']->format('d/m/Y H:i') }}">{{ $item['at']->diffForHumans() }}</span>
                                        @if ($item['user']?->id === auth()->id() || auth()->user()->can('tasks.delete'))
                                            <button wire:click="deleteComment({{ $item['id'] }})" wire:confirm="¿Eliminar este comentario?" class="ml-auto text-muted hover:text-red-600">Eliminar</button>
                                        @endif
                                    </div>
                                    <div class="mt-1 whitespace-pre-line rounded-lg surface-muted px-3 py-2 text-sm text-slate-700 dark:text-slate-200">{!! TaskNotifier::highlightMentions($item['text'], $this->mentionNames) !!}</div>
                                @else
                                    <p class="pt-1.5 text-sm text-muted">
                                        <span class="font-medium text-slate-700 dark:text-slate-300">{{ $item['user']?->name ?? 'Sistema' }}</span>
                                        {{ $item['text'] }}
                                        <span class="text-xs" title="{{ $item['at']->format('d/m/Y H:i') }}">· {{ $item['at']->diffForHumans() }}</span>
                                    </p>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="text-sm text-muted">Sin actividad todavía.</li>
                    @endforelse
                </ol>

                @can('tasks.manage')
                    <form wire:submit="addComment" class="mt-6 flex gap-3 border-t border-slate-100 pt-5 dark:border-slate-800">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-600 text-[11px] font-semibold text-white">{{ auth()->user()->initials() }}</span>
                        <div class="relative flex-1" x-data="mentions(@js($this->users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'initials' => $u->initials()])->values()))">
                            <textarea wire:model="comment" x-ref="textarea" rows="3" class="textarea" placeholder="Escribe un comentario… Usa @ para mencionar"
                                      @input="onInput($event)" @keydown="onKeydown($event)" @click="onInput($event)" @blur="setTimeout(() => close(), 150)"
                                      @keydown.meta.enter="if (!open) $wire.addComment()" @keydown.ctrl.enter="if (!open) $wire.addComment()"></textarea>
                            <ul x-show="open" x-cloak
                                class="absolute left-0 top-full z-20 mt-1 w-64 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-xl dark:border-slate-700 dark:bg-slate-800">
                                <template x-for="(user, index) in results" :key="user.id">
                                    <li>
                                        <button type="button" @mousedown.prevent="select(user)" @mouseenter="active = index"
                                                :class="index === active ? 'bg-brand-50 text-brand-800 dark:bg-brand-500/20 dark:text-brand-200' : 'text-slate-700 dark:text-slate-200'"
                                                class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm">
                                            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand-600 text-[10px] font-semibold text-white" x-text="user.initials"></span>
                                            <span class="truncate" x-text="user.name"></span>
                                        </button>
                                    </li>
                                </template>
                            </ul>
                            @error('comment') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            <div class="mt-2 flex items-center justify-between">
                                <span class="text-xs text-muted">@ para mencionar · ⌘/Ctrl + Enter para enviar</span>
                                <button type="submit" class="btn-primary btn-sm">Comentar</button>
                            </div>
                        </div>
                    </form>
                @endcan
            </div>
        </div>

        {{-- Barra lateral: campos de la tarea --}}
        <aside class="space-y-4">
            <div class="card space-y-4 p-5">
                @php($canEdit = auth()->user()->can('tasks.manage'))
                <div>
                    <label class="label">Estado</label>
                    <select wire:model.live="status" class="select" @disabled(! $canEdit)>
                        @foreach (TaskStatus::cases() as $case)
                            <option value="{{ $case->value }}">{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label">Responsable</label>
                    <select wire:model.live="assignee_id" class="select" @disabled(! $canEdit)>
                        <option value="">Sin asignar</option>
                        @foreach ($this->users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}{{ $user->id === auth()->id() ? ' (yo)' : '' }}</option>
                        @endforeach
                    </select>
                    @if ($canEdit && (int) $assignee_id !== auth()->id())
                        <button wire:click="$set('assignee_id', '{{ auth()->id() }}')" class="mt-1 text-xs font-medium text-brand-600 hover:text-brand-800 dark:text-brand-400">Asignármela</button>
                    @endif
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="label">Prioridad</label>
                        <select wire:model.live="priority" class="select" @disabled(! $canEdit)>
                            @foreach (TaskPriority::cases() as $case)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label">Tipo</label>
                        <select wire:model.live="type" class="select" @disabled(! $canEdit)>
                            @foreach (TaskType::cases() as $case)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="label">Fecha límite</label>
                    <input type="date" wire:model.live="due_on" class="input" @disabled(! $canEdit)>
                    @if ($task->isOverdue())
                        <p class="mt-1 text-xs font-semibold text-red-600 dark:text-red-400">Vencida hace {{ $task->due_on->diffForHumans(today(), true) }}</p>
                    @endif
                </div>
            </div>

            <div class="card space-y-2 p-5 text-sm">
                <div class="flex justify-between gap-2"><span class="text-muted">Empresa</span><span class="text-right font-medium text-slate-800 dark:text-slate-200">{{ $task->project->client->name }}</span></div>
                <div class="flex justify-between gap-2"><span class="text-muted">Proyecto</span><a href="{{ route('projects.show', $task->project) }}" wire:navigate class="text-right font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $task->project->name }}</a></div>
                <div class="flex justify-between gap-2"><span class="text-muted">Creada por</span><span class="text-right text-slate-800 dark:text-slate-200">{{ $task->reporter?->name ?? '—' }}</span></div>
                <div class="flex justify-between gap-2"><span class="text-muted">Creada</span><span class="text-slate-800 dark:text-slate-200">{{ $task->created_at->format('d/m/Y H:i') }}</span></div>
                @if ($task->completed_at)
                    <div class="flex justify-between gap-2"><span class="text-muted">Terminada</span><span class="text-emerald-700 dark:text-emerald-400">{{ $task->completed_at->format('d/m/Y H:i') }}</span></div>
                @endif
            </div>

            @can('tasks.delete')
                <div class="card p-5">
                    @if ($confirmingDelete)
                        <p class="text-sm text-slate-700 dark:text-slate-300">¿Eliminar <strong>{{ $task->key() }}</strong> con sus comentarios, pasos y adjuntos? No se puede deshacer.</p>
                        <div class="mt-3 flex gap-2">
                            <button wire:click="delete" class="btn-danger btn-sm">Sí, eliminar</button>
                            <button wire:click="$set('confirmingDelete', false)" class="btn-ghost btn-sm">Cancelar</button>
                        </div>
                    @else
                        <button wire:click="$set('confirmingDelete', true)" class="btn-danger-ghost btn-sm w-full">Eliminar tarea</button>
                    @endif
                </div>
            @endcan
        </aside>
    </div>
</div>
