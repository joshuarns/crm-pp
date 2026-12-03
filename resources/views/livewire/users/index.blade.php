<?php

use App\Enums\TaskStatus;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Spatie\Permission\Models\Role;

new #[Layout('layouts.app')] class extends Component
{
    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = '';

    public bool $showForm = false;

    /**
     * Equipo con su carga de trabajo: abiertas, vencidas y terminadas en 30 días.
     */
    #[Computed]
    public function users()
    {
        return User::with(['roles', 'assignedTasks' => fn ($query) => $query->open()->with('project')
            ->orderByRaw('CASE WHEN due_on IS NULL THEN 1 ELSE 0 END')->orderBy('due_on')])
            ->withCount([
                'assignedTasks as open_count' => fn ($query) => $query->open(),
                'assignedTasks as overdue_count' => fn ($query) => $query->overdue(),
                'assignedTasks as done_recent_count' => fn ($query) => $query->where('status', TaskStatus::Done)->where('completed_at', '>=', now()->subDays(30)),
            ])
            ->orderByDesc('active')
            ->orderBy('name')
            ->get();
    }

    /**
     * Qué puede hacer cada rol, en palabras simples.
     *
     * @return array<string, string>
     */
    public function roleHelp(): array
    {
        return [
            'administrador' => 'Todo, incluido dar de alta colaboradores y la marca',
            'coordinador' => 'Empresas, proyectos, tipos de proyecto y asignar tareas',
            'colaborador' => 'Ver y trabajar sus tareas',
        ];
    }

    #[Computed]
    public function roles()
    {
        return Role::orderBy('name')->pluck('name');
    }

    public function startCreate(): void
    {
        $this->authorize('users.manage');

        $this->reset(['editingId', 'name', 'email', 'password', 'role']);
        $this->resetErrorBag();
        $this->role = 'colaborador';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorize('users.manage');

        $this->resetErrorBag();
        $user = User::findOrFail($id);
        $this->showForm = true;
        $this->editingId = $id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->role = $user->roles->first()?->name ?? '';
    }

    public function cancel(): void
    {
        $this->reset(['editingId', 'name', 'email', 'password', 'role', 'showForm']);
    }

    public function save(): void
    {
        $this->authorize('users.manage');

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'role' => ['required', Rule::in($this->roles()->all())],
            // La contraseña es obligatoria al crear; opcional al editar (§3.1).
            'password' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:8'],
        ]);

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);
            $user->update(['name' => $validated['name'], 'email' => $validated['email']]);
            if ($validated['password']) {
                $user->update(['password' => Hash::make($validated['password'])]);
            }
        } else {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'active' => true,
            ]);
        }

        $user->syncRoles([$validated['role']]);

        $this->cancel();
        unset($this->users);
        $this->dispatch('toast', message: "{$user->name} guardado.");
    }

    /**
     * Activa o desactiva un usuario sin borrar su historial (§2).
     * No permite desactivarse a uno mismo.
     */
    public function toggle(int $id): void
    {
        $this->authorize('users.manage');

        if ($id === Auth::id()) {
            $this->dispatch('toast', message: 'No puedes desactivar tu propia cuenta.');

            return;
        }

        $user = User::findOrFail($id);
        $user->update(['active' => ! $user->active]);
        unset($this->users);
        $this->dispatch('toast', message: $user->active ? "{$user->name} activado." : "{$user->name} desactivado: ya no puede entrar.");
    }
}; ?>

