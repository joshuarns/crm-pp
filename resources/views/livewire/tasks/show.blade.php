<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Task;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Task $task;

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

    public function mount(Task $task): void
    {
        $this->task = $task->load(['project.client', 'reporter']);
        $this->fillFromTask();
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
     * Los selectores de la barra lateral se guardan al instante.
     */
    public function updated(string $property): void
    {
        if (! in_array($property, ['status', 'priority', 'type', 'assignee_id', 'due_on'], true)) {
            return;
        }

        $this->authorize('tasks.manage');

        $companyId = app(Tenancy::class)->id();
        $rules = [
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'type' => ['required', Rule::enum(TaskType::class)],
            'assignee_id' => ['nullable', Rule::exists('users', 'id')->where('company_id', $companyId)],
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
            'company_id' => $this->task->company_id,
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

        session()->flash('status', "Tarea {$key} eliminada.");
        $this->redirectRoute('projects.show', $project, navigate: true);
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

<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <nav class="flex flex-wrap items-center gap-1.5 text-sm text-muted">
        <a href="{{ route('projects.index', ['cliente' => $task->project->client_id]) }}" wire:navigate class="hover:text-slate-700 dark:hover:text-slate-200">{{ $task->project->client->name }}</a>
        <span>/</span>
        <a href="{{ route('projects.show', $task->project) }}" wire:navigate class="hover:text-slate-700 dark:hover:text-slate-200">{{ $task->project->name }}</a>
        <span>/</span>
        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $task->key() }}</span>
    </nav>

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
                                    <div class="mt-1 whitespace-pre-line rounded-lg surface-muted px-3 py-2 text-sm text-slate-700 dark:text-slate-200">{{ $item['text'] }}</div>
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
                        <div class="flex-1">
                            <textarea wire:model="comment" rows="3" class="textarea" placeholder="Escribe un comentario…"
                                      @keydown.meta.enter="$wire.addComment()" @keydown.ctrl.enter="$wire.addComment()"></textarea>
                            @error('comment') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            <div class="mt-2 flex items-center justify-between">
                                <span class="text-xs text-muted">⌘/Ctrl + Enter para enviar</span>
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
                <div class="flex justify-between gap-2"><span class="text-muted">Cliente</span><span class="text-right font-medium text-slate-800 dark:text-slate-200">{{ $task->project->client->name }}</span></div>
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
                        <p class="text-sm text-slate-700 dark:text-slate-300">¿Eliminar <strong>{{ $task->key() }}</strong> con sus comentarios? No se puede deshacer.</p>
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
