<?php

use App\Enums\TaskStatus;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\ClientLink;
use App\Models\Project;
use App\Models\TaskEvent;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public Client $client;

    // --- Datos generales (edición) ---
    public bool $editingInfo = false;

    public string $name = '';

    public string $color = '#4f46e5';

    public string $email = '';

    public string $phone = '';

    public string $notes = '';

    // --- Contacto (alta/edición) ---
    public bool $showContactForm = false;

    public ?int $contactId = null;

    public string $contact_name = '';

    public string $contact_position = '';

    public string $contact_email = '';

    public string $contact_phone = '';

    public bool $contact_primary = false;

    // --- Enlace (alta) ---
    public bool $showLinkForm = false;

    public string $link_label = '';

    public string $link_url = '';

    public function mount(Client $client): void
    {
        $this->client = $client;
    }

    /**
     * @return Collection<int, Project>
     */
    #[Computed]
    public function projects(): Collection
    {
        return $this->client->projects()
            ->withCount(['tasks', 'tasks as done_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done)])
            ->withCount(['tasks as open_tasks_count' => fn ($query) => $query->whereIn('status', TaskStatus::openValues())])
            ->orderByRaw("case status when 'active' then 0 when 'paused' then 1 else 2 end")
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        $tasks = fn () => $this->client->tasks();

        return [
            'projects' => $this->client->projects()->where('status', 'active')->count(),
            'open' => $tasks()->open()->count(),
            'overdue' => $tasks()->overdue()->count(),
            'done30' => $tasks()->where('tasks.status', TaskStatus::Done)->where('tasks.completed_at', '>=', now()->subDays(30))->count(),
        ];
    }

    /**
     * @return Collection<int, ClientContact>
     */
    #[Computed]
    public function contacts(): Collection
    {
        return $this->client->contacts()->get();
    }

    /**
     * @return Collection<int, ClientLink>
     */
    #[Computed]
    public function links(): Collection
    {
        return $this->client->links()->get();
    }

    /**
     * Últimos movimientos en las tareas de la empresa.
     *
     * @return Collection<int, TaskEvent>
     */
    #[Computed]
    public function activity(): Collection
    {
        return TaskEvent::query()
            ->whereHas('task.project', fn ($query) => $query->where('client_id', $this->client->id))
            ->with(['user', 'task.project'])
            ->latest('created_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get();
    }

    // --- Datos generales ---

    public function editInfo(): void
    {
        $this->authorize('clients.manage');

        $this->name = $this->client->name;
        $this->color = $this->client->color;
        $this->email = (string) $this->client->email;
        $this->phone = (string) $this->client->phone;
        $this->notes = (string) $this->client->notes;
        $this->resetErrorBag();
        $this->editingInfo = true;
    }

    public function saveInfo(): void
    {
        $this->authorize('clients.manage');

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->client->update(array_map(fn ($value) => $value === '' ? null : $value, $data));
        $this->editingInfo = false;
        $this->dispatch('toast', message: 'Datos de la empresa guardados.');
    }

    // --- Contactos ---

    public function newContact(): void
    {
        $this->authorize('clients.manage');

        $this->resetContactForm();
        $this->contact_primary = $this->contacts->isEmpty();
        $this->showContactForm = true;
    }

    public function editContact(int $id): void
    {
        $this->authorize('clients.manage');

        $contact = $this->client->contacts()->findOrFail($id);

        $this->resetErrorBag();
        $this->contactId = $contact->id;
        $this->contact_name = $contact->name;
        $this->contact_position = (string) $contact->position;
        $this->contact_email = (string) $contact->email;
        $this->contact_phone = (string) $contact->phone;
        $this->contact_primary = $contact->is_primary;
        $this->showContactForm = true;
    }

    public function saveContact(): void
    {
        $this->authorize('clients.manage');

        $data = $this->validate([
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_position' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_primary' => ['boolean'],
        ], [], [
            'contact_name' => 'nombre', 'contact_position' => 'puesto', 'contact_email' => 'correo', 'contact_phone' => 'teléfono',
        ]);

        $attributes = [
            'name' => $data['contact_name'],
            'position' => $data['contact_position'] ?: null,
            'email' => $data['contact_email'] ?: null,
            'phone' => $data['contact_phone'] ?: null,
            'is_primary' => $data['contact_primary'],
        ];

        $contact = $this->contactId
            ? tap($this->client->contacts()->findOrFail($this->contactId))->update($attributes)
            : $this->client->contacts()->create($attributes);

        // Solo puede haber un contacto principal.
        if ($contact->is_primary) {
            $this->client->contacts()->whereKeyNot($contact->id)->update(['is_primary' => false]);
        }

        $this->resetContactForm();
        unset($this->contacts);
    }

    public function deleteContact(int $id): void
    {
        $this->authorize('clients.manage');

        $this->client->contacts()->findOrFail($id)->delete();

        if ($this->contactId === $id) {
            $this->resetContactForm();
        }
        unset($this->contacts);
    }

    public function cancelContact(): void
    {
        $this->resetContactForm();
    }

    private function resetContactForm(): void
    {
        $this->reset(['showContactForm', 'contactId', 'contact_name', 'contact_position', 'contact_email', 'contact_phone', 'contact_primary']);
        $this->resetErrorBag();
    }

    // --- Botón de WhatsApp ---

    public bool $editingWhatsapp = false;

    public string $whatsapp_number = '';

    public string $whatsapp_label = '';

    public string $whatsapp_message = '';

    public string $whatsapp_onclick = '';

    public function editWhatsapp(): void
    {
        $this->authorize('clients.manage');

        $this->whatsapp_number = (string) $this->client->whatsapp_number;
        $this->whatsapp_label = (string) $this->client->whatsapp_label;
        $this->whatsapp_message = (string) $this->client->whatsapp_message;
        $this->whatsapp_onclick = (string) $this->client->whatsapp_onclick;
        $this->resetErrorBag();
        $this->editingWhatsapp = true;
    }

    public function saveWhatsapp(): void
    {
        $this->authorize('clients.manage');

        // Si pegan el código con <script>…</script> u «onclick="…"», se deja solo el JavaScript.
        $code = trim(preg_replace('#</?script[^>]*>#i', '', $this->whatsapp_onclick));
        if (preg_match('/^onclick\s*=\s*(["\'])(.*)\1$/is', $code, $match)) {
            $code = trim($match[2]);
        }
        $this->whatsapp_onclick = $code;

        $data = $this->validate([
            'whatsapp_number' => ['nullable', 'string', 'max:25', 'regex:/^[\d\s()+.-]*$/'],
            'whatsapp_label' => ['nullable', 'string', 'max:80'],
            'whatsapp_message' => ['nullable', 'string', 'max:500'],
            'whatsapp_onclick' => ['nullable', 'string', 'max:2000'],
        ], [
            'whatsapp_number.regex' => 'Escribe solo el número (dígitos, espacios, + o guiones).',
        ], [
            'whatsapp_number' => 'número de WhatsApp',
            'whatsapp_label' => 'texto del botón',
            'whatsapp_message' => 'mensaje inicial',
            'whatsapp_onclick' => 'código al dar clic',
        ]);

        $this->client->update(array_map(fn ($value) => trim((string) $value) ?: null, $data));
        $this->editingWhatsapp = false;
        $this->dispatch('toast', message: 'Botón de WhatsApp guardado.');
    }

    // --- Enlaces ---

    public function saveLink(): void
    {
        $this->authorize('clients.manage');

        $url = trim($this->link_url);
        if ($url !== '' && ! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }
        $this->link_url = $url;

        $data = $this->validate([
            'link_label' => ['required', 'string', 'max:100'],
            'link_url' => ['required', 'url:http,https', 'max:2048'],
        ], [], ['link_label' => 'etiqueta', 'link_url' => 'enlace']);

        $this->client->links()->create(['label' => $data['link_label'], 'url' => $data['link_url']]);

        $this->reset(['showLinkForm', 'link_label', 'link_url']);
        unset($this->links);
    }

    public function deleteLink(int $id): void
    {
        $this->authorize('clients.manage');

        $this->client->links()->findOrFail($id)->delete();
        unset($this->links);
    }
}; ?>

@php($canManage = auth()->user()->can('clients.manage'))
@php($stats = $this->stats)

<div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
    <nav class="flex items-center gap-1.5 text-sm text-muted">
        <a href="{{ route('clients.index') }}" wire:navigate class="hover:text-slate-700 dark:hover:text-slate-200">Empresas</a>
        <span>/</span>
        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $client->name }}</span>
    </nav>

    {{-- Encabezado --}}
    <div class="mt-4 flex flex-wrap items-start gap-4">
        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl text-lg font-bold text-white" style="background: {{ $client->color }}">{{ $client->initials() }}</span>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-2xl font-bold text-slate-900 dark:text-white">{{ $client->name }}</h2>
                @unless ($client->active)
                    <span class="badge-neutral">Inactiva</span>
                @endunless
            </div>
            <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted">
                @if ($client->email)
                    <a href="mailto:{{ $client->email }}" class="hover:text-brand-700 dark:hover:text-brand-300">{{ $client->email }}</a>
                @endif
                @if ($client->phone)
                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $client->phone) }}" class="hover:text-brand-700 dark:hover:text-brand-300">{{ $client->phone }}</a>
                @endif
                @if (! $client->email && ! $client->phone)
                    <span>Sin correo ni teléfono general</span>
                @endif
            </p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('tasks.index', ['cliente' => $client->id]) }}" wire:navigate class="btn-secondary btn-sm">Ver pendientes</a>
            @if ($canManage)
                <button wire:click="editInfo" class="btn-secondary btn-sm">Editar datos</button>
            @endif
        </div>
    </div>

    {{-- Indicadores --}}
    <div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ([
            ['Proyectos activos', $stats['projects'], 'text-slate-900 dark:text-white'],
            ['Pendientes', $stats['open'], 'text-slate-900 dark:text-white'],
            ['Vencidas', $stats['overdue'], $stats['overdue'] ? 'text-red-600 dark:text-red-400' : 'text-slate-900 dark:text-white'],
            ['Terminadas (30 días)', $stats['done30'], 'text-emerald-600 dark:text-emerald-400'],
        ] as [$label, $value, $tone])
            <div class="card card-pad">
                <p class="text-2xl font-bold leading-none {{ $tone }}">{{ $value }}</p>
                <p class="mt-1 text-xs font-medium text-muted">{{ $label }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Proyectos --}}
            <div class="card p-6">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-slate-800 dark:text-slate-100">Proyectos</h3>
                    @can('projects.manage')
                        <a href="{{ route('projects.index', ['cliente' => $client->id, 'nuevo' => 1]) }}" wire:navigate class="btn-primary btn-sm">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                            Nuevo proyecto
                        </a>
                    @endcan
                </div>
                <ul class="mt-4 space-y-2">
                    @forelse ($this->projects as $project)
                        <li wire:key="project-{{ $project->id }}">
                            <a href="{{ route('projects.show', $project) }}" wire:navigate
                               class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-brand-300 hover:shadow-card-hover dark:border-slate-700 dark:hover:border-brand-500">
                                <span class="h-8 w-1.5 shrink-0 rounded-full" style="background: {{ $project->color }}"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $project->name }} <span class="ml-1 text-xs font-semibold text-muted">{{ $project->key }}</span></p>
                                    <div class="mt-1.5 flex items-center gap-2">
                                        <div class="h-1.5 w-32 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                            <div class="h-full rounded-full bg-emerald-500" style="width: {{ $project->progress() }}%"></div>
                                        </div>
                                        <span class="text-[11px] text-muted">{{ $project->progress() }}% · {{ $project->open_tasks_count }} pendientes</span>
                                    </div>
                                </div>
                                <span class="{{ $project->status->badge() }} shrink-0">{{ $project->status->label() }}</span>
                            </a>
                        </li>
                    @empty
                        <li class="text-sm text-muted">Aún no tiene proyectos.</li>
                    @endforelse
                </ul>
            </div>

            {{-- Botón de WhatsApp para su web --}}
            <div class="card p-6" id="whatsapp">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-slate-800 dark:text-slate-100">Botón de WhatsApp</h3>
                    @if ($canManage && ! $editingWhatsapp)
                        <button wire:click="editWhatsapp" class="text-sm font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $client->whatsapp_number ? 'Editar' : 'Configurar' }}</button>
                    @endif
                </div>

                @if ($editingWhatsapp)
                    <form wire:submit="saveWhatsapp" class="mt-3 space-y-3">
                        <div>
                            <label class="label">Número de WhatsApp</label>
                            <input type="text" wire:model="whatsapp_number" class="input" placeholder="55 1234 5678 o +52 1 55 1234 5678">
                            @error('whatsapp_number') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label">Texto del botón</label>
                            <input type="text" wire:model="whatsapp_label" maxlength="80" class="input" placeholder="Contactar por WhatsApp">
                        </div>
                        <div>
                            <label class="label">Mensaje inicial <span class="font-normal text-muted">(opcional)</span></label>
                            <input type="text" wire:model="whatsapp_message" maxlength="500" class="input" placeholder="Hola, quiero información">
                        </div>
                        <div>
                            <label class="label">Código al dar clic <span class="font-normal text-muted">(opcional)</span></label>
                            <textarea wire:model="whatsapp_onclick" rows="4" spellcheck="false" class="textarea font-mono text-xs"
                                      placeholder="gtag('event', 'conversion', {'send_to': 'AW-XXXXXXXXX/XXXXXXXX', 'value': 1.0, 'currency': 'MXN'});"></textarea>
                            @error('whatsapp_onclick') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            <p class="mt-1 text-xs text-muted">Se inserta en el <code>onclick</code> del botón: por ejemplo, la conversión de Google Ads o un evento de Analytics/GTM. La web debe tener cargado su código de Google (gtag o GTM).</p>
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" class="btn-primary btn-sm">Guardar</button>
                            <button type="button" wire:click="$set('editingWhatsapp', false)" class="btn-ghost btn-sm">Cancelar</button>
                        </div>
                    </form>
                @elseif ($html = $client->whatsappButtonHtml())
                    <p class="mt-2 text-sm text-slate-700 dark:text-slate-300">
                        <a href="{{ $client->whatsappUrl() }}" target="_blank" rel="noopener noreferrer" class="font-medium text-emerald-600 hover:underline dark:text-emerald-400">{{ $client->whatsapp_number }}</a>
                        @if ($client->whatsapp_onclick)
                            <span class="badge-success ml-1">Con conversión</span>
                        @else
                            <span class="badge-neutral ml-1">Sin código de clic</span>
                        @endif
                    </p>
                    <div x-data="{ copied: false }" class="mt-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-600 dark:text-slate-400">Código para pegar en la web</span>
                            <button type="button" class="text-xs font-medium text-brand-700 hover:underline dark:text-brand-300"
                                    @click="navigator.clipboard.writeText($refs.code.innerText); copied = true; setTimeout(() => copied = false, 1500)"
                                    x-text="copied ? '¡Copiado!' : 'Copiar'">Copiar</button>
                        </div>
                        <pre x-ref="code" class="mt-1 overflow-x-auto whitespace-pre rounded-lg bg-slate-900 p-3 text-xs text-slate-100">{{ $html }}</pre>
                    </div>
                @else
                    <p class="mt-2 text-sm text-muted">Configura el número y el código de conversión; aquí se genera el botón listo para pegar en su web.</p>
                @endif
            </div>


            {{-- Actividad reciente --}}
            <div class="card p-6">
                <h3 class="font-semibold text-slate-800 dark:text-slate-100">Actividad reciente</h3>
                <ol class="mt-4 space-y-3">
                    @forelse ($this->activity as $event)
                        <li wire:key="event-{{ $event->id }}" class="flex gap-3 text-sm">
                            <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-slate-100 text-[10px] font-semibold text-slate-500 dark:bg-slate-800 dark:text-slate-400">{{ $event->user?->initials() ?? '·' }}</span>
                            <p class="min-w-0 flex-1 pt-1 text-muted">
                                <span class="font-medium text-slate-700 dark:text-slate-300">{{ $event->user?->name ?? 'Sistema' }}</span>
                                {{ $event->description }} en
                                <a href="{{ route('tasks.show', $event->task) }}" wire:navigate class="font-medium text-brand-700 hover:underline dark:text-brand-300">{{ $event->task->key() }}</a>
                                <span class="text-xs">· {{ $event->created_at?->diffForHumans() }}</span>
                            </p>
                        </li>
                    @empty
                        <li class="text-sm text-muted">Sin actividad todavía.</li>
                    @endforelse
                </ol>
            </div>
        </div>

        <aside class="space-y-6">
            {{-- Contactos --}}
            <div class="card p-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-slate-800 dark:text-slate-100">Contactos</h3>
                    @if ($canManage && ! $showContactForm)
                        <button wire:click="newContact" class="text-sm font-medium text-brand-600 hover:text-brand-800 dark:text-brand-400">+ Agregar</button>
                    @endif
                </div>

                @if ($showContactForm)
                    <form wire:submit="saveContact" class="mt-3 space-y-3 rounded-xl surface-muted p-3">
                        <div>
                            <label class="label">Nombre</label>
                            <input type="text" wire:model="contact_name" class="input" autofocus>
                            @error('contact_name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label">Puesto</label>
                            <input type="text" wire:model="contact_position" class="input" placeholder="Ej. Gerente de marketing">
                        </div>
                        <div>
                            <label class="label">Correo</label>
                            <input type="email" wire:model="contact_email" class="input">
                            @error('contact_email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label">Teléfono</label>
                            <input type="text" wire:model="contact_phone" class="input">
                        </div>
                        <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                            <input type="checkbox" wire:model="contact_primary" class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                            Contacto principal
                        </label>
                        <div class="flex gap-2">
                            <button type="submit" class="btn-primary btn-sm">{{ $contactId ? 'Guardar' : 'Agregar' }}</button>
                            <button type="button" wire:click="cancelContact" class="btn-ghost btn-sm">Cancelar</button>
                        </div>
                    </form>
                @endif

                <ul class="mt-3 space-y-3">
                    @forelse ($this->contacts as $contact)
                        <li wire:key="contact-{{ $contact->id }}" class="group flex gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-xs font-semibold text-white" style="background: {{ $client->color }}">{{ $contact->initials() }}</span>
                            <div class="min-w-0 flex-1">
                                <p class="flex items-center gap-1.5 text-sm font-semibold text-slate-800 dark:text-slate-100">
                                    <span class="truncate">{{ $contact->name }}</span>
                                    @if ($contact->is_primary)
                                        <span class="badge-brand px-1.5 py-0 text-[10px]">Principal</span>
                                    @endif
                                </p>
                                @if ($contact->position)
                                    <p class="truncate text-xs text-muted">{{ $contact->position }}</p>
                                @endif
                                @if ($contact->email)
                                    <a href="mailto:{{ $contact->email }}" class="block truncate text-xs text-brand-700 hover:underline dark:text-brand-300">{{ $contact->email }}</a>
                                @endif
                                @if ($contact->phone)
                                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $contact->phone) }}" class="block truncate text-xs text-slate-600 hover:underline dark:text-slate-400">{{ $contact->phone }}</a>
                                @endif
                            </div>
                            @if ($canManage)
                                <div class="flex shrink-0 items-start gap-0.5 opacity-0 transition group-hover:opacity-100">
                                    <button wire:click="editContact({{ $contact->id }})" class="rounded p-1 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200" title="Editar">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.2 5.2l3.6 3.6M4 20l4.5-1 10.3-10.3a2.5 2.5 0 00-3.5-3.5L5 15.5 4 20z"/></svg>
                                    </button>
                                    <button wire:click="deleteContact({{ $contact->id }})" wire:confirm="¿Eliminar a {{ $contact->name }}?" class="rounded p-1 text-slate-400 hover:text-red-600" title="Eliminar">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </div>
                            @endif
                        </li>
                    @empty
                        @unless ($showContactForm)
                            <li class="text-sm text-muted">Sin contactos.</li>
                        @endunless
                    @endforelse
                </ul>
            </div>

            {{-- Enlaces --}}
            <div class="card p-5">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-slate-800 dark:text-slate-100">Enlaces</h3>
                    @if ($canManage && ! $showLinkForm)
                        <button wire:click="$set('showLinkForm', true)" class="text-sm font-medium text-brand-600 hover:text-brand-800 dark:text-brand-400">+ Agregar</button>
                    @endif
                </div>

                @if ($showLinkForm)
                    <form wire:submit="saveLink" class="mt-3 space-y-3 rounded-xl surface-muted p-3">
                        <div>
                            <label class="label">Etiqueta</label>
                            <input type="text" wire:model="link_label" class="input" placeholder="Sitio web, Instagram, Manual de marca…" list="link-labels" autofocus>
                            <datalist id="link-labels">
                                @foreach (['Sitio web', 'Instagram', 'Facebook', 'TikTok', 'LinkedIn', 'Manual de marca', 'Carpeta compartida'] as $suggestion)
                                    <option value="{{ $suggestion }}">
                                @endforeach
                            </datalist>
                            @error('link_label') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="label">Enlace</label>
                            <input type="text" wire:model="link_url" class="input" placeholder="https://…">
                            @error('link_url') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" class="btn-primary btn-sm">Agregar</button>
                            <button type="button" wire:click="$set('showLinkForm', false)" class="btn-ghost btn-sm">Cancelar</button>
                        </div>
                    </form>
                @endif

                <ul class="mt-3 space-y-1">
                    @forelse ($this->links as $link)
                        <li wire:key="link-{{ $link->id }}" class="group flex items-center gap-2 rounded-lg px-2 py-1.5 hover:bg-slate-50 dark:hover:bg-slate-800/60">
                            <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1m-2 7.4a4 4 0 01-5.7 0 4 4 0 010-5.7l3-3"/></svg>
                            <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer" class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium text-slate-800 hover:text-brand-700 dark:text-slate-100 dark:hover:text-brand-300">{{ $link->label }}</span>
                                <span class="block truncate text-[11px] text-muted">{{ $link->host() }}</span>
                            </a>
                            @if ($canManage)
                                <button wire:click="deleteLink({{ $link->id }})" wire:confirm="¿Eliminar el enlace «{{ $link->label }}»?" class="rounded p-1 text-slate-400 opacity-0 transition hover:text-red-600 group-hover:opacity-100" title="Eliminar">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            @endif
                        </li>
                    @empty
                        @unless ($showLinkForm)
                            <li class="text-sm text-muted">Sin enlaces.</li>
                        @endunless
                    @endforelse
                </ul>
            </div>

            {{-- Notas --}}
            <div class="card p-5">
                <h3 class="font-semibold text-slate-800 dark:text-slate-100">Notas</h3>
                <div class="mt-2 whitespace-pre-line text-sm text-slate-700 dark:text-slate-300">{{ $client->notes ?: 'Sin notas.' }}</div>
            </div>
        </aside>
    </div>

    {{-- Modal: editar datos generales --}}
    @if ($editingInfo)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto p-4 sm:pt-16" x-data @keydown.escape.window="$wire.set('editingInfo', false)">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" wire:click="$set('editingInfo', false)"></div>
            <form wire:submit="saveInfo" class="relative w-full max-w-lg card space-y-4 p-6">
                <h3 class="text-lg font-bold text-slate-900 dark:text-white">Editar empresa</h3>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-6">
                    <div class="sm:col-span-5">
                        <label class="label">Nombre</label>
                        <input type="text" wire:model="name" class="input">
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
                        <textarea wire:model="notes" rows="4" class="textarea"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('editingInfo', false)" class="btn-ghost">Cancelar</button>
                    <button type="submit" class="btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    @endif
</div>
