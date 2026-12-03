<?php

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\ProjectTemplate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Url(as: 'cliente', except: '')]
    public string $clientFilter = '';

    #[Url(as: 'estado', except: 'active')]
    public string $statusFilter = 'active';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $client_id = '';

    public string $name = '';

    public string $key = '';

    public string $description = '';

    public string $status = 'active';

    public string $color = '#4f46e5';

    public string $starts_on = '';

    public string $due_on = '';

    public string $template_id = '';

    /**
     * @return Collection<int, ProjectTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        return ProjectTemplate::orderBy('name')->get();
    }

    public function updatedTemplateId(string $value): void
    {
        $template = $value !== '' ? ProjectTemplate::find($value) : null;

        if ($template) {
            $this->color = $template->color;
            $this->description = $this->description ?: (string) $template->description;
        }
    }

    public function deleteTemplate(int $id): void
    {
        $this->authorize('projects.manage');

        $template = ProjectTemplate::findOrFail($id);
        $template->delete();

        unset($this->templates);
        $this->dispatch('toast', message: "Plantilla «{$template->name}» eliminada.");
    }

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::where('active', true)->orderBy('name')->get();
    }

    /**
     * Proyectos filtrados, agrupados por empresa (cliente).
     *
     * @return \Illuminate\Support\Collection<int, Collection<int, Project>>
     */
    #[Computed]
    public function groups(): \Illuminate\Support\Collection
    {
        return Project::query()
            ->with('client')
            ->when($this->clientFilter !== '', fn ($query) => $query->where('client_id', $this->clientFilter))
            ->when($this->statusFilter !== 'all', fn ($query) => $query->where('status', $this->statusFilter))
            ->withCount([
                'tasks',
                'tasks as done_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done),
                'tasks as overdue_tasks_count' => fn ($query) => $query->overdue(),
            ])
            ->orderBy('name')
            ->get()
            ->sortBy(fn (Project $project) => $project->client->name)
            ->groupBy('client_id');
    }

    public function create(): void
    {
        $this->resetForm();
        $this->client_id = $this->clientFilter;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $project = Project::findOrFail($id);

        $this->editingId = $project->id;
        $this->client_id = (string) $project->client_id;
        $this->name = $project->name;
        $this->key = $project->key;
        $this->description = (string) $project->description;
        $this->status = $project->status->value;
        $this->color = $project->color;
        $this->starts_on = (string) $project->starts_on?->toDateString();
        $this->due_on = (string) $project->due_on?->toDateString();
        $this->showForm = true;
    }

    public function updatedName(string $value): void
    {
        if (! $this->editingId) {
            $this->key = Project::suggestKey($value);
        }
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $this->authorize('projects.manage');

        $this->key = mb_strtoupper(trim($this->key));
        $data = $this->validate([
            'client_id' => ['required', Rule::exists('clients', 'id')],
            'name' => ['required', 'string', 'max:255'],
            'key' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/',
                Rule::unique('projects', 'key')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'starts_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'template_id' => ['nullable', Rule::exists('project_templates', 'id')],
        ], [
            'key.regex' => 'La clave solo puede tener letras y números, sin espacios.',
            'key.unique' => 'Ya hay otro proyecto con esa clave.',
        ]);

        $data = array_map(fn ($value) => $value === '' ? null : $value, $data);

        if ($this->editingId) {
            Project::findOrFail($this->editingId)->update($data);
            session()->flash('status', 'Proyecto actualizado.');
            $this->resetForm();

            return;
        }

        $templateId = $data['template_id'] ?? null;
        unset($data['template_id']);

        $project = Project::create($data);

        if ($templateId && ! $this->editingId) {
            $count = ProjectTemplate::findOrFail($templateId)->applyTo($project);
            session()->flash('status', "Proyecto creado con {$count} ".($count === 1 ? 'tarea' : 'tareas').' de la plantilla.');
        }
        $this->redirectRoute('projects.show', $project, navigate: true);
    }

    private function resetForm(): void
    {
        $this->reset(['showForm', 'editingId', 'client_id', 'name', 'key', 'description', 'starts_on', 'due_on', 'template_id']);
        $this->status = ProjectStatus::Active->value;
        $this->color = '#4f46e5';
        $this->resetErrorBag();
    }
}; ?>

