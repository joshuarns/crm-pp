<?php

use App\Enums\TaskStatus;
use App\Models\Client;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $notes = '';

    public string $color = '#4f46e5';

    /**
     * @return Collection<int, Client>
     */
    #[Computed]
    public function clients(): Collection
    {
        return Client::query()
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->with(['contacts' => fn ($query) => $query->where('is_primary', true)])
            ->withCount([
                'projects',
                'tasks as open_tasks_count' => fn ($query) => $query->whereIn('tasks.status', TaskStatus::openValues()),
                'tasks as overdue_tasks_count' => fn ($query) => $query->whereIn('tasks.status', TaskStatus::openValues())
                    ->whereNotNull('tasks.due_on')->whereDate('tasks.due_on', '<', today()),
            ])
            ->orderByDesc('active')
            ->orderBy('name')
            ->get();
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $client = Client::findOrFail($id);

        $this->editingId = $client->id;
        $this->name = $client->name;
        $this->email = (string) $client->email;
        $this->phone = (string) $client->phone;
        $this->notes = (string) $client->notes;
        $this->color = $client->color;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $this->authorize('clients.manage');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $data = array_map(fn ($value) => $value === '' ? null : $value, $data);

        if ($this->editingId) {
            Client::findOrFail($this->editingId)->update($data);
            session()->flash('status', 'Empresa actualizada.');
        } else {
            Client::create($data);
            session()->flash('status', 'Empresa creada.');
        }

        $this->resetForm();
    }

    public function toggle(int $id): void
    {
        $this->authorize('clients.manage');

        $client = Client::findOrFail($id);
        $client->update(['active' => ! $client->active]);
    }

    // --- Eliminar empresa (destructivo: borra sus proyectos y tareas en cascada) ---
    public ?int $deletingId = null;

    public string $deleteConfirm = '';

    public function confirmDelete(int $id): void
    {
        $this->authorize('clients.manage');

        $this->deletingId = Client::findOrFail($id)->id;
        $this->deleteConfirm = '';
        $this->resetErrorBag('deleteConfirm');
    }

    public function cancelDelete(): void
    {
        $this->reset('deletingId', 'deleteConfirm');
    }

    public function destroy(): void
    {
        $this->authorize('clients.manage');

        $client = Client::findOrFail($this->deletingId);
        $this->resetErrorBag('deleteConfirm');

        if (trim($this->deleteConfirm) !== $client->name) {
            $this->addError('deleteConfirm', 'El nombre no coincide. Escríbelo exactamente para confirmar.');

            return;
        }

        $name = $client->name;
        $client->delete(); // cascada: proyectos, tareas, comentarios e historial

        if ($this->editingId === $client->id) {
            $this->resetForm();
        }

        $this->reset('deletingId', 'deleteConfirm');
        session()->flash('status', "Empresa «{$name}» eliminada.");
    }

    private function resetForm(): void
    {
        $this->reset(['showForm', 'editingId', 'name', 'email', 'phone', 'notes']);
        $this->color = '#4f46e5';
        $this->resetErrorBag();
    }
}; ?>

