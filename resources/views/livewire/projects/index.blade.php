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

    #[Url(as: 'tipo', except: '')]
    public string $typeFilter = '';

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

    public ?int $deletingId = null;

    public string $deleteConfirm = '';

    public function confirmDelete(int $id): void
    {
        $this->authorize('projects.manage');

        $this->deletingId = Project::findOrFail($id)->id;
        $this->deleteConfirm = '';
        $this->resetErrorBag('deleteConfirm');
    }

    public function cancelDelete(): void
    {
        $this->reset('deletingId', 'deleteConfirm');
    }

    /**
     * Elimina el proyecto con sus tareas, comentarios, historial y adjuntos.
     * Se confirma escribiendo la clave del proyecto.
     */
    public function destroy(): void
    {
        $this->authorize('projects.manage');

        $project = Project::findOrFail($this->deletingId);
        $this->resetErrorBag('deleteConfirm');

        if (mb_strtoupper(trim($this->deleteConfirm)) !== $project->key) {
            $this->addError('deleteConfirm', 'La clave no coincide. Escríbela para confirmar.');

            return;
        }

        $name = $project->name;
        $project->delete();

        if ($this->editingId === $project->id) {
            $this->resetForm();
        }

        $this->reset('deletingId', 'deleteConfirm');
        unset($this->groups);
        $this->dispatch('toast', message: "Proyecto «{$name}» eliminado.");
    }

    public function mount(): void
    {
        // Desde la ficha de una empresa: abre el formulario con la empresa ya elegida.
        if (request()->boolean('nuevo') && auth()->user()->can('projects.manage')) {
            $this->create();
        }
    }

    /**
     * @return Collection<int, ProjectTemplate>
     */
    #[Computed]
    public function templates(): Collection
    {
        return ProjectTemplate::orderBy('position')->orderBy('name')->get();
    }

    public function updatedTemplateId(string $value): void
    {
        $template = $value !== '' ? ProjectTemplate::find($value) : null;

        if ($template) {
            $this->color = $template->color;
            $this->description = $this->description ?: (string) $template->description;
        }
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
            ->with(['client', 'type'])
            ->when($this->typeFilter !== '', fn ($query) => $query->where('project_template_id', $this->typeFilter))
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
        $templateId = $data['template_id'] ?? null;
        unset($data['template_id']);

        if ($this->editingId) {
            Project::findOrFail($this->editingId)->update($data);
            session()->flash('status', 'Proyecto actualizado.');
            $this->resetForm();

            return;
        }

        $project = Project::create([...$data, 'project_template_id' => $templateId]);

        if ($templateId) {
            $count = ProjectTemplate::findOrFail($templateId)->applyTo($project);
            session()->flash('status', "Proyecto creado con {$count} ".($count === 1 ? 'etapa precargada' : 'etapas precargadas').'.');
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
            <p class="text-sm text-muted">Agrupados por empresa. Entra a uno para ver y marcar sus etapas.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select wire:model.live="clientFilter" class="select w-48">
                <option value="">Todas las empresas</option>
                @foreach ($this->clients as $client)
                    <option value="{{ $client->id }}">{{ $client->name }}</option>
                @endforeach
            </select>
            @if ($this->templates->isNotEmpty())
                <select wire:model.live="typeFilter" class="select w-44">
                    <option value="">Todos los tipos</option>
                    @foreach ($this->templates as $template)
                        <option value="{{ $template->id }}">{{ $template->name }}</option>
                    @endforeach
                </select>
            @endif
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
                @if (! $editingId)
                    <div class="sm:col-span-6">
                        <label class="label">Tipo de proyecto</label>
                        <select wire:model.live="template_id" class="select">
                            <option value="">Sin tipo (proyecto en blanco)</option>
                            @foreach ($this->templates as $template)
                                <option value="{{ $template->id }}">{{ $template->name }}</option>
                            @endforeach
                        </select>
                        @if ($template_id !== '' && ($selectedType = $this->templates->firstWhere('id', (int) $template_id)))
                            <p class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800/60 dark:text-slate-300">
                                <span class="font-semibold">{{ count($selectedType->stageTitles()) }} etapas que se precargan:</span> {{ implode(' → ', $selectedType->stageTitles()) }}
                            </p>
                        @endif
                        <p class="mt-1 text-xs text-muted">Las etapas se cargan en el proyecto, listas para asignarlas a un colaborador. Sus fechas se calculan con los días de cada etapa desde la fecha de inicio (o desde hoy).
                            @can('projects.manage') <a href="{{ route('settings.project-types') }}" wire:navigate class="underline">Administrar tipos</a>@endcan
                        </p>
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
            <p class="text-xs text-muted">La clave es un código corto para identificar las etapas: <strong>{{ $key ?: 'WEB' }}-1</strong>, <strong>{{ $key ?: 'WEB' }}-2</strong>…</p>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary">{{ $editingId ? 'Guardar' : 'Crear proyecto' }}</button>
                <button type="button" wire:click="cancel" class="btn-ghost">Cancelar</button>
                @if ($editingId)
                    <button type="button" wire:click="confirmDelete({{ $editingId }})" class="btn-ghost ml-auto text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40">Eliminar proyecto</button>
                @endif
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
                                @if ($project->type)
                                    <p class="mt-0.5 flex items-center gap-1.5 text-xs text-muted">
                                        <span class="h-1.5 w-1.5 rounded-full" style="background: {{ $project->type->color }}"></span>{{ $project->type->name }}
                                    </p>
                                @endif
                                @if ($project->description)
                                    <p class="mt-1 line-clamp-2 text-sm text-muted">{{ $project->description }}</p>
                                @endif

                                <div class="mt-auto pt-4">
                                    <div class="flex items-center justify-between text-xs text-muted">
                                        <span>{{ $project->done_tasks_count }}/{{ $project->tasks_count }} etapas</span>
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
                                <div class="absolute bottom-3 right-3 flex gap-0.5">
                                    <button wire:click="edit({{ $project->id }})" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800" title="Editar proyecto">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.2 5.2l3.6 3.6M4 20l4.5-1 10.3-10.3a2.5 2.5 0 00-3.5-3.5L5 15.5 4 20z"/></svg>
                                    </button>
                                    <button wire:click="confirmDelete({{ $project->id }})" class="rounded-md p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40" title="Eliminar proyecto">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2m-8 0l1 12a1 1 0 001 1h6a1 1 0 001-1l1-12"/></svg>
                                    </button>
                                </div>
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

    {{-- Modal: eliminar proyecto (escribir la clave para confirmar) --}}
    @if ($deletingId)
        @php($del = Project::withCount('tasks')->find($deletingId))
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="cancelDelete"></div>
            <div class="relative w-full max-w-md card p-6">
                <div class="flex items-center gap-3">
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-400">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 4.3L2.6 18a1.5 1.5 0 001.3 2.2h16.2a1.5 1.5 0 001.3-2.2L13.7 4.3a1.5 1.5 0 00-2.6 0z"/></svg>
                    </span>
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white">Eliminar proyecto</h3>
                </div>
                <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">
                    Vas a eliminar <strong>{{ $del?->name }}</strong> junto con sus <strong>{{ $del?->tasks_count }}</strong>
                    {{ $del?->tasks_count === 1 ? 'tarea' : 'tareas' }} (con comentarios, archivos e historial).
                    <span class="font-medium text-red-600 dark:text-red-400">Esta acción no se puede deshacer.</span>
                    Si solo quieres sacarlo de la lista, mejor cámbialo a «Terminado».
                </p>
                <div class="mt-4">
                    <label class="label">Escribe la clave «{{ $del?->key }}» para confirmar</label>
                    <input type="text" wire:model="deleteConfirm" class="input uppercase" autocomplete="off" wire:keydown.enter="destroy">
                    @error('deleteConfirm') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" wire:click="cancelDelete" class="btn-secondary">Cancelar</button>
                    <button type="button" wire:click="destroy" class="btn-danger">Eliminar definitivamente</button>
                </div>
            </div>
        </div>
    @endif
</div>
