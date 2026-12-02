<?php

use App\Models\Company;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;

    public Company $company;

    public string $name = '';

    public string $brand_color = '#4f46e5';

    public string $timezone = 'America/Mexico_City';

    public $logoFile = null;

    public function mount(): void
    {
        $this->company = auth()->user()->company;

        $this->name = $this->company->name;
        $this->brand_color = $this->company->brand_color ?: '#4f46e5';
        $this->timezone = $this->company->timezone ?: 'America/Mexico_City';
    }

    public function save(): void
    {
        $this->authorize('settings.manage');

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'brand_color' => ['required', 'string', 'max:20'],
            'timezone' => ['required', 'timezone'],
            'logoFile' => ['nullable', 'image', 'max:1024'], // 1 MB
        ]);

        $data = [
            'name' => $this->name,
            'brand_color' => $this->brand_color,
            'timezone' => $this->timezone,
        ];

        if ($this->logoFile) {
            $data['logo'] = base64_encode(file_get_contents($this->logoFile->getRealPath()));
        }

        $this->company->update($data);
        $this->logoFile = null;

        session()->flash('status', 'Datos de la empresa guardados.');
    }
}; ?>

<div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
    <p class="eyebrow">Ajustes</p>
    <h2 class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">Mi empresa</h2>
    <p class="mb-6 text-sm text-muted">Nombre y logo que ve tu equipo en el sistema.</p>

    @if (session('status'))
        <div class="mb-4 flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit="save" class="card space-y-6 p-6">
        <div class="flex items-center gap-4">
            <img src="{{ $company->logoUrl() }}" alt="" class="h-16 w-16 rounded-xl border border-slate-100 object-contain surface-muted dark:border-slate-800">
            <div>
                <label class="label">Logo (PNG/JPG, máx. 1 MB)</label>
                <input type="file" wire:model="logoFile" accept="image/*" class="mt-1 block text-sm text-slate-600 dark:text-slate-300">
                <div wire:loading wire:target="logoFile" class="text-xs text-muted">Subiendo…</div>
                @error('logoFile') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="label">Nombre de la empresa</label>
                <input type="text" wire:model="name" class="input">
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Color de marca</label>
                <input type="color" wire:model="brand_color" class="mt-1 h-10 w-16 rounded border-slate-300 dark:border-slate-700">
            </div>
            <div>
                <label class="label">Zona horaria</label>
                <input type="text" wire:model="timezone" class="input">
                @error('timezone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <button type="submit" class="btn-primary">Guardar cambios</button>
    </form>
</div>
