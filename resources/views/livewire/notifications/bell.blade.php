<?php

use App\Models\Task;
use App\Notifications\TaskNotification;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    #[Computed]
    public function unreadCount(): int
    {
        return auth()->user()->unreadNotifications()->count();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, DatabaseNotification>
     */
    #[Computed]
    public function items(): \Illuminate\Database\Eloquent\Collection
    {
        return auth()->user()->notifications()->latest()->limit(20)->get();
    }

    /**
     * Abre la tarea del aviso y lo marca como leído.
     */
    public function open(string $id): void
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $taskId = $notification->data['task_id'] ?? null;

        if ($taskId && Task::whereKey($taskId)->exists()) {
            $this->redirectRoute('tasks.show', $taskId, navigate: true);

            return;
        }

        unset($this->unreadCount, $this->items);
        $this->dispatch('toast', message: 'Esa tarea ya no existe.');
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
        unset($this->unreadCount, $this->items);
    }

    public function refresh(): void
    {
        unset($this->unreadCount, $this->items);
    }
}; ?>

<div x-data="{ open: false }" class="relative" wire:poll.60s.visible="refresh">
    <button type="button" @click="open = !open"
            class="relative rounded-lg p-2 text-slate-400 hover:bg-white/10 hover:text-white" aria-label="Notificaciones">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4-5.7V5a2 2 0 10-4 0v.3A6 6 0 006 11v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
        @if ($this->unreadCount)
            <span class="absolute -right-0.5 -top-0.5 grid h-4 min-w-4 place-items-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-none text-white">
                {{ $this->unreadCount > 9 ? '9+' : $this->unreadCount }}
            </span>
        @endif
    </button>

    <div x-show="open" @click.outside="open = false" @keydown.escape.window="open = false" x-transition x-cloak
         class="absolute bottom-full left-0 z-50 mb-2 w-80 max-w-[calc(100vw-2rem)] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3 dark:border-slate-800">
            <p class="text-sm font-semibold text-slate-900 dark:text-white">Notificaciones</p>
            @if ($this->unreadCount)
                <button type="button" wire:click="markAllRead" class="text-xs font-medium text-brand-600 hover:text-brand-800 dark:text-brand-400">Marcar todas como leídas</button>
            @endif
        </div>

        <ul class="max-h-96 divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800">
            @forelse ($this->items as $notification)
                @php($data = $notification->data)
                <li wire:key="notification-{{ $notification->id }}">
                    <button type="button" wire:click="open('{{ $notification->id }}')"
                            class="flex w-full gap-3 px-4 py-3 text-left transition hover:bg-slate-50 dark:hover:bg-slate-800/60 {{ $notification->read_at ? '' : 'bg-brand-50/60 dark:bg-brand-500/10' }}">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $notification->read_at ? 'bg-transparent' : 'bg-brand-500' }}"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm text-slate-800 dark:text-slate-100">{{ TaskNotification::message($data) }}</span>
                            @if (! empty($data['excerpt']))
                                <span class="mt-0.5 block truncate text-xs text-muted">«{{ $data['excerpt'] }}»</span>
                            @endif
                            <span class="mt-0.5 block text-[11px] text-muted">
                                {{ $data['project_name'] ?? '' }}{{ ! empty($data['project_name']) ? ' · ' : '' }}{{ $notification->created_at->diffForHumans() }}
                            </span>
                        </span>
                    </button>
                </li>
            @empty
                <li class="px-4 py-10 text-center text-sm text-muted">No tienes notificaciones.</li>
            @endforelse
        </ul>
    </div>
</div>