<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Trabajo</p>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">Proyectos</h2>
            <p class="text-sm text-muted">Agrupados por empresa. Entra a uno para ver su tablero.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select wire:model.live="clientFilter" class="select w-48">
                <option value="">Todas las empresas</option>
                @foreach ($this->clients as $client)
                    <option value="{{ $client->id }}">{{ $client->name }}</option>
                @endforeach
            </select>
            <select wire:model.live="statusFilter" class="select w-36">
                @foreach (ProjectStatus::cases() as $case)
                    <option value="{{ $case->value }}">{{ $case->label() }}</option>
                @endforeach
                <option value="all">Todos</option>
            </select>
            @can('projects.manage')
                <button wire:click="create" class="btn-primary">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                    Nuevo proyecto
                </button>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">{{ session('status') }}</div>
    @endif

    @if ($showForm)
        <form wire:submit="save" class="card mb-6 space-y-4 p-6">
            <h3 class="font-semibold text-slate-800 dark:text-slate-100">{{ $editingId ? 'Editar proyecto' : 'Nuevo proyecto' }}</h3>
            @if ($this->clients->isEmpty())
                <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">
                    Primero da de alta una empresa en <a href="{{ route('clients.index') }}" wire:navigate class="font-semibold underline">Empresas</a>.
                </p>
            @endif
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-6">
                @if (! $editingId && $this->templates->isNotEmpty())
                    <div class="sm:col-span-6">
                        <label class="label">Plantilla</label>
                        <select wire:model.live="template_id" class="select">
                            <option value="">Proyecto en blanco</option>
                            @foreach ($this->templates as $template)
                                <option value="{{ $template->id }}">{{ $template->name }} ({{ $template->taskCount() }} {{ $template->taskCount() === 1 ? 'tarea' : 'tareas' }})</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-muted">Copia las tareas y subtareas de la plantilla. Las fechas límite se calculan a partir de la fecha de inicio (o de hoy).</p>
                        @error('template_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="sm:col-span-2">
                    <label class="label">Empresa</label>
                    <select wire:model="client_id" class="select">
                        <option value="">— Selecciona —</option>
                        @foreach ($this->clients as $client)
                            <option value="{{ $client->id }}">{{ $client->name }}</option>
                        @endforeach
                    </select>
                    @error('client_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label class="label">Nombre del proyecto</label>
                    <input type="text" wire:model.live.debounce.400ms="name" class="input">
                    @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Clave</label>
                    <input type="text" wire:model="key" maxlength="10" class="input uppercase" placeholder="WEB">
                    @error('key') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-6">
                    <label class="label">Descripción</label>
                    <textarea wire:model="description" rows="2" class="textarea"></textarea>
                </div>
                <div class="sm:col-span-2">
                    <label class="label">Estado</label>
                    <select wire:model="status" class="select">
                        @foreach (ProjectStatus::cases() as $case)
                            <option value="{{ $case->value }}">{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="label">Inicio</label>
                    <input type="date" wire:model="starts_on" class="input">
                </div>
                <div class="sm:col-span-1">
                    <label class="label">Entrega</label>
                    <input type="date" wire:model="due_on" class="input">
                    @error('due_on') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Color</label>
                    <input type="color" wire:model="color" class="h-10 w-full rounded border-slate-300 dark:border-slate-700">
                </div>
            </div>
            <p class="text-xs text-muted">La clave se usa para numerar las tareas: <strong>{{ $key ?: 'WEB' }}-1</strong>, <strong>{{ $key ?: 'WEB' }}-2</strong>…</p>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary">{{ $editingId ? 'Guardar' : 'Crear y abrir tablero' }}</button>
                <button type="button" wire:click="cancel" class="btn-ghost">Cancelar</button>
            </div>
        </form>
    @endif

    <div class="space-y-8">
        @forelse ($this->groups as $projects)
            @php($client = $projects->first()->client)
            <section wire:key="group-{{ $client->id }}">
                <div class="mb-3 flex items-center gap-2">
                    <span class="grid h-7 w-7 place-items-center rounded-lg text-[11px] font-bold text-white" style="background: {{ $client->color }}">{{ $client->initials() }}</span>
                    <h3 class="font-semibold text-slate-800 dark:text-slate-100">{{ $client->name }}</h3>
                    <span class="text-xs text-muted">{{ $projects->count() }} {{ Str::plural('proyecto', $projects->count()) }}</span>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($projects as $project)
                        <div wire:key="project-{{ $project->id }}" class="card group relative flex flex-col overflow-hidden transition hover:shadow-card-hover">
                            <span class="absolute inset-y-0 left-0 w-1" style="background: {{ $project->color }}"></span>
                            <a href="{{ route('projects.show', $project) }}" wire:navigate class="flex flex-1 flex-col p-5 pl-6">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold tracking-wide text-muted">{{ $project->key }}</span>
                                    <span class="{{ $project->status->badge() }}">{{ $project->status->label() }}</span>
                                </div>
                                <p class="mt-1 font-semibold text-slate-900 group-hover:text-brand-700 dark:text-slate-100 dark:group-hover:text-brand-300">{{ $project->name }}</p>
                                @if ($project->description)
                                    <p class="mt-1 line-clamp-2 text-sm text-muted">{{ $project->description }}</p>
                                @endif

                                <div class="mt-auto pt-4">
                                    <div class="flex items-center justify-between text-xs text-muted">
                                        <span>{{ $project->done_tasks_count }}/{{ $project->tasks_count }} tareas</span>
                                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $project->progress() }}%</span>
                                    </div>
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                        <div class="h-full rounded-full" style="width: {{ $project->progress() }}%; background: {{ $project->color }}"></div>
                                    </div>
                                    <div class="mt-3 flex items-center gap-3 text-xs">
                                        @if ($project->overdue_tasks_count)
                                            <span class="badge-danger">{{ $project->overdue_tasks_count }} vencidas</span>
                                        @endif
                                        @if ($project->due_on)
                                            <span class="text-muted {{ $project->due_on->isPast() && $project->status !== ProjectStatus::Finished ? 'text-red-600 dark:text-red-400' : '' }}">Entrega {{ $project->due_on->translatedFormat('d M Y') }}</span>
                                        @endif
                                    </div>
                                </div>
                            </a>
                            @can('projects.manage')
                                <button wire:click="edit({{ $project->id }})" class="absolute right-3 bottom-3 hidden rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 group-hover:block dark:hover:bg-slate-800" title="Editar proyecto">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.2 5.2l3.6 3.6M4 20l4.5-1 10.3-10.3a2.5 2.5 0 00-3.5-3.5L5 15.5 4 20z"/></svg>
                                </button>
                            @endcan
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="card p-12 text-center">
                <p class="text-sm text-muted">No hay proyectos con estos filtros.</p>
            </div>
        @endforelse
    </div>

    {{-- Plantillas --}}
    @can('projects.manage')
        <section class="mt-10">
            <h3 class="text-sm font-semibold uppercase tracking-wider text-slate-500">Plantillas de proyecto</h3>
            @if ($this->templates->isEmpty())
                <p class="mt-2 text-sm text-muted">Aún no hay plantillas. Abre un proyecto y usa «Guardar como plantilla» para reutilizar sus tareas.</p>
            @else
                <div class="card mt-3 divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($this->templates as $template)
                        <div wire:key="template-{{ $template->id }}" class="flex items-center gap-3 px-4 py-3">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-sm" style="background: {{ $template->color }}"></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ $template->name }}</p>
                                <p class="truncate text-xs text-muted">{{ $template->taskCount() }} {{ $template->taskCount() === 1 ? 'tarea' : 'tareas' }}{{ $template->description ? ' · '.$template->description : '' }}</p>
                            </div>
                            <button wire:click="deleteTemplate({{ $template->id }})" wire:confirm="¿Eliminar la plantilla «{{ $template->name }}»? Los proyectos creados con ella no cambian."
                                    class="rounded-md p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40" title="Eliminar plantilla">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2m-8 0l1 12a1 1 0 001 1h6a1 1 0 001-1l1-12"/></svg>
                            </button>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endcan
</div>