<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Equipo</p>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">Colaboradores</h2>
            <p class="text-sm text-muted">Quién está en el equipo y cuánto trabajo tiene cada uno.</p>
        </div>
        @can('users.manage')
            <button wire:click="startCreate" class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Nuevo colaborador
            </button>
        @endcan
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($this->users as $user)
            <div wire:key="user-{{ $user->id }}" class="card flex flex-col p-5 {{ $user->active ? '' : 'opacity-60' }}">
                <div class="flex items-start gap-3">
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-600 text-sm font-semibold text-white">{{ $user->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-slate-900 dark:text-white">{{ $user->name }}</p>
                        <p class="truncate text-xs text-muted">{{ $user->email }}</p>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <span class="badge-brand">{{ ucfirst($user->roles->first()?->name ?? 'Sin rol') }}</span>
                            @unless ($user->active)
                                <span class="badge-neutral">Inactivo</span>
                            @endunless
                        </div>
                    </div>
                    @can('users.manage')
                        <div x-data="{ open: false }" class="relative">
                            <button @click="open = !open" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800" aria-label="Opciones de {{ $user->name }}">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>
                            </button>
                            <div x-show="open" @click.outside="open = false" x-transition x-cloak
                                 class="absolute right-0 z-10 mt-1 w-40 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900">
                                <button wire:click="edit({{ $user->id }})" @click="open = false" class="block w-full px-3 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800">Editar</button>
                                @if ($user->id !== auth()->id())
                                    <button wire:click="toggle({{ $user->id }})" @click="open = false" class="block w-full px-3 py-2 text-left hover:bg-slate-50 dark:hover:bg-slate-800">{{ $user->active ? 'Desactivar' : 'Activar' }}</button>
                                @endif
                            </div>
                        </div>
                    @endcan
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg bg-slate-50 py-2 dark:bg-slate-800/60">
                        <p class="text-lg font-bold text-slate-900 dark:text-white">{{ $user->open_count }}</p>
                        <p class="text-[11px] text-muted">Pendientes</p>
                    </div>
                    <div class="rounded-lg py-2 {{ $user->overdue_count ? 'bg-red-50 dark:bg-red-950/40' : 'bg-slate-50 dark:bg-slate-800/60' }}">
                        <p class="text-lg font-bold {{ $user->overdue_count ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white' }}">{{ $user->overdue_count }}</p>
                        <p class="text-[11px] text-muted">Vencidas</p>
                    </div>
                    <div class="rounded-lg bg-slate-50 py-2 dark:bg-slate-800/60">
                        <p class="text-lg font-bold text-emerald-600 dark:text-emerald-400">{{ $user->done_recent_count }}</p>
                        <p class="text-[11px] text-muted">Hechas (30 d)</p>
                    </div>
                </div>

                <div class="mt-4 flex-1">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Trabajando en</p>
                    <ul class="mt-2 space-y-1.5">
                        @forelse ($user->assignedTasks->take(3) as $task)
                            <li>
                                <a href="{{ route('tasks.show', $task) }}" wire:navigate class="flex items-center gap-2 text-sm hover:text-brand-700 dark:hover:text-brand-300">
                                    <span class="h-2 w-2 shrink-0 rounded-sm" style="background: {{ $task->project->color }}"></span>
                                    <span class="truncate text-slate-700 dark:text-slate-300">{{ $task->title }}</span>
                                    @if ($task->due_on)
                                        <span class="ml-auto shrink-0 text-xs {{ $task->isOverdue() ? 'font-semibold text-red-600' : 'text-muted' }}">{{ $task->due_on->translatedFormat('d M') }}</span>
                                    @endif
                                </a>
                            </li>
                        @empty
                            <li class="text-sm text-muted">Sin tareas pendientes.</li>
                        @endforelse
                    </ul>
                </div>

                @if ($user->open_count)
                    <a href="{{ route('tasks.index', ['asignado' => $user->id]) }}" wire:navigate class="btn-secondary btn-sm mt-4 justify-center">
                        Ver sus {{ $user->open_count }} {{ $user->open_count === 1 ? 'tarea' : 'tareas' }}
                    </a>
                @endif
            </div>
        @endforeach
    </div>

    {{-- Alta / edición --}}
    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="cancel"></div>
            <form wire:submit="save" class="card relative w-full max-w-lg space-y-4 p-6">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white">{{ $editingId ? 'Editar colaborador' : 'Nuevo colaborador' }}</h3>
                <div>
                    <label class="label">Nombre</label>
                    <input type="text" wire:model="name" class="input" autofocus>
                    @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">Correo (con el que entra al sistema)</label>
                    <input type="email" wire:model="email" class="input">
                    @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">¿Qué puede hacer?</label>
                    <div class="mt-1 space-y-2">
                        @foreach ($this->roleHelp() as $value => $help)
                            <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 {{ $role === $value ? 'border-brand-500 bg-brand-50 dark:bg-brand-950/30' : 'border-slate-200 dark:border-slate-700' }}">
                                <input type="radio" wire:model.live="role" value="{{ $value }}" class="mt-0.5 text-brand-600 focus:ring-brand-500">
                                <span>
                                    <span class="block text-sm font-semibold text-slate-900 dark:text-white">{{ ucfirst($value) }}</span>
                                    <span class="block text-xs text-muted">{{ $help }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('role') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label">{{ $editingId ? 'Nueva contraseña (déjala vacía para no cambiarla)' : 'Contraseña inicial' }}</label>
                    <input type="password" wire:model="password" class="input" autocomplete="new-password">
                    @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    @unless ($editingId)
                        <p class="mt-1 text-xs text-muted">Mínimo 8 caracteres. Compártela con la persona y pídele que la cambie en su perfil.</p>
                    @endunless
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="cancel" class="btn-ghost">Cancelar</button>
                    <button type="submit" class="btn-primary">{{ $editingId ? 'Guardar' : 'Crear colaborador' }}</button>
                </div>
            </form>
        </div>
    @endif
</div>
