<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\ProjectTemplate;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Project $project;

    #[Url(as: 'vista', except: 'tablero')]
    public string $view = 'tablero';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'asignado', except: '')]
    public string $assignee = '';

    #[Url(as: 'prioridad', except: '')]
    public string $priority = '';

    public bool $showTemplateForm = false;

    public string $template_name = '';

    public string $template_description = '';

    public function openTemplateForm(): void
    {
        $this->authorize('projects.manage');

        $this->resetErrorBag();
        $this->template_name = $this->project->name;
        $this->template_description = '';
        $this->showTemplateForm = true;
    }

    public function saveAsTemplate(): void
    {
        $this->authorize('projects.manage');

        $this->validate([
            'template_name' => ['required', 'string', 'max:255'],
            'template_description' => ['nullable', 'string', 'max:1000'],
        ], [], ['template_name' => 'nombre']);

        $template = ProjectTemplate::fromProject($this->project, trim($this->template_name), trim($this->template_description) ?: null);

        $this->showTemplateForm = false;
        $this->dispatch('toast', message: "Tipo de proyecto «{$template->name}» guardado con {$template->taskCount()} etapas.");
    }

    public function mount(Project $project): void
    {
        $this->project = $project->load(['client', 'type']);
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
     * Tareas filtradas del proyecto.
     *
     * @return Collection<int, Task>
     */
    #[Computed]
    public function tasks(): Collection
    {
        return $this->project->tasks()
            ->with(['assignee', 'project'])
            ->withCount(['comments', 'attachments', 'subtasks', 'subtasks as done_subtasks_count' => fn ($query) => $query->where('done', true)])
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query->where('title', 'like', "%{$this->search}%");
                    if (preg_match('/(\d+)$/', $this->search, $match)) {
                        $query->orWhere('number', (int) $match[1]);
                    }
                });
            })
            ->when($this->assignee === 'yo', fn ($query) => $query->where('assignee_id', auth()->id()))
            ->when($this->assignee === 'nadie', fn ($query) => $query->whereNull('assignee_id'))
            ->when(ctype_digit($this->assignee), fn ($query) => $query->where('assignee_id', (int) $this->assignee))
            ->when($this->priority !== '', fn ($query) => $query->where('priority', $this->priority))
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{total: int, done: int, open: int, overdue: int, progress: int}
     */
    #[Computed]
    public function stats(): array
    {
        $tasks = $this->project->tasks()->get(['status', 'due_on']);
        $done = $tasks->where('status', TaskStatus::Done)->count();

        return [
            'total' => $tasks->count(),
            'done' => $done,
            'open' => $tasks->count() - $done,
            'overdue' => $tasks->filter->isOverdue()->count(),
            'progress' => $tasks->isEmpty() ? 0 : (int) round($done * 100 / $tasks->count()),
        ];
    }

    /**
     * Mueve una tarea a una columna y guarda el nuevo orden de esa columna.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function moveTask(int $taskId, string $status, array $orderedIds): void
    {
        $this->authorize('tasks.manage');

        $newStatus = TaskStatus::from($status);
        $task = $this->project->tasks()->findOrFail($taskId);

        if ($task->status !== $newStatus) {
            $task->update(['status' => $newStatus]);
        }

        $ids = $this->project->tasks()->whereIn('id', $orderedIds)->pluck('id')->all();
        foreach (array_values(array_map('intval', $orderedIds)) as $position => $id) {
            if (in_array($id, $ids, true)) {
                Task::whereKey($id)->update(['position' => $position]);
            }
        }
    }

    public function quickAdd(string $status, string $title): void
    {
        $this->authorize('tasks.manage');

        $title = trim($title);
        if ($title === '') {
            return;
        }

        $task = $this->project->tasks()->create([
            'title' => mb_substr($title, 0, 255),
            'status' => TaskStatus::from($status),
            'priority' => TaskPriority::Medium,
        ]);

        $this->dispatch('toast', message: "Tarea {$task->key()} creada.");
    }

    #[On('task-created')]
    public function refreshBoard(): void
    {
        unset($this->tasks, $this->stats);
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'assignee', 'priority']);
    }
}; ?>

<div class="px-4 py-6 sm:px-6 lg:px-8">
    {{-- Encabezado del proyecto --}}
    <div class="mb-5 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <nav class="flex items-center gap-1.5 text-sm text-muted">
                <a href="{{ route('projects.index') }}" wire:navigate class="hover:text-slate-700 dark:hover:text-slate-200">Proyectos</a>
                <span>/</span>
                <a href="{{ route('projects.index', ['cliente' => $project->client_id]) }}" wire:navigate class="hover:text-slate-700 dark:hover:text-slate-200">{{ $project->client->name }}</a>
            </nav>
            <div class="mt-1 flex flex-wrap items-center gap-3">
                <span class="h-3 w-3 rounded" style="background: {{ $project->color }}"></span>
                <h2 class="text-2xl font-bold text-slate-900 dark:text-white">{{ $project->name }}</h2>
                <span class="text-sm font-bold text-muted">{{ $project->key }}</span>
                <span class="{{ $project->status->badge() }}">{{ $project->status->label() }}</span>
                @if ($project->type)
                    <span class="badge-neutral">{{ $project->type->name }}</span>
                @endif
            </div>
            @if ($project->description)
                <p class="mt-1 max-w-3xl text-sm text-muted">{{ $project->description }}</p>
            @endif
        </div>

        <div class="flex items-center gap-4">
            @php($stats = $this->stats)
            <div class="hidden text-right sm:block">
                <p class="text-xs text-muted">{{ $stats['done'] }}/{{ $stats['total'] }} terminadas · {{ $stats['progress'] }}%</p>
                <div class="mt-1 h-1.5 w-40 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800">
                    <div class="h-full rounded-full bg-emerald-500" style="width: {{ $stats['progress'] }}%"></div>
                </div>
                @if ($stats['overdue'])
                    <p class="mt-1 text-xs font-semibold text-red-600 dark:text-red-400">{{ $stats['overdue'] }} vencidas</p>
                @endif
            </div>
            @can('projects.manage')
                <button wire:click="openTemplateForm" class="btn-secondary" title="Crear un tipo de proyecto con las tareas de este proyecto como etapas">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    <span class="hidden md:inline">Guardar como tipo</span>
                </button>
            @endcan
            @can('tasks.manage')
                <button wire:click="$dispatch('open-task-create')" class="btn-primary">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                    Nueva tarea
                </button>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">{{ session('status') }}</div>
    @endif

    {{-- Barra de filtros y vista --}}
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <div class="relative">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M21 21l-4.3-4.3M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/></svg>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar tarea o {{ $project->key }}-12" class="input w-60 pl-9">
        </div>
        <select wire:model.live="assignee" class="select w-44">
            <option value="">Todos</option>
            <option value="yo">Mis tareas</option>
            <option value="nadie">Sin asignar</option>
            @foreach ($this->users as $user)
                <option value="{{ $user->id }}">{{ $user->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="priority" class="select w-36">
            <option value="">Prioridad</option>
            @foreach (TaskPriority::cases() as $case)
                <option value="{{ $case->value }}">{{ $case->label() }}</option>
            @endforeach
        </select>
        @if ($search !== '' || $assignee !== '' || $priority !== '')
            <button wire:click="clearFilters" class="btn-ghost btn-sm">Limpiar</button>
        @endif

        <div class="ml-auto inline-flex rounded-lg border border-slate-300 bg-white p-0.5 dark:border-slate-700 dark:bg-slate-900">
            @foreach (['tablero' => 'Tablero', 'lista' => 'Lista'] as $value => $label)
                <button wire:click="$set('view', '{{ $value }}')"
                        class="rounded-md px-3 py-1.5 text-sm font-medium {{ $view === $value ? 'bg-brand-600 text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-300' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($view === 'tablero')
        {{-- Tablero Kanban: arrastrar y soltar entre columnas --}}
        <div class="flex gap-4 overflow-x-auto pb-4"
             x-data="{
                dragging: null,
                start(event, id) {
                    this.dragging = id;
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', id);
                    requestAnimationFrame(() => event.target.classList.add('opacity-40'));
                },
                end(event) {
                    event.target.classList.remove('opacity-40');
                    this.dragging = null;
                },
                over(event, list) {
                    if (this.dragging === null) return;
                    const card = document.querySelector(`[data-task-id='${this.dragging}']`);
                    if (! card) return;
                    const next = [...list.querySelectorAll('[data-task-id]')]
                        .filter(el => el !== card)
                        .find(el => { const r = el.getBoundingClientRect(); return event.clientY < r.top + r.height / 2; });
                    next ? list.insertBefore(card, next) : list.appendChild(card);
                },
                drop(status, list) {
                    if (this.dragging === null) return;
                    const ids = [...list.querySelectorAll('[data-task-id]')].map(el => Number(el.dataset.taskId));
                    $wire.moveTask(Number(this.dragging), status, ids);
                    this.dragging = null;
                },
             }">
            @foreach (TaskStatus::cases() as $column)
                @php($columnTasks = $this->tasks->where('status', $column))
                <section wire:key="column-{{ $column->value }}" class="flex w-72 shrink-0 flex-col rounded-2xl bg-slate-200/60 dark:bg-slate-900/70"
                         x-data="{ adding: false, title: '' }">
                    <header class="flex items-center gap-2 px-3 pb-2 pt-3">
                        <span class="h-2 w-2 rounded-full {{ $column->dot() }}"></span>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">{{ $column->label() }}</h3>
                        <span class="rounded-full bg-white px-2 text-xs font-semibold text-slate-500 dark:bg-slate-800 dark:text-slate-400">{{ $columnTasks->count() }}</span>
                        @can('tasks.manage')
                            <button @click="adding = true; $nextTick(() => $refs.input.focus())" class="ml-auto rounded p-1 text-slate-400 hover:bg-white hover:text-slate-700 dark:hover:bg-slate-800" title="Añadir tarea">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                            </button>
                        @endcan
                    </header>

                    <div class="min-h-[8rem] flex-1 space-y-2 px-2 pb-2"
                         x-ref="list"
                         @dragover.prevent="over($event, $refs.list)"
                         @drop.prevent="drop('{{ $column->value }}', $refs.list)">
                        @foreach ($columnTasks as $task)
                            <a href="{{ route('tasks.show', $task) }}" wire:navigate wire:key="task-{{ $task->id }}"
                               data-task-id="{{ $task->id }}"
                               @can('tasks.manage') draggable="true" @dragstart="start($event, {{ $task->id }})" @dragend="end($event)" @endcan
                               class="block cursor-pointer rounded-xl border border-slate-200 bg-white p-3 shadow-card transition hover:border-brand-300 hover:shadow-card-hover dark:border-slate-700 dark:bg-slate-800 dark:hover:border-brand-500">
                                <p class="text-sm font-medium leading-snug text-slate-800 dark:text-slate-100 {{ $task->status === TaskStatus::Done ? 'line-through decoration-slate-400' : '' }}">{{ $task->title }}</p>
                                <div class="mt-2.5 flex items-center gap-2">
                                    <svg class="h-3.5 w-3.5 {{ $task->type->color() }}" viewBox="0 0 16 16" fill="currentColor"><rect x="2" y="2" width="12" height="12" rx="3"/></svg>
                                    <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">{{ $task->key() }}</span>
                                    @if (in_array($task->priority, [TaskPriority::High, TaskPriority::Urgent], true))
                                        <span class="{{ $task->priority->badge() }} px-1.5 py-0 text-[10px]">{{ $task->priority->label() }}</span>
                                    @endif
                                    <span class="ml-auto flex items-center gap-2">
                                        @if ($task->subtasks_count)
                                            <span class="flex items-center gap-0.5 text-[11px] {{ $task->done_subtasks_count === $task->subtasks_count ? 'font-semibold text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}" title="Subtareas">
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 11l3 3 8-8M20 12v7a2 2 0 01-2 2H6a2 2 0 01-2-2V5a2 2 0 012-2h9"/></svg>
                                                {{ $task->done_subtasks_count }}/{{ $task->subtasks_count }}
                                            </span>
                                        @endif
                                        @if ($task->attachments_count)
                                            <span class="flex items-center gap-0.5 text-[11px] text-slate-400" title="Adjuntos">
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21.4 11.1l-9.2 9.2a6 6 0 01-8.5-8.5l9.2-9.2a4 4 0 015.7 5.7l-9.2 9.2a2 2 0 01-2.8-2.8l8.5-8.5"/></svg>
                                                {{ $task->attachments_count }}
                                            </span>
                                        @endif
                                        @if ($task->comments_count)
                                            <span class="flex items-center gap-0.5 text-[11px] text-slate-400">
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a8 8 0 01-11.6 7.1L3 21l1.9-6.4A8 8 0 1121 12z"/></svg>
                                                {{ $task->comments_count }}
                                            </span>
                                        @endif
                                        @if ($task->due_on)
                                            <span class="text-[11px] font-medium {{ $task->isOverdue() ? 'text-red-600 dark:text-red-400' : 'text-slate-400' }}">{{ $task->due_on->translatedFormat('d M') }}</span>
                                        @endif
                                        @if ($task->assignee)
                                            <span class="grid h-6 w-6 place-items-center rounded-full bg-brand-600 text-[10px] font-semibold text-white" title="{{ $task->assignee->name }}">{{ $task->assignee->initials() }}</span>
                                        @else
                                            <span class="grid h-6 w-6 place-items-center rounded-full border border-dashed border-slate-300 text-slate-300 dark:border-slate-600" title="Sin asignar">
                                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM4 20a7 7 0 0116 0"/></svg>
                                            </span>
                                        @endif
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>

                    @can('tasks.manage')
                        <div class="px-2 pb-3" x-show="adding" x-cloak>
                            <textarea x-ref="input" x-model="title" rows="2" placeholder="Título de la tarea… (Enter para guardar)"
                                      @keydown.enter.prevent="if (title.trim()) { $wire.quickAdd('{{ $column->value }}', title); title = ''; }"
                                      @keydown.escape="adding = false; title = ''"
                                      @click.outside="adding = false"
                                      class="textarea text-sm"></textarea>
                        </div>
                        <button x-show="! adding" @click="adding = true; $nextTick(() => $refs.input.focus())"
                                class="mx-2 mb-2 flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm text-slate-500 hover:bg-white/70 hover:text-slate-800 dark:hover:bg-slate-800 dark:hover:text-slate-200">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                            Añadir tarea
                        </button>
                    @endcan
                </section>
            @endforeach
        </div>
    @else
        {{-- Vista lista --}}
        <div class="card overflow-hidden">
            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <thead class="surface-muted">
                    <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <th class="px-4 py-3">Clave</th>
                        <th class="px-4 py-3">Tarea</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3">Prioridad</th>
                        <th class="px-4 py-3">Responsable</th>
                        <th class="px-4 py-3">Fecha límite</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->tasks->sortBy(fn ($task) => array_search($task->status, TaskStatus::cases(), true)) as $task)
                        <tr wire:key="row-{{ $task->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                            <td class="whitespace-nowrap px-4 py-3 text-xs font-semibold text-muted">{{ $task->key() }}</td>
                            <td class="px-4 py-3">
                                <a href="{{ route('tasks.show', $task) }}" wire:navigate class="font-medium text-slate-900 hover:text-brand-700 dark:text-slate-100 dark:hover:text-brand-300">{{ $task->title }}</a>
                                <span class="ml-1 text-xs {{ $task->type->color() }}">{{ $task->type->label() }}</span>
                            </td>
                            <td class="px-4 py-3"><span class="{{ $task->status->badge() }}">{{ $task->status->label() }}</span></td>
                            <td class="px-4 py-3"><span class="{{ $task->priority->badge() }}">{{ $task->priority->label() }}</span></td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ $task->assignee?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 {{ $task->isOverdue() ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-600 dark:text-slate-400' }}">{{ $task->due_on?->translatedFormat('d M Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-10 text-center text-muted">No hay tareas con estos filtros.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    <livewire:tasks.create :project-id="$project->id" />

    {{-- Guardar como plantilla --}}
    @if ($showTemplateForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="$set('showTemplateForm', false)"></div>
            <form wire:submit="saveAsTemplate" class="card relative w-full max-w-md space-y-4 p-6">
                <div>
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white">Guardar como tipo de proyecto</h3>
                    <p class="mt-1 text-sm text-muted">
                        Las {{ $this->stats['total'] }} tareas se guardan como etapas, con sus subtareas y prioridad. Las fechas se guardan como días desde el inicio del proyecto; los responsables y estados no se copian. Después puedes ajustarlo en Ajustes → Tipos de proyecto.
                    </p>
                </div>
                <div>
                    <label class="label">Nombre del tipo de proyecto</label>
                    <input type="text" wire:model="template_name" class="input" autofocus>
                    @error('template_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Descripción <span class="font-normal text-muted">(opcional)</span></label>
                    <textarea wire:model="template_description" rows="2" class="textarea" placeholder="Ej. Sitio web de 5 secciones con blog"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('showTemplateForm', false)" class="btn-ghost">Cancelar</button>
                    <button type="submit" class="btn-primary">Guardar tipo</button>
                </div>
            </form>
        </div>
    @endif
</div>
