<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'cliente', except: '')]
    public string $client = '';

    #[Url(as: 'proyecto', except: '')]
    public string $project = '';

    #[Url(as: 'asignado', except: '')]
    public string $assignee = '';

    #[Url(as: 'estado', except: 'abiertas')]
    public string $status = 'abiertas';

    #[Url(as: 'prioridad', except: '')]
    public string $priority = '';

    #[Url(as: 'vencidas', except: false)]
    public bool $overdueOnly = false;

    /** «lista» o «tablero» (Kanban por estado). */
    #[Url(as: 'vista', except: 'lista')]
    public string $view = 'lista';

    /** Tarea abierta en el modal de detalle. */
    #[Url(as: 'tarea', except: null)]
    public ?int $openTaskId = null;

    /** @var list<int|string> Tareas marcadas para acciones en lote. */
    public array $selected = [];

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'selected') || $property === 'openTaskId') {
            return;
        }

        // Al cambiar los filtros se limpia la selección para no tocar tareas ocultas.
        $this->selected = [];

        if ($property === 'client') {
            $this->project = '';
        }

        $this->resetPage();
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::orderBy('name')->get();
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::when($this->client !== '', fn ($query) => $query->where('client_id', $this->client))
            ->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::orderBy('name')->get();
    }

    private function query(bool $byStatus = true): Builder
    {
        return Task::query()
            ->when($this->search !== '', fn ($query) => $query->where('tasks.title', 'like', "%{$this->search}%"))
            ->when($this->client !== '', fn ($query) => $query->whereHas('project', fn ($query) => $query->where('client_id', $this->client)))
            ->when($this->project !== '', fn ($query) => $query->where('tasks.project_id', $this->project))
            ->when($this->assignee === 'yo', fn ($query) => $query->where('tasks.assignee_id', auth()->id()))
            ->when($this->assignee === 'nadie', fn ($query) => $query->whereNull('tasks.assignee_id'))
            ->when(ctype_digit($this->assignee), fn ($query) => $query->where('tasks.assignee_id', (int) $this->assignee))
            ->when($byStatus && $this->status === 'abiertas', fn ($query) => $query->open())
            ->when($byStatus ? TaskStatus::tryFrom($this->status) : null, fn ($query, TaskStatus $status) => $query->where('tasks.status', $status))
            ->when($this->priority !== '', fn ($query) => $query->where('tasks.priority', $this->priority))
            ->when($this->overdueOnly, fn ($query) => $query->overdue());
    }

    #[Computed]
    public function tasks(): LengthAwarePaginator
    {
        return $this->query()
            ->with(['project.client', 'assignee'])
            // Etapa N de M dentro de su proyecto.
            ->addSelect([
                'stage_index' => Task::from('tasks as s')->selectRaw('count(*)')
                    ->whereColumn('s.project_id', 'tasks.project_id')
                    ->where(fn ($query) => $query->whereColumn('s.stage_position', '<', 'tasks.stage_position')
                        ->orWhere(fn ($query) => $query->whereColumn('s.stage_position', 'tasks.stage_position')->whereColumn('s.id', '<=', 'tasks.id'))),
                'stage_total' => Task::from('tasks as s')->selectRaw('count(*)')->whereColumn('s.project_id', 'tasks.project_id'),
            ])
            // Vencidas y con fecha primero, luego por prioridad.
            ->orderByRaw('CASE WHEN tasks.due_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('tasks.due_on')
            ->orderByRaw("CASE tasks.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderBy('tasks.id')
            ->paginate(25);
    }

    /**
     * @return array{open: int, overdue: int, unassigned: int}
     */
    #[Computed]
    public function summary(): array
    {
        return [
            'open' => Task::open()->count(),
            'overdue' => Task::overdue()->count(),
            'unassigned' => Task::open()->whereNull('assignee_id')->count(),
        ];
    }

    public function complete(int $id): void
    {
        $this->authorize('tasks.manage');

        $task = Task::findOrFail($id);
        $task->update(['status' => TaskStatus::Done]);

        unset($this->tasks, $this->summary);
        $this->dispatch('toast', message: "{$task->key()} marcada como hecha.");
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'client', 'project', 'assignee', 'priority', 'overdueOnly']);
        $this->status = 'abiertas';
        $this->resetPage();
    }

    /**
     * Marca o desmarca todas las tareas de la página visible.
     */
    public function togglePage(): void
    {
        $ids = $this->tasks->pluck('id')->map(fn ($id) => (string) $id)->all();
        $selected = array_map('strval', $this->selected);

        $this->selected = array_diff($ids, $selected) === []
            ? array_values(array_diff($selected, $ids))
            : array_values(array_unique([...$selected, ...$ids]));
    }

    /**
     * @return \Illuminate\Support\Collection<int, Task>
     */
    private function selectedTasks(): \Illuminate\Support\Collection
    {
        $ids = array_filter(array_map('intval', $this->selected));

        return Task::whereIn('id', $ids)->get();
    }

    /**
     * Aplica un cambio a todas las tareas seleccionadas, una por una para que
     * cada una registre su historial y avise a su responsable.
     */
    public function applyBulk(string $field, ?string $value): void
    {
        $this->authorize('tasks.manage');

        $value = (string) $value;
        $attributes = match ($field) {
            'status' => ['status' => TaskStatus::tryFrom($value) ?? abort(422)],
            'priority' => ['priority' => TaskPriority::tryFrom($value) ?? abort(422)],
            'assignee' => ['assignee_id' => match (true) {
                $value === 'nadie' => null,
                ctype_digit($value) && User::whereKey((int) $value)->exists() => (int) $value,
                default => abort(422),
            }],
            'due_on' => ['due_on' => match (true) {
                $value === '' => null,
                (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false => $value,
                default => abort(422),
            }],
            default => abort(422),
        };

        $tasks = $this->selectedTasks();
        $tasks->each->update($attributes);

        $this->selected = [];
        unset($this->tasks, $this->summary);
        $this->dispatch('toast', message: $tasks->count() === 1 ? '1 tarea actualizada.' : "{$tasks->count()} tareas actualizadas.");
    }

    public function deleteSelected(): void
    {
        $this->authorize('tasks.delete');

        $tasks = $this->selectedTasks();
        $tasks->each->delete();

        $this->selected = [];
        unset($this->tasks, $this->summary);
        $this->dispatch('toast', message: $tasks->count() === 1 ? '1 tarea eliminada.' : "{$tasks->count()} tareas eliminadas.");
    }

    /**
     * Tareas del tablero agrupadas por estado. Ignora el filtro de estado
     * (cada columna es un estado) y en «Hecho» solo muestra lo de los últimos 14 días.
     *
     * @return array<string, \Illuminate\Support\Collection<int, Task>>
     */
    #[Computed]
    public function board(): array
    {
        $columns = [];

        foreach (TaskStatus::cases() as $status) {
            $columns[$status->value] = $this->query(byStatus: false)
                ->where('tasks.status', $status)
                ->when($status === TaskStatus::Done, fn ($query) => $query->where('tasks.completed_at', '>=', now()->subDays(14)))
                ->with(['project.client', 'assignee'])
                ->orderByRaw('CASE WHEN tasks.due_on IS NULL THEN 1 ELSE 0 END')
                ->orderBy('tasks.due_on')
                ->orderByRaw("CASE tasks.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
                ->orderBy('tasks.id')
                ->limit(100)
                ->get();
        }

        return $columns;
    }

    /**
     * Cambia el estado de una tarea al soltarla en otra columna del tablero.
     */
    public function moveTask(int $taskId, string $status): void
    {
        $this->authorize('tasks.manage');

        $newStatus = TaskStatus::tryFrom($status) ?? abort(422);
        $task = Task::findOrFail($taskId);

        if ($task->status !== $newStatus) {
            $task->update(['status' => $newStatus]);
            $this->dispatch('toast', message: "{$task->key()} → {$newStatus->label()}");
        }

        unset($this->board, $this->tasks, $this->summary);
    }

    #[On('open-task')]
    public function openTask(int $id): void
    {
        $this->openTaskId = Task::whereKey($id)->exists() ? $id : null;
    }

    #[On('task-modal-closed')]
    public function closeTask(): void
    {
        $this->openTaskId = null;
        unset($this->tasks, $this->summary, $this->board);
    }

    #[Computed]
    public function openedTask(): ?Task
    {
        return $this->openTaskId ? Task::find($this->openTaskId) : null;
    }

    #[On('task-created')]
    public function refreshList(): void
    {
        unset($this->tasks, $this->summary, $this->board);
    }
}; ?>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Trabajo</p>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ $assignee === 'yo' ? 'Mis tareas' : 'Todas las tareas' }}</h2>
            <p class="text-sm text-muted">
                {{ $this->summary['open'] }} abiertas ·
                <button wire:click="$set('overdueOnly', true)" class="font-semibold text-red-600 hover:underline dark:text-red-400">{{ $this->summary['overdue'] }} vencidas</button> ·
                <button wire:click="$set('assignee', 'nadie')" class="hover:underline">{{ $this->summary['unassigned'] }} sin asignar</button>
            </p>
        </div>
        @can('tasks.manage')
            <button wire:click="$dispatch('open-task-create')" class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Nueva tarea
            </button>
        @endcan
    </div>

    {{-- Filtros --}}
    <div class="card mb-4 flex flex-wrap items-center gap-2 p-3">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar…" class="input w-48">
        <select wire:model.live="client" class="select w-44">
            <option value="">Todas las empresas</option>
            @foreach ($this->clients as $clientOption)
                <option value="{{ $clientOption->id }}">{{ $clientOption->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="project" class="select w-44">
            <option value="">Todos los proyectos</option>
            @foreach ($this->projects as $projectOption)
                <option value="{{ $projectOption->id }}">{{ $projectOption->key }} · {{ $projectOption->name }}</option>
            @endforeach
        </select>
        <select wire:model.live="assignee" class="select w-40">
            <option value="">Cualquiera</option>
            <option value="yo">Yo</option>
            <option value="nadie">Sin asignar</option>
            @foreach ($this->users as $user)
                <option value="{{ $user->id }}">{{ $user->name }}</option>
            @endforeach
        </select>
        @if ($view === 'lista')
        <select wire:model.live="status" class="select w-36">
            <option value="abiertas">Abiertas</option>
            @foreach (TaskStatus::cases() as $case)
                <option value="{{ $case->value }}">{{ $case->label() }}</option>
            @endforeach
            <option value="todas">Todas</option>
        </select>
        @endif
        <select wire:model.live="priority" class="select w-32">
            <option value="">Prioridad</option>
            @foreach (TaskPriority::cases() as $case)
                <option value="{{ $case->value }}">{{ $case->label() }}</option>
            @endforeach
        </select>
        <label class="inline-flex items-center gap-2 px-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" wire:model.live="overdueOnly" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
            Solo vencidas
        </label>
        <button wire:click="clearFilters" class="btn-ghost btn-sm ml-auto">Limpiar filtros</button>
        <div class="flex rounded-lg bg-slate-100 p-1 dark:bg-slate-800" role="tablist" aria-label="Vista">
            @foreach (['lista' => 'Lista', 'tablero' => 'Tablero'] as $value => $label)
                <button wire:click="$set('view', '{{ $value }}')" role="tab" aria-selected="{{ $view === $value ? 'true' : 'false' }}"
                        class="flex items-center gap-1.5 rounded-md px-3 py-1 text-sm font-medium {{ $view === $value ? 'bg-brand-600 text-white' : 'text-slate-600 hover:text-slate-900 dark:text-slate-300' }}">
                    @if ($value === 'lista')
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>
                    @else
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><rect x="3" y="4" width="5" height="16" rx="1"/><rect x="10" y="4" width="5" height="10" rx="1"/><rect x="17" y="4" width="4" height="13" rx="1"/></svg>
                    @endif
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    {{-- Acciones en lote --}}
    @if ($view === 'lista' && count($selected) > 0)
        @can('tasks.manage')
            <div class="sticky top-16 z-10 mb-4 flex flex-wrap items-center gap-2 rounded-xl bg-slate-900 p-3 text-sm text-white shadow-lg ring-1 ring-slate-900/10 dark:bg-slate-950 dark:ring-slate-700 lg:top-2">
                <span class="px-2 font-semibold">{{ count($selected) }} {{ count($selected) === 1 ? 'seleccionada' : 'seleccionadas' }}</span>

                <select wire:change="applyBulk('status', $event.target.value)" class="select w-36 py-1.5 text-slate-900" aria-label="Cambiar estado">
                    <option value="">Estado…</option>
                    @foreach (TaskStatus::cases() as $case)
                        <option value="{{ $case->value }}">{{ $case->label() }}</option>
                    @endforeach
                </select>
                <select wire:change="applyBulk('assignee', $event.target.value)" class="select w-40 py-1.5 text-slate-900" aria-label="Cambiar responsable">
                    <option value="">Responsable…</option>
                    <option value="nadie">Sin asignar</option>
                    @foreach ($this->users as $user)
                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                    @endforeach
                </select>
                <select wire:change="applyBulk('priority', $event.target.value)" class="select w-32 py-1.5 text-slate-900" aria-label="Cambiar prioridad">
                    <option value="">Prioridad…</option>
                    @foreach (TaskPriority::cases() as $case)
                        <option value="{{ $case->value }}">{{ $case->label() }}</option>
                    @endforeach
                </select>
                <label class="flex items-center gap-1.5">
                    <span class="text-slate-300">Fecha</span>
                    <input type="date" wire:change="applyBulk('due_on', $event.target.value)" class="input w-40 py-1.5 text-slate-900" aria-label="Cambiar fecha límite">
                </label>
                <button wire:click="applyBulk('due_on', '')" class="rounded-md px-2 py-1 text-slate-300 hover:bg-white/10 hover:text-white">Quitar fecha</button>

                <div class="ml-auto flex items-center gap-1">
                    @can('tasks.delete')
                        <button wire:click="deleteSelected" wire:confirm="¿Eliminar {{ count($selected) }} {{ count($selected) === 1 ? 'tarea' : 'tareas' }}? Esta acción no se puede deshacer."
                                class="rounded-md px-3 py-1 font-medium text-red-300 hover:bg-red-500/20 hover:text-red-200">Eliminar</button>
                    @endcan
                    <button wire:click="$set('selected', [])" class="rounded-md px-3 py-1 text-slate-300 hover:bg-white/10 hover:text-white">Cancelar</button>
                </div>
            </div>
        @endcan
    @endif

    @if ($view === 'tablero')
        @include('tasks.board', ['columns' => $this->board])
    @else
    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead class="surface-muted">
                <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    @can('tasks.manage')
                        @php($pageIds = $this->tasks->pluck('id')->map(fn ($id) => (string) $id)->all())
                        <th class="w-8 py-3 pl-4">
                            <input type="checkbox" wire:click="togglePage" title="Seleccionar la página"
                                   @checked($pageIds !== [] && array_diff($pageIds, array_map('strval', $selected)) === [])
                                   class="rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-800">
                        </th>
                    @endcan
                    <th class="w-10 px-4 py-3"></th>
                    <th class="px-4 py-3">Tarea</th>
                    <th class="px-4 py-3">Empresa / proyecto</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Prioridad</th>
                    <th class="px-4 py-3">Responsable</th>
                    <th class="px-4 py-3">Fecha límite</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($this->tasks as $task)
                    <tr wire:key="task-{{ $task->id }}" class="{{ in_array((string) $task->id, array_map('strval', $selected), true) ? 'bg-brand-50/60 dark:bg-slate-800/70' : '' }} hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        @can('tasks.manage')
                            <td class="py-3 pl-4">
                                <input type="checkbox" wire:model.live="selected" value="{{ $task->id }}" aria-label="Seleccionar {{ $task->key() }}"
                                       class="rounded border-slate-300 text-brand-600 focus:ring-brand-500 dark:border-slate-600 dark:bg-slate-800">
                            </td>
                        @endcan
                        <td class="px-4 py-3">
                            @if ($task->status !== TaskStatus::Done && auth()->user()->can('tasks.manage'))
                                <button wire:click="complete({{ $task->id }})" title="Marcar como hecha"
                                        class="grid h-5 w-5 place-items-center rounded-full border-2 border-slate-300 text-transparent transition hover:border-emerald-500 hover:text-emerald-500 dark:border-slate-600">
                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            @elseif ($task->status === TaskStatus::Done)
                                <span class="grid h-5 w-5 place-items-center rounded-full bg-emerald-500 text-white">
                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <a href="{{ route('tasks.show', $task) }}" @click="if (! ($event.metaKey || $event.ctrlKey || $event.shiftKey)) { $event.preventDefault(); $wire.openTask({{ $task->id }}) }" class="font-medium text-slate-900 hover:text-brand-700 dark:text-slate-100 dark:hover:text-brand-300">{{ $task->title }}</a>
                            <p class="text-xs text-muted">Etapa {{ $task->stage_index }}/{{ $task->stage_total }} · {{ $task->key() }}</p>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-sm" style="background: {{ $task->project->color }}"></span>
                                <div class="min-w-0">
                                    <p class="truncate text-slate-800 dark:text-slate-200">{{ $task->project->client->name }}</p>
                                    <a href="{{ route('projects.show', $task->project) }}" wire:navigate class="truncate text-xs text-muted hover:underline">{{ $task->project->name }}</a>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3"><span class="{{ $task->status->badge() }}">{{ $task->status->label() }}</span></td>
                        <td class="px-4 py-3"><span class="{{ $task->priority->badge() }}">{{ $task->priority->label() }}</span></td>
                        <td class="px-4 py-3">
                            @if ($task->assignee)
                                <span class="flex items-center gap-2 text-slate-700 dark:text-slate-300">
                                    <span class="grid h-6 w-6 place-items-center rounded-full bg-brand-600 text-[10px] font-semibold text-white">{{ $task->assignee->initials() }}</span>
                                    {{ $task->assignee->name }}
                                </span>
                            @else
                                <span class="text-muted">Sin asignar</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">
                            @if ($task->due_on)
                                <span class="{{ $task->isOverdue() ? 'font-semibold text-red-600 dark:text-red-400' : ($task->due_on->isToday() ? 'font-semibold text-amber-600 dark:text-amber-400' : 'text-slate-600 dark:text-slate-400') }}">
                                    {{ $task->due_on->isToday() ? 'Hoy' : $task->due_on->translatedFormat('d M Y') }}
                                </span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-12 text-center text-muted">No hay tareas con estos filtros. 🎉</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->tasks->links() }}</div>
    @endif

    {{-- Detalle de la tarea en modal --}}
    @if ($this->openedTask)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-2 sm:p-6"
             x-data="{ init() { document.body.classList.add('overflow-hidden') }, destroy() { document.body.classList.remove('overflow-hidden') } }"
             @keydown.escape.window="if (! ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) $wire.closeTask()">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="closeTask"></div>
            <div class="relative w-full max-w-6xl rounded-2xl bg-slate-50 shadow-2xl ring-1 ring-slate-900/10 dark:bg-slate-950 dark:ring-slate-700" role="dialog" aria-modal="true">
                <button wire:click="closeTask" class="absolute right-3 top-3 z-10 flex items-center gap-1 rounded-lg px-2 py-1 text-sm text-slate-500 hover:bg-slate-200 hover:text-slate-800 dark:hover:bg-slate-800 dark:hover:text-slate-200" title="Cerrar (Esc)">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span class="hidden sm:inline">Cerrar</span>
                </button>
                <livewire:tasks.show :task="$this->openedTask" :modal="true" :key="'task-modal-'.$openTaskId" />
            </div>
        </div>
    @endif

    <livewire:tasks.create />
</div>