<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Cartera</p>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">Empresas</h2>
            <p class="text-sm text-muted">Cada empresa agrupa sus proyectos y pendientes.</p>
        </div>
        <div class="flex items-center gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Buscar empresa…" class="input w-56">
            @can('clients.manage')
                <button wire:click="create" class="btn-primary">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                    Nueva empresa
                </button>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">{{ session('status') }}</div>
    @endif

    @if ($showForm)
        <form wire:submit="save" class="card mb-6 space-y-4 p-6">
            <h3 class="font-semibold text-slate-800 dark:text-slate-100">{{ $editingId ? 'Editar empresa' : 'Nueva empresa' }}</h3>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-6">
                <div class="sm:col-span-5">
                    <label class="label">Nombre</label>
                    <input type="text" wire:model="name" class="input" autofocus>
                    @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Color</label>
                    <input type="color" wire:model="color" class="h-10 w-full rounded border-slate-300 dark:border-slate-700">
                </div>
                <div class="sm:col-span-3">
                    <label class="label">Correo general</label>
                    <input type="email" wire:model="email" class="input">
                    @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-3">
                    <label class="label">Teléfono general</label>
                    <input type="text" wire:model="phone" class="input">
                </div>
                <div class="sm:col-span-6">
                    <label class="label">Notas</label>
                    <textarea wire:model="notes" rows="2" class="textarea"></textarea>
                    <p class="mt-1 text-xs text-muted">Contactos y enlaces (sitio, redes, manual de marca) se agregan en la ficha de la empresa.</p>
                </div>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="btn-primary">{{ $editingId ? 'Guardar' : 'Crear empresa' }}</button>
                <button type="button" wire:click="cancel" class="btn-ghost">Cancelar</button>
            </div>
        </form>
    @endif

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($this->clients as $client)
            <div wire:key="client-{{ $client->id }}" class="card flex flex-col p-5 transition hover:shadow-card-hover {{ $client->active ? '' : 'opacity-60' }}">
                <div class="flex items-start gap-3">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl text-sm font-bold text-white" style="background: {{ $client->color }}">{{ $client->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('clients.show', $client) }}" wire:navigate class="block truncate font-semibold text-slate-900 hover:text-brand-700 dark:text-slate-100 dark:hover:text-brand-300">{{ $client->name }}</a>
                        @php($primary = $client->contacts->first())
                        <p class="truncate text-xs text-muted">{{ $primary?->name ?: 'Sin contacto' }}{{ $client->email ? ' · '.$client->email : '' }}</p>
                        @unless ($client->active)
                            <span class="badge-neutral mt-1">Inactivo</span>
                        @endunless
                    </div>
                    @can('clients.manage')
                        <div class="flex shrink-0 gap-0.5">
                            <button wire:click="edit({{ $client->id }})" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800" title="Editar">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.2 5.2l3.6 3.6M4 20l4.5-1 10.3-10.3a2.5 2.5 0 00-3.5-3.5L5 15.5 4 20z"/></svg>
                            </button>
                            <button wire:click="toggle({{ $client->id }})" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800" title="{{ $client->active ? 'Desactivar' : 'Activar' }}">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $client->active ? 'M18.4 18.4A9 9 0 015.6 5.6m12.8 12.8A9 9 0 005.6 5.6m12.8 12.8L5.6 5.6' : 'M5 13l4 4L19 7' }}"/></svg>
                            </button>
                            <button wire:click="confirmDelete({{ $client->id }})" class="rounded-md p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40 dark:hover:text-red-400" title="Eliminar">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12M9 7V5a1 1 0 011-1h4a1 1 0 011 1v2m-7 0v12a1 1 0 001 1h6a1 1 0 001-1V7"/></svg>
                            </button>
                        </div>
                    @endcan
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg surface-muted py-2">
                        <p class="text-lg font-bold text-slate-900 dark:text-white">{{ $client->projects_count }}</p>
                        <p class="text-[11px] text-muted">proyectos</p>
                    </div>
                    <div class="rounded-lg surface-muted py-2">
                        <p class="text-lg font-bold text-slate-900 dark:text-white">{{ $client->open_tasks_count }}</p>
                        <p class="text-[11px] text-muted">pendientes</p>
                    </div>
                    <div class="rounded-lg surface-muted py-2">
                        <p class="text-lg font-bold {{ $client->overdue_tasks_count ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white' }}">{{ $client->overdue_tasks_count }}</p>
                        <p class="text-[11px] text-muted">vencidas</p>
                    </div>
                </div>

                <div class="mt-4 flex items-center gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                    <a href="{{ route('clients.show', $client) }}" wire:navigate class="btn-secondary btn-sm">Ver ficha</a>
                    <a href="{{ route('projects.index', ['cliente' => $client->id]) }}" wire:navigate class="btn-ghost btn-sm">Proyectos</a>
                    <a href="{{ route('tasks.index', ['cliente' => $client->id]) }}" wire:navigate class="btn-ghost btn-sm">Pendientes</a>
                </div>
            </div>
        @empty
            <div class="card col-span-full p-12 text-center">
                <p class="text-sm text-muted">{{ $search ? 'Ninguna empresa coincide con la búsqueda.' : 'Aún no hay empresas. Crea la primera con «Nueva empresa».' }}</p>
            </div>
        @endforelse
    </div>

    {{-- Modal: eliminar empresa (escribir el nombre para confirmar) --}}
    @if ($deletingId)
        @php($del = \App\Models\Client::withCount(['projects', 'tasks'])->find($deletingId))
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="cancelDelete"></div>
            <div class="relative w-full max-w-md card p-6">
                <div class="flex items-center gap-3">
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-red-50 text-red-600 dark:bg-red-950/50 dark:text-red-400">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 4.3L2.6 18a1.5 1.5 0 001.3 2.2h16.2a1.5 1.5 0 001.3-2.2L13.7 4.3a1.5 1.5 0 00-2.6 0z"/></svg>
                    </span>
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white">Eliminar empresa</h3>
                </div>
                <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">
                    Vas a eliminar <strong>{{ $del?->name }}</strong> junto con sus
                    <strong>{{ $del?->projects_count }}</strong> proyectos y <strong>{{ $del?->tasks_count }}</strong> tareas
                    (con sus comentarios e historial).
                    <span class="font-medium text-red-600 dark:text-red-400">Esta acción no se puede deshacer.</span>
                    Si solo quieres ocultarla, mejor desactívala.
                </p>
                <div class="mt-4">
                    <label class="label">Escribe «{{ $del?->name }}» para confirmar</label>
                    <input type="text" wire:model="deleteConfirm" class="input" autocomplete="off" wire:keydown.enter="destroy">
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
