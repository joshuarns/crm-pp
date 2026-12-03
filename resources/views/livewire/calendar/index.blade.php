<?php

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    /** Mes visible, en formato AAAA-MM (vacío = mes actual). */
    #[Url(as: 'mes', except: '')]
    public string $month = '';

    #[Url(as: 'cliente', except: '')]
    public string $client = '';

    #[Url(as: 'proyecto', except: '')]
    public string $project = '';

    #[Url(as: 'asignado', except: '')]
    public string $assignee = '';

    #[Url(as: 'ocultar-hechas', except: false)]
    public bool $hideDone = false;

    public function updatedClient(): void
    {
        $this->project = '';
    }

    public function firstOfMonth(): Carbon
    {
        if (preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            return Carbon::createFromFormat('!Y-m', $this->month)->startOfMonth();
        }

        return today()->startOfMonth();
    }

    public function previousMonth(): void
    {
        $this->month = $this->firstOfMonth()->subMonth()->format('Y-m');
    }

    public function nextMonth(): void
    {
        $this->month = $this->firstOfMonth()->addMonth()->format('Y-m');
    }

    public function thisMonth(): void
    {
        $this->month = '';
    }

    /**
     * Días visibles: semanas completas (lunes a domingo) que cubren el mes.
     *
     * @return array<int, Carbon>
     */
    #[Computed]
    public function days(): array
    {
        $first = $this->firstOfMonth();
        $start = $first->copy()->startOfWeek(Carbon::MONDAY);
        $end = $first->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        $days = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $days[] = $day->copy();
        }

        return $days;
    }

    /**
     * Tareas con fecha límite dentro de los días visibles, agrupadas por fecha (AAAA-MM-DD).
     *
     * @return \Illuminate\Support\Collection<string, Collection<int, Task>>
     */
    #[Computed]
    public function tasksByDay(): \Illuminate\Support\Collection
    {
        $days = $this->days;

        return Task::query()
            ->with(['project', 'assignee'])
            ->whereBetween('due_on', [$days[0]->toDateString(), end($days)->toDateString()])
            ->when($this->client !== '', fn ($query) => $query->whereHas('project', fn ($q) => $q->where('client_id', $this->client)))
            ->when($this->project !== '', fn ($query) => $query->where('project_id', $this->project))
            ->when($this->assignee === 'yo', fn ($query) => $query->where('assignee_id', auth()->id()))
            ->when($this->assignee === 'nadie', fn ($query) => $query->whereNull('assignee_id'))
            ->when(ctype_digit($this->assignee), fn ($query) => $query->where('assignee_id', (int) $this->assignee))
            ->when($this->hideDone, fn ($query) => $query->open())
            ->orderByRaw('case when status = ? then 1 else 0 end', [TaskStatus::Done->value])
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Task $task) => $task->due_on->toDateString());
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
        return Project::query()
            ->when($this->client !== '', fn ($query) => $query->where('client_id', $this->client))
            ->orderBy('name')
            ->get();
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
     * Cambia la fecha límite al soltar una tarea en otro día.
     */
    public function moveTask(int $taskId, string $date): void
    {
        $this->authorize('tasks.manage');

        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1, 422);

        $task = Task::findOrFail($taskId);
        $newDate = Carbon::createFromFormat('!Y-m-d', $date);

        if (! $task->due_on?->isSameDay($newDate)) {
            $task->update(['due_on' => $newDate]);
            $this->dispatch('toast', message: "{$task->key()} ahora vence el {$newDate->translatedFormat('j \\d\\e F')}.");
        }

        unset($this->tasksByDay);
    }

    #[On('task-created')]
    public function refreshTasks(): void
    {
        unset($this->tasksByDay);
    }
}; ?>

@php
    $first = $this->firstOfMonth();
    $byDay = $this->tasksByDay;
    $monthTasks = $byDay->flatten(1)->filter(fn ($task) => $task->due_on->isSameMonth($first));
    $canManage = auth()->user()->can('tasks.manage');
@endphp

