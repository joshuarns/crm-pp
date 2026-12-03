<?php

use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component
{
    public string $query = '';

    /**
     * Resultados agrupados: tareas, proyectos y empresas.
     *
     * @return list<array{type: string, label: string, meta: string, url: string, color: ?string}>
     */
    #[Computed]
    public function results(): array
    {
        $term = trim($this->query);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $results = [];

        // Clave exacta, p. ej. «WEB-12».
        $byKey = null;
        if (preg_match('/^([A-Za-z0-9]+)-(\d+)$/', $term, $m)) {
            $byKey = Task::with('project.client')
                ->where('number', (int) $m[2])
                ->whereHas('project', fn ($q) => $q->where('key', strtoupper($m[1])))
                ->first();
        }

        $tasks = Task::with('project.client')
            ->where('title', 'like', $like)
            ->when($byKey, fn ($q) => $q->whereKeyNot($byKey->id))
            ->orderByRaw("CASE WHEN status = 'done' THEN 1 ELSE 0 END")
            ->latest('updated_at')
            ->limit($byKey ? 5 : 6)
            ->get();

        foreach (collect([$byKey])->filter()->concat($tasks) as $task) {
            $results[] = [
                'type' => 'Tareas',
                'label' => $task->title,
                'meta' => $task->key().' · '.($task->project?->client?->name ?? '').' · '.$task->status->label(),
                'url' => route('tasks.show', $task),
                'color' => $task->project?->color,
            ];
        }

        $projects = Project::with('client')
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('key', 'like', $like))
            ->orderBy('name')
            ->limit(5)
            ->get();

        foreach ($projects as $project) {
            $results[] = [
                'type' => 'Proyectos',
                'label' => $project->name,
                'meta' => $project->key.' · '.($project->client?->name ?? ''),
                'url' => route('projects.show', $project),
                'color' => $project->color,
            ];
        }

        $clients = Client::where('name', 'like', $like)->orderBy('name')->limit(5)->get();

        foreach ($clients as $client) {
            $results[] = [
                'type' => 'Empresas',
                'label' => $client->name,
                'meta' => 'Ficha de la empresa',
                'url' => route('clients.show', $client),
                'color' => null,
            ];
        }

        return $results;
    }
}; ?>

<div x-data="{
        open: false,
        active: 0,
        show() { this.open = true; this.active = 0; this.$nextTick(() => this.$refs.input.focus()) },
        hide() { this.open = false },
        items() { return [...this.$refs.list?.querySelectorAll('[data-result]') ?? []] },
        move(step) {
            const n = this.items().length;
            if (n === 0) return;
            this.active = (this.active + step + n) % n;
            this.items()[this.active]?.scrollIntoView({ block: 'nearest' });
        },
        go() {
            const item = this.items()[this.active];
            if (item) { this.hide(); Livewire.navigate(item.getAttribute('href')) }
        },
     }"
     @keydown.window.ctrl.k.prevent="open ? hide() : show()"
     @keydown.window.meta.k.prevent="open ? hide() : show()"
     @open-search.window="show()">
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-start justify-center px-4 pt-[12vh]" @keydown.escape.window="hide()">
        <div x-show="open" x-transition.opacity class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" @click="hide()"></div>

        <div x-show="open" x-transition class="relative w-full max-w-xl overflow-hidden rounded-xl bg-white shadow-2xl ring-1 ring-slate-900/10 dark:bg-slate-900 dark:ring-white/10"
             role="dialog" aria-modal="true" aria-label="Búsqueda global">
            <div class="flex items-center gap-3 border-b border-slate-200 px-4 dark:border-slate-800">
                <svg class="h-5 w-5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z"/></svg>
                <input x-ref="input" type="text" wire:model.live.debounce.250ms="query"
                       @input="active = 0"
                       @keydown.arrow-down.prevent="move(1)"
                       @keydown.arrow-up.prevent="move(-1)"
                       @keydown.enter.prevent="go()"
                       placeholder="Buscar tareas, proyectos o empresas… (p. ej. WEB-12)"
                       class="h-12 w-full border-0 bg-transparent text-sm text-slate-900 placeholder:text-slate-400 focus:ring-0 dark:text-white"
                       autocomplete="off">
                <kbd class="hidden rounded border border-slate-200 px-1.5 py-0.5 text-[10px] font-medium text-slate-400 dark:border-slate-700 sm:block">Esc</kbd>
            </div>

            <div x-ref="list" class="max-h-[60vh] overflow-y-auto">
                @if (mb_strlen(trim($query)) < 2)
                    <p class="px-4 py-8 text-center text-sm text-slate-400">Escribe al menos 2 letras para buscar.</p>
                @elseif (count($this->results) === 0)
                    <p class="px-4 py-8 text-center text-sm text-slate-400">Sin resultados para «{{ $query }}».</p>
                @else
                    @php($index = 0)
                    @foreach (collect($this->results)->groupBy('type') as $type => $items)
                        <p class="px-4 pb-1 pt-3 text-[10px] font-semibold uppercase tracking-wider text-slate-400">{{ $type }}</p>
                        @foreach ($items as $item)
                            <a href="{{ $item['url'] }}" wire:navigate data-result @click="hide()"
                               @mouseenter="active = {{ $index }}"
                               :class="active === {{ $index }} ? 'bg-brand-50 dark:bg-slate-800' : ''"
                               class="flex items-center gap-3 px-4 py-2.5">
                                @if ($item['color'])
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-sm" style="background: {{ $item['color'] }}"></span>
                                @else
                                    <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14"/></svg>
                                @endif
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ $item['label'] }}</span>
                                    <span class="block truncate text-xs text-slate-500">{{ trim($item['meta'], ' ·') }}</span>
                                </span>
                            </a>
                            @php($index++)
                        @endforeach
                    @endforeach
                @endif
            </div>

            <div class="flex items-center gap-4 border-t border-slate-200 px-4 py-2 text-[11px] text-slate-400 dark:border-slate-800">
                <span><kbd class="font-sans">↑ ↓</kbd> moverse</span>
                <span><kbd class="font-sans">Enter</kbd> abrir</span>
                <span><kbd class="font-sans">Ctrl K</kbd> abrir/cerrar</span>
            </div>
        </div>
    </div>
</div>
