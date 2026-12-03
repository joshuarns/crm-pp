@php
    use App\Enums\TaskPriority;
    use App\Enums\TaskStatus;
@endphp

{{-- Tablero Kanban de «Todas las tareas»: arrastra una tarjeta a otra columna para cambiar su estado. --}}
<div class="flex gap-4 overflow-x-auto pb-4"
     x-data="{
        dragging: null,
        target: null,
        start(event, id) {
            this.dragging = id;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', id);
            requestAnimationFrame(() => event.target.classList.add('opacity-40'));
        },
        end(event) {
            event.target.classList.remove('opacity-40');
            this.dragging = null;
            this.target = null;
        },
        drop(status) {
            if (this.dragging === null) return;
            $wire.moveTask(Number(this.dragging), status);
            this.dragging = null;
            this.target = null;
        },
     }">
    @foreach (TaskStatus::cases() as $column)
        @php($columnTasks = $columns[$column->value])
        <section wire:key="board-column-{{ $column->value }}"
                 class="flex w-72 shrink-0 flex-col rounded-2xl bg-slate-200/60 transition dark:bg-slate-900/70"
                 :class="target === '{{ $column->value }}' && 'ring-2 ring-brand-400'"
                 @dragover.prevent="target = '{{ $column->value }}'"
                 @dragleave.self="target = null"
                 @drop.prevent="drop('{{ $column->value }}')">
            <header class="flex items-center gap-2 px-3 pb-2 pt-3">
                <span class="h-2 w-2 rounded-full {{ $column->dot() }}"></span>
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">{{ $column->label() }}</h3>
                <span class="rounded-full bg-white px-2 text-xs font-semibold text-slate-500 dark:bg-slate-800 dark:text-slate-400">{{ $columnTasks->count() }}{{ $columnTasks->count() === 100 ? '+' : '' }}</span>
                @if ($column === TaskStatus::Done)
                    <span class="ml-auto text-[11px] text-muted">últimos 14 días</span>
                @endif
            </header>

            <div class="min-h-[8rem] flex-1 space-y-2 px-2 pb-2">
                @forelse ($columnTasks as $task)
                    <a href="{{ route('tasks.show', $task) }}" @click="if (! ($event.metaKey || $event.ctrlKey || $event.shiftKey)) { $event.preventDefault(); $wire.openTask({{ $task->id }}) }" wire:key="board-task-{{ $task->id }}"
                       @can('tasks.manage') draggable="true" @dragstart="start($event, {{ $task->id }})" @dragend="end($event)" @endcan
                       class="block cursor-pointer rounded-xl border border-slate-200 bg-white p-3 shadow-card transition hover:border-brand-300 hover:shadow-card-hover dark:border-slate-700 dark:bg-slate-800 dark:hover:border-brand-500">
                        <p class="truncate text-[11px] font-medium text-muted" title="{{ $task->project->client?->name }} · {{ $task->project->name }}">
                            {{ $task->project->client?->name }} · {{ $task->project->name }}
                        </p>
                        <p class="mt-0.5 text-sm font-medium leading-snug text-slate-800 dark:text-slate-100 {{ $task->status === TaskStatus::Done ? 'line-through decoration-slate-400' : '' }}">{{ $task->title }}</p>
                        <div class="mt-2.5 flex items-center gap-2">
                            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">{{ $task->key() }}</span>
                            @if (in_array($task->priority, [TaskPriority::High, TaskPriority::Urgent], true))
                                <span class="{{ $task->priority->badge() }} px-1.5 py-0 text-[10px]">{{ $task->priority->label() }}</span>
                            @endif
                            <span class="ml-auto flex items-center gap-2">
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
                @empty
                    <p class="px-2 py-6 text-center text-xs text-muted">Sin tareas</p>
                @endforelse
            </div>
        </section>
    @endforeach
</div>
@can('tasks.manage')
    <p class="text-xs text-muted">Arrastra una tarjeta a otra columna para cambiar su estado.</p>
@endcan