<div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Planeación</p>
            <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">Calendario</h2>
            <p class="text-sm text-muted">
                {{ $monthTasks->count() }} {{ $monthTasks->count() === 1 ? 'tarea vence' : 'tareas vencen' }} este mes
                @php($overdue = $monthTasks->filter->isOverdue()->count())
                @if ($overdue)
                    · <span class="font-semibold text-red-600 dark:text-red-400">{{ $overdue }} {{ $overdue === 1 ? 'vencida' : 'vencidas' }}</span>
                @endif
            </p>
        </div>
        <div class="flex items-center gap-2">
            <button wire:click="previousMonth" class="btn-secondary btn-sm px-2" title="Mes anterior" aria-label="Mes anterior">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </button>
            <p class="w-40 text-center text-base font-semibold capitalize text-slate-900 dark:text-white">{{ $first->translatedFormat('F Y') }}</p>
            <button wire:click="nextMonth" class="btn-secondary btn-sm px-2" title="Mes siguiente" aria-label="Mes siguiente">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
            @unless ($first->isSameMonth(today()))
                <button wire:click="thisMonth" class="btn-ghost btn-sm">Hoy</button>
            @endunless
        </div>
    </div>

    <div class="card mb-4 flex flex-wrap items-center gap-2 p-3">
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
            @foreach ($this->users as $userOption)
                <option value="{{ $userOption->id }}">{{ $userOption->name }}</option>
            @endforeach
        </select>
        <label class="inline-flex items-center gap-2 px-2 text-sm text-slate-700 dark:text-slate-300">
            <input type="checkbox" wire:model.live="hideDone" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
            Ocultar hechas
        </label>
        @if ($canManage)
            <span class="ml-auto hidden text-xs text-muted md:inline">Arrastra una tarea a otro día para cambiar su fecha límite.</span>
        @endif
    </div>

    <div class="card overflow-x-auto">
        <div class="min-w-[56rem]"
             x-data="{
                dragging: null,
                target: null,
                start(event, id) {
                    this.dragging = id;
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', id);
                },
                end() { this.dragging = null; this.target = null; },
                drop(date) {
                    if (this.dragging !== null) { $wire.moveTask(Number(this.dragging), date); }
                    this.end();
                },
             }">
            <div class="grid grid-cols-7 border-b border-slate-200 text-center text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:border-slate-800 dark:text-slate-400">
                @foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $weekday)
                    <div class="py-2">{{ $weekday }}</div>
                @endforeach
            </div>

            <div class="grid grid-cols-7">
                @foreach ($this->days as $day)
                    @php($date = $day->toDateString())
                    @php($dayTasks = $byDay->get($date, collect()))
                    @php($inMonth = $day->isSameMonth($first))
                    <div wire:key="day-{{ $date }}"
                         data-date="{{ $date }}"
                         @if ($canManage)
                             @dragover.prevent="target = '{{ $date }}'"
                             @dragleave="if (target === '{{ $date }}') target = null"
                             @drop.prevent="drop('{{ $date }}')"
                         @endif
                         :class="target === '{{ $date }}' ? 'bg-brand-50 dark:bg-brand-500/10' : ''"
                         class="group min-h-[8.5rem] border-b border-r border-slate-100 p-1.5 transition dark:border-slate-800 {{ $inMonth ? '' : 'bg-slate-50/70 dark:bg-slate-900/40' }} {{ $day->isWeekend() && $inMonth ? 'bg-slate-50/40 dark:bg-slate-900/20' : '' }}">
                        <div class="mb-1 flex items-center justify-between px-0.5">
                            <span class="grid h-6 min-w-6 place-items-center rounded-full px-1 text-xs font-semibold
                                {{ $day->isToday() ? 'bg-brand-600 text-white' : ($inMonth ? 'text-slate-700 dark:text-slate-200' : 'text-slate-400 dark:text-slate-600') }}">
                                {{ $day->day }}
                            </span>
                            @if ($canManage)
                                <button type="button" wire:click="$dispatch('open-task-create', { dueOn: '{{ $date }}' })"
                                        class="rounded p-0.5 text-slate-400 opacity-0 transition hover:bg-slate-100 hover:text-slate-700 group-hover:opacity-100 dark:hover:bg-slate-800"
                                        title="Nueva tarea para el {{ $day->translatedFormat('j \d\e F') }}">
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                                </button>
                            @endif
                        </div>

                        <div class="max-h-28 space-y-1 overflow-y-auto">
                            @foreach ($dayTasks as $task)
                                @php($done = $task->status === TaskStatus::Done)
                                <a href="{{ route('tasks.show', $task) }}" wire:navigate wire:key="cal-task-{{ $task->id }}"
                                   @if ($canManage) draggable="true" @dragstart="start($event, {{ $task->id }})" @dragend="end()" @endif
                                   title="{{ $task->key() }} · {{ $task->title }}{{ $task->assignee ? ' — '.$task->assignee->name : '' }}"
                                   class="flex items-center gap-1.5 rounded-md border-l-[3px] bg-white px-1.5 py-1 text-[11px] leading-tight shadow-sm transition hover:shadow-card-hover dark:bg-slate-800 {{ $done ? 'opacity-50' : '' }}"
                                   style="border-left-color: {{ $task->project->color }}">
                                    <span class="shrink-0 font-semibold text-slate-400">{{ $task->key() }}</span>
                                    <span class="truncate {{ $done ? 'line-through' : '' }} {{ $task->isOverdue() ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-700 dark:text-slate-200' }}">{{ $task->title }}</span>
                                    @if ($task->assignee)
                                        <span class="ml-auto grid h-4 w-4 shrink-0 place-items-center rounded-full bg-brand-600 text-[8px] font-semibold text-white">{{ $task->assignee->initials() }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <livewire:tasks.create />
</div>
