<?php

use App\Models\ProjectTemplate;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    public string $color = '#4f46e5';

    /** @var list<array<string, mixed>> Etapas en orden (título y días desde el inicio). */
    public array $stages = [];

    public string $newStage = '';

    /**
     * @return Collection<int, ProjectTemplate>
     */
    #[Computed]
    public function types(): Collection
    {
        return ProjectTemplate::withCount('projects')->orderBy('position')->orderBy('name')->get();
    }

    public function create(): void
    {
        $this->authorize('projects.manage');

        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorize('projects.manage');

        $type = ProjectTemplate::findOrFail($id);

        $this->resetForm();
        $this->editingId = $type->id;
        $this->name = $type->name;
        $this->description = (string) $type->description;
        $this->color = $type->color;
        $this->stages = array_map(fn (array $item) => [
            ...$item,
            'title' => (string) ($item['title'] ?? ''),
            'due_offset' => isset($item['due_offset']) ? (string) $item['due_offset'] : '',
        ], $type->tasks ?? []);
        $this->showForm = true;
    }

    /**
     * Agrega una o varias etapas. Acepta texto pegado como
     * «Cotización → aprobación → diseño» o una etapa por línea.
     */
    public function addStage(): void
    {
        $titles = collect(preg_split('/\s*(?:→|->|\r?\n)\s*/u', $this->newStage))
            ->map(fn (string $title) => trim($title, " \t.·"))
            ->filter()
            ->map(fn (string $title) => mb_strtoupper(mb_substr($title, 0, 1)).mb_substr($title, 1));

        foreach ($titles as $title) {
            $this->stages[] = ['title' => mb_substr($title, 0, 255), 'due_offset' => ''];
        }

        $this->newStage = '';
    }

    public function removeStage(int $index): void
    {
        unset($this->stages[$index]);
        $this->stages = array_values($this->stages);
    }

    public function moveStage(int $index, int $direction): void
    {
        $target = $index + ($direction < 0 ? -1 : 1);

        if (isset($this->stages[$index], $this->stages[$target])) {
            [$this->stages[$index], $this->stages[$target]] = [$this->stages[$target], $this->stages[$index]];
        }
    }

    public function save(): void
    {
        $this->authorize('projects.manage');

        if (trim($this->newStage) !== '') {
            $this->addStage();
        }

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'stages' => ['required', 'array', 'min:1', 'max:100'],
            'stages.*.title' => ['required', 'string', 'max:255'],
            'stages.*.due_offset' => ['nullable', 'integer', 'between:-3650,3650'],
        ], [
            'stages.required' => 'Agrega al menos una etapa.',
            'stages.min' => 'Agrega al menos una etapa.',
            'stages.*.title.required' => 'Cada etapa necesita un nombre.',
            'stages.*.due_offset.integer' => 'Los días deben ser un número entero.',
        ], ['name' => 'nombre']);

        $tasks = array_map(fn (array $stage) => [
            'title' => trim((string) $stage['title']),
            'description' => $stage['description'] ?? null,
            'type' => $stage['type'] ?? 'task',
            'priority' => $stage['priority'] ?? 'medium',
            'due_offset' => ($stage['due_offset'] ?? '') === '' || $stage['due_offset'] === null ? null : (int) $stage['due_offset'],
            'subtasks' => array_values($stage['subtasks'] ?? []),
        ], $this->stages);

        $data = [
            'name' => trim($this->name),
            'description' => trim($this->description) ?: null,
            'color' => $this->color,
            'tasks' => $tasks,
        ];

        if ($this->editingId) {
            ProjectTemplate::findOrFail($this->editingId)->update($data);
        } else {
            ProjectTemplate::create([...$data, 'position' => (int) ProjectTemplate::max('position') + 1, 'created_by' => auth()->id()]);
        }

        $this->dispatch('toast', message: "Tipo «{$data['name']}» guardado.");
        $this->resetForm();
        unset($this->types);
    }

    public function moveType(int $id, int $direction): void
    {
        $this->authorize('projects.manage');

        $ids = $this->types->pluck('id')->all();
        $index = array_search($id, $ids, true);
        $target = $index === false ? false : $index + ($direction < 0 ? -1 : 1);

        if ($index === false || ! isset($ids[$target])) {
            return;
        }

        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];

        foreach ($ids as $position => $typeId) {
            ProjectTemplate::whereKey($typeId)->update(['position' => $position + 1]);
        }

        unset($this->types);
    }

    public function delete(int $id): void
    {
        $this->authorize('projects.manage');

        $type = ProjectTemplate::findOrFail($id);
        $type->delete();

        if ($this->editingId === $id) {
            $this->resetForm();
        }

        unset($this->types);
        $this->dispatch('toast', message: "Tipo «{$type->name}» eliminado.");
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['showForm', 'editingId', 'name', 'description', 'color', 'stages', 'newStage']);
        $this->resetErrorBag();
    }
}; ?>

