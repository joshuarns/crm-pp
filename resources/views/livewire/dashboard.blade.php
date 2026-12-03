<?php

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /**
     * @return array<int, array{label: string, value: int, tone: string, url: string}>
     */
    #[Computed]
    public function kpis(): array
    {
        return [
            ['label' => 'Tareas abiertas', 'value' => Task::open()->count(), 'tone' => 'text-slate-900 dark:text-white', 'url' => route('tasks.index')],
            ['label' => 'Vencidas', 'value' => Task::overdue()->count(), 'tone' => 'text-red-600 dark:text-red-400', 'url' => route('tasks.index', ['vencidas' => 1])],
            ['label' => 'Mías abiertas', 'value' => Task::open()->where('assignee_id', auth()->id())->count(), 'tone' => 'text-brand-700 dark:text-brand-300', 'url' => route('tasks.index', ['asignado' => 'yo'])],
            ['label' => 'Hechas esta semana', 'value' => Task::where('status', TaskStatus::Done)->where('completed_at', '>=', now()->startOfWeek())->count(), 'tone' => 'text-emerald-600 dark:text-emerald-400', 'url' => route('tasks.index', ['estado' => 'done'])],
        ];
    }

    /**
     * Mis tareas abiertas, las más urgentes primero.
     *
     * @return Collection<int, Task>
     */
    #[Computed]
    public function myTasks(): Collection
    {
        return Task::open()
            ->where('assignee_id', auth()->id())
            ->with('project.client')
            ->orderByRaw('CASE WHEN due_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_on')
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->limit(8)
            ->get();
    }

    /**
     * Proyectos activos con su avance y pendientes.
     *
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return Project::where('status', ProjectStatus::Active)
            ->with('client')
            ->withCount([
                'tasks',
                'tasks as done_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done),
                'tasks as open_tasks_count' => fn ($query) => $query->open(),
                'tasks as overdue_tasks_count' => fn ($query) => $query->overdue(),
            ])
            ->orderByDesc('overdue_tasks_count')
            ->orderByDesc('open_tasks_count')
            ->get();
    }

    /**
     * Tareas vencidas de todo el equipo.
     *
     * @return Collection<int, Task>
     */
    #[Computed]
    public function overdue(): Collection
    {
        return Task::overdue()->with(['project.client', 'assignee'])->orderBy('due_on')->limit(6)->get();
    }
}; ?>

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6">
        <p class="eyebrow">{{ now()->translatedFormat('l j \d\e F') }}</p>
        <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">Hola, {{ Str::before(auth()->user()->name, ' ') }}</h2>
        <p class="text-sm text-muted">Así van los proyectos de tu equipo.</p>
    </div>

    {{-- Guía rápida: cómo se trabaja en el sistema (se puede ocultar) --}}
    @can('projects.manage')
        @php($steps = [
            ['Tipos de proyecto', 'Define cada servicio y sus etapas (ej. Página web: cotización → diseño → entrega).', route('settings.project-types'), \App\Models\ProjectTemplate::exists()],
            ['Empresa', 'Da de alta al cliente con sus contactos.', route('clients.index'), \App\Models\Client::exists()],
            ['Proyecto', 'En la ficha de la empresa, «Nuevo proyecto» y elige el tipo: las etapas se cargan solas.', route('projects.index'), \App\Models\Project::whereNotNull('project_template_id')->exists()],
            ['Asigna', 'En el proyecto, pon responsable a cada etapa. Le llega un aviso.', route('projects.index'), \App\Models\Task::whereNotNull('assignee_id')->exists()],
            ['Palomita', 'Al terminar una etapa, márcala: avanza la barra y se avisa a quien sigue.', route('projects.index'), \App\Models\Task::where('status', TaskStatus::Done)->exists()],
        ])
        <div x-data="{ hidden: localStorage.getItem('guide-hidden') === '1' }" x-show="!hidden" x-cloak class="card mb-6 p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-slate-900 dark:text-white">Cómo funciona</h3>
                    <p class="text-sm text-muted">Cinco pasos, de la empresa a la etapa terminada.</p>
                </div>
                <button @click="hidden = true; localStorage.setItem('guide-hidden', '1')" class="btn-ghost btn-sm">Ocultar</button>
            </div>
            <ol class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                @foreach ($steps as [$title, $text, $url, $done])
                    <li>
                        <a href="{{ $url }}" wire:navigate class="flex h-full gap-3 rounded-xl border p-3 transition hover:border-brand-400 {{ $done ? 'border-emerald-200 bg-emerald-50/50 dark:border-emerald-900 dark:bg-emerald-950/20' : 'border-slate-200 dark:border-slate-700' }}">
                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-xs font-bold {{ $done ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' }}">
                                @if ($done) ✓ @else {{ $loop->iteration }} @endif
                            </span>
                            <span>
                                <span class="block text-sm font-semibold text-slate-900 dark:text-white">{{ $title }}</span>
                                <span class="mt-0.5 block text-xs text-muted">{{ $text }}</span>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ol>
        </div>
    @endcan

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ($this->kpis as $kpi)
            <a href="{{ $kpi['url'] }}" wire:navigate class="card card-pad transition hover:shadow-card-hover">
                <p class="text-3xl font-bold leading-none {{ $kpi['tone'] }}">{{ number_format($kpi['value']) }}</p>
                <p class="mt-2 text-sm font-medium text-muted">{{ $kpi['label'] }}</p>
            </a>
        @endforeach
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
        {{-- Mis tareas --}}
        <section class="card lg:col-span-3">
            <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                <h3 class="font-semibold text-slate-800 dark:text-slate-100">Mis próximas tareas</h3>
                <a href="{{ route('tasks.index', ['asignado' => 'yo']) }}" wire:navigate class="text-sm font-medium text-brand-600 hover:text-brand-800 dark:text-brand-400">Ver todas</a>
            </header>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($this->myTasks as $task)
                    <li wire:key="mine-{{ $task->id }}">
                        <a href="{{ route('tasks.show', $task) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                            <span class="h-8 w-1 shrink-0 rounded-full" style="background: {{ $task->project->color }}"></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ $task->title }}</p>
                                <p class="truncate text-xs text-muted">{{ $task->key() }} · {{ $task->project->client->name }} · {{ $task->project->name }}</p>
                            </div>
                            <span class="{{ $task->status->badge() }}">{{ $task->status->label() }}</span>
                            @if ($task->due_on)
                                <span class="w-16 text-right text-xs font-medium {{ $task->isOverdue() ? 'text-red-600 dark:text-red-400' : ($task->due_on->isToday() ? 'text-amber-600 dark:text-amber-400' : 'text-muted') }}">
                                    {{ $task->due_on->isToday() ? 'Hoy' : $task->due_on->translatedFormat('d M') }}
                                </span>
                            @else
                                <span class="w-16"></span>
                            @endif
                        </a>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-muted">No tienes tareas abiertas asignadas. 🎉</li>
                @endforelse
            </ul>
        </section>

        {{-- Vencidas del equipo --}}
        <section class="card lg:col-span-2">
            <header class="flex items-center justify-between border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                <h3 class="font-semibold text-slate-800 dark:text-slate-100">Vencidas del equipo</h3>
                <a href="{{ route('tasks.index', ['vencidas' => 1]) }}" wire:navigate class="text-sm font-medium text-brand-600 hover:text-brand-800 dark:text-brand-400">Ver todas</a>
            </header>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($this->overdue as $task)
                    <li wire:key="overdue-{{ $task->id }}">
                        <a href="{{ route('tasks.show', $task) }}" wire:navigate class="block px-5 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                            <p class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ $task->title }}</p>
                            <p class="mt-0.5 flex items-center gap-2 text-xs text-muted">
                                <span class="font-semibold text-red-600 dark:text-red-400">{{ $task->due_on->diffForHumans(today(), true) }} tarde</span>
                                · {{ $task->project->client->name }} · {{ $task->assignee?->name ?? 'Sin asignar' }}
                            </p>
                        </a>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-muted">Nada vencido. ¡Bien!</li>
                @endforelse
            </ul>
        </section>
    </div>

    {{-- Proyectos activos --}}
    <section class="mt-6">
        <div class="mb-3 flex items-center justify-between">
            <h3 class="font-semibold text-slate-800 dark:text-slate-100">Proyectos activos</h3>
            <a href="{{ route('projects.index') }}" wire:navigate class="text-sm font-medium text-brand-600 hover:text-brand-800 dark:text-brand-400">Todos los proyectos</a>
        </div>
        <div class="card overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <thead class="surface-muted">
                    <tr class="text-left text-xs font-medium uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <th class="px-5 py-3">Proyecto</th>
                        <th class="px-5 py-3">Empresa</th>
                        <th class="px-5 py-3">Avance</th>
                        <th class="px-5 py-3 text-right">Pendientes</th>
                        <th class="px-5 py-3 text-right">Vencidas</th>
                        <th class="px-5 py-3 text-right">Entrega</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($this->projects as $project)
                        <tr wire:key="project-{{ $project->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                            <td class="px-5 py-3">
                                <a href="{{ route('projects.show', $project) }}" wire:navigate class="flex items-center gap-2 font-medium text-slate-900 hover:text-brand-700 dark:text-slate-100 dark:hover:text-brand-300">
                                    <span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $project->color }}"></span>
                                    {{ $project->name }}
                                    <span class="text-xs font-semibold text-muted">{{ $project->key }}</span>
                                </a>
                            </td>
                            <td class="px-5 py-3 text-slate-700 dark:text-slate-300">{{ $project->client->name }}</td>
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-2">
                                    <div class="h-1.5 w-28 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ $project->progress() }}%"></div>
                                    </div>
                                    <span class="text-xs text-muted">{{ $project->progress() }}%</span>
                                </div>
                            </td>
                            <td class="px-5 py-3 text-right font-semibold text-slate-800 dark:text-slate-200">{{ $project->open_tasks_count }}</td>
                            <td class="px-5 py-3 text-right font-semibold {{ $project->overdue_tasks_count ? 'text-red-600 dark:text-red-400' : 'text-muted' }}">{{ $project->overdue_tasks_count }}</td>
                            <td class="px-5 py-3 text-right text-muted">{{ $project->due_on?->translatedFormat('d M Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-10 text-center text-muted">Aún no hay proyectos activos. <a href="{{ route('projects.index') }}" wire:navigate class="font-medium text-brand-600 hover:underline">Crea el primero</a>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
