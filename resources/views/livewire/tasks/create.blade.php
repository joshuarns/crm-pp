<?php

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

/**
 * Modal «Nueva tarea». Se abre con el evento open-task-create (opcionalmente con un estado
 * y una fecha límite, p. ej. desde el calendario).
 * Si se monta con un proyecto fijo (tablero), no pide proyecto.
 */
new class extends Component
{
    public ?int $fixedProjectId = null;

    public bool $open = false;

    public string $project_id = '';

    public string $title = '';

    public string $description = '';

    public string $type = 'task';

    public string $priority = 'medium';

    public string $status = 'todo';

    public string $assignee_id = '';

    public string $due_on = '';

    public function mount(?int $projectId = null): void
    {
        $this->fixedProjectId = $projectId;
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::with('client')->where('status', '!=', 'finished')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::where('active', true)->orderBy('name')->get();
    }

    #[On('open-task-create')]
    public function openModal(?string $status = null, ?string $dueOn = null): void
    {
        $this->resetForm();
        $this->status = TaskStatus::tryFrom((string) $status)?->value ?? TaskStatus::Todo->value;
        $this->due_on = $dueOn && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueOn) ? $dueOn : '';
        $this->project_id = (string) ($this->fixedProjectId ?? '');
        $this->open = true;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function save(): void
    {
        $this->authorize('tasks.manage');

        if ($this->fixedProjectId) {
            $this->project_id = (string) $this->fixedProjectId;
        }


        $data = $this->validate([
            'project_id' => ['required', Rule::exists('projects', 'id')],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'type' => ['required', Rule::enum(TaskType::class)],
            'priority' => ['required', Rule::enum(TaskPriority::class)],
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'assignee_id' => ['nullable', Rule::exists('users', 'id')],
            'due_on' => ['nullable', 'date'],
        ]);

        $task = Task::create(array_map(fn ($value) => $value === '' ? null : $value, $data));

        $this->open = false;
        $this->dispatch('task-created', id: $task->id);
        $this->dispatch('toast', message: "Tarea {$task->key()} creada.");
    }

    private function resetForm(): void
    {
        $this->reset(['project_id', 'title', 'description', 'assignee_id', 'due_on']);
        $this->type = TaskType::Task->value;
        $this->priority = TaskPriority::Medium->value;
        $this->resetErrorBag();
    }
}; ?>

<div>
    @if ($open)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:pt-16" x-data @keydown.escape.window="$wire.close()">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="close"></div>
            <form wire:submit="save" class="card relative w-full max-w-2xl space-y-4 p-6">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white">{{ $fixedProjectId ? 'Nueva etapa' : 'Nueva tarea' }}</h3>
                    <button type="button" wire:click="close" class="btn-ghost p-1.5" aria-label="Cerrar">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>

                @unless ($fixedProjectId)
                    <div>
                        <label class="label">Proyecto</label>
                        <select wire:model="project_id" class="select">
                            <option value="">— Selecciona —</option>
                            @foreach ($this->projects->groupBy(fn ($project) => $project->client->name) as $clientName => $clientProjects)
                                <optgroup label="{{ $clientName }}">
                                    @foreach ($clientProjects as $project)
                                        <option value="{{ $project->id }}">{{ $project->key }} · {{ $project->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @error('project_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endunless

                <div>
                    <label class="label">Título</label>
                    <input type="text" wire:model="title" class="input" placeholder="¿Qué hay que hacer?" autofocus>
                    @error('title') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="label">Descripción</label>
                    <textarea wire:model="description" rows="4" class="textarea" placeholder="Detalles, enlaces, criterios de aceptación…"></textarea>
                </div>

                <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label">Tipo</label>
                        <select wire:model="type" class="select">
                            @foreach (TaskType::cases() as $case)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label">Prioridad</label>
                        <select wire:model="priority" class="select">
                            @foreach (TaskPriority::cases() as $case)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label">Estado</label>
                        <select wire:model="status" class="select">
                            @foreach (TaskStatus::cases() as $case)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Responsable</label>
                        <select wire:model="assignee_id" class="select">
                            <option value="">Sin asignar</option>
                            @foreach ($this->users as $user)
                                <option value="{{ $user->id }}">{{ $user->name }}{{ $user->id === auth()->id() ? ' (yo)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label">Fecha límite</label>
                        <input type="date" wire:model="due_on" class="input">
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                    <button type="button" wire:click="close" class="btn-ghost">Cancelar</button>
                    <button type="submit" class="btn-primary">{{ $fixedProjectId ? 'Crear etapa' : 'Crear tarea' }}</button>
                </div>
            </form>
        </div>
    @endif
</div>