<div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Ajustes</p>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">Tipos de proyecto</h2>
            <p class="text-sm text-muted">Define cada tipo de servicio y sus etapas. Al crear un proyecto de ese tipo, las etapas se precargan como tareas.</p>
        </div>
        @unless ($showForm)
            <button wire:click="create" class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Nuevo tipo
            </button>
        @endunless
    </div>

    @if ($showForm)
        <form wire:submit="save" class="card mb-6 space-y-5 p-6">
            <h3 class="font-semibold text-slate-800 dark:text-slate-100">{{ $editingId ? 'Editar tipo de proyecto' : 'Nuevo tipo de proyecto' }}</h3>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-6">
                <div class="sm:col-span-5">
                    <label class="label">Tipo de proyecto</label>
                    <input type="text" wire:model="name" class="input" placeholder="Ej. Página web">
                    @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Color</label>
                    <input type="color" wire:model="color" class="h-10 w-full rounded border-slate-300 dark:border-slate-700">
                </div>
                <div class="sm:col-span-6">
                    <label class="label">Cuándo usarlo</label>
                    <textarea wire:model="description" rows="2" class="textarea" placeholder="Ej. Sitio nuevo o rediseño"></textarea>
                </div>
            </div>

            <div>
                <label class="label">Etapas que se precargan</label>
                @if ($stages)
                    <ol class="mt-1 divide-y divide-slate-100 rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-700">
                        @foreach ($stages as $i => $stage)
                            <li wire:key="stage-{{ $i }}-{{ md5($stage['title'] ?? '') }}" class="flex items-center gap-2 px-3 py-2">
                                <span class="w-6 shrink-0 text-right text-xs font-semibold text-muted">{{ $i + 1 }}.</span>
                                <input type="text" wire:model="stages.{{ $i }}.title" class="input flex-1 py-1.5" aria-label="Nombre de la etapa {{ $i + 1 }}">
                                <label class="flex shrink-0 items-center gap-1 text-xs text-muted" title="Días desde el inicio del proyecto para su fecha límite (opcional)">
                                    Día
                                    <input type="number" wire:model="stages.{{ $i }}.due_offset" class="input w-20 py-1.5" placeholder="—" aria-label="Días desde el inicio, etapa {{ $i + 1 }}">
                                </label>
                                @if (! empty($stage['subtasks']))
                                    <span class="badge-neutral shrink-0" title="{{ implode(', ', $stage['subtasks']) }}">{{ count($stage['subtasks']) }} subtareas</span>
                                @endif
                                <div class="flex shrink-0 items-center">
                                    <button type="button" wire:click="moveStage({{ $i }}, -1)" @disabled($i === 0) class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-30 dark:hover:bg-slate-800" title="Subir">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>
                                    </button>
                                    <button type="button" wire:click="moveStage({{ $i }}, 1)" @disabled($i === count($stages) - 1) class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-30 dark:hover:bg-slate-800" title="Bajar">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <button type="button" wire:click="removeStage({{ $i }})" class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40" title="Quitar etapa">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </div>
                            </li>
                            @error("stages.$i.title") <li class="px-3 pb-2 text-xs text-red-600">{{ $message }}</li> @enderror
                            @error("stages.$i.due_offset") <li class="px-3 pb-2 text-xs text-red-600">{{ $message }}</li> @enderror
                        @endforeach
                    </ol>
                @endif

                <div class="mt-2 flex gap-2">
                    <input type="text" wire:model="newStage" wire:keydown.enter.prevent="addStage" class="input flex-1"
                           placeholder="Nueva etapa… (o pega «Cotización → aprobación → diseño»)">
                    <button type="button" wire:click="addStage" class="btn-secondary">Agregar</button>
                </div>
                @error('stages') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                <p class="mt-1 text-xs text-muted">«Día» es opcional: la fecha límite de la etapa será el inicio del proyecto más esos días.</p>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="btn-primary">Guardar</button>
                <button type="button" wire:click="cancel" class="btn-ghost">Cancelar</button>
            </div>
        </form>
    @endif

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead class="surface-muted">
                <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    <th class="px-4 py-3">Tipo de proyecto</th>
                    <th class="px-4 py-3">Cuándo usarlo</th>
                    <th class="px-4 py-3">Etapas que se precargan</th>
                    <th class="w-32 px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($this->types as $type)
                    <tr wire:key="type-{{ $type->id }}" class="align-top">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <span class="h-2.5 w-2.5 shrink-0 rounded-sm" style="background: {{ $type->color }}"></span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100">{{ $type->name }}</span>
                            </div>
                            <p class="mt-0.5 pl-4 text-xs text-muted">{{ $type->projects_count }} {{ $type->projects_count === 1 ? 'proyecto' : 'proyectos' }}</p>
                        </td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-400">{{ $type->description ?: '—' }}</td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ implode(' → ', $type->stageTitles()) }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-0.5">
                                <button wire:click="moveType({{ $type->id }}, -1)" @disabled($loop->first) class="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-30 dark:hover:bg-slate-800" title="Subir">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>
                                </button>
                                <button wire:click="moveType({{ $type->id }}, 1)" @disabled($loop->last) class="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-30 dark:hover:bg-slate-800" title="Bajar">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <button wire:click="edit({{ $type->id }})" class="rounded p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800" title="Editar">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.2 5.2l3.6 3.6M4 20l4.5-1 10.3-10.3a2.5 2.5 0 00-3.5-3.5L5 15.5 4 20z"/></svg>
                                </button>
                                <button wire:click="delete({{ $type->id }})" wire:confirm="¿Eliminar el tipo «{{ $type->name }}»? Los proyectos que ya lo usan conservan sus tareas."
                                        class="rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40" title="Eliminar">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2m-8 0l1 12a1 1 0 001 1h6a1 1 0 001-1l1-12"/></svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-12 text-center text-muted">Aún no hay tipos de proyecto. Crea el primero con «Nuevo tipo».</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
