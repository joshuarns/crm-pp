<?php

use App\Http\Controllers\TaskAttachmentController;
use App\Support\Branding;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::redirect('/', 'dashboard');

// Logo de la organización (el configurado en Ajustes → Marca, o un placeholder «sin imagen»).
Route::get('brand/logo.png', fn () => response(Branding::logoBytes(), 200, [
    'Content-Type' => Branding::logoContentType(),
    'Cache-Control' => 'public, max-age=300',
]))->name('brand.logo');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

// Operación: empresas (clientes) → proyectos → tareas.
Route::middleware(['auth'])->group(function () {
    Volt::route('dashboard', 'dashboard')->name('dashboard');

    Volt::route('tareas', 'tasks.index')->name('tasks.index');
    Volt::route('tareas/{task}', 'tasks.show')->name('tasks.show');
    Route::get('tareas/{task}/adjuntos/{attachment}', [TaskAttachmentController::class, 'show'])
        ->scopeBindings()
        ->name('tasks.attachments.show');

    Volt::route('calendario', 'calendar.index')->name('calendar.index');

    Volt::route('proyectos', 'projects.index')->name('projects.index');
    Volt::route('proyectos/{project}', 'projects.show')->name('projects.show');

    Volt::route('empresas', 'clients.index')->name('clients.index');
    Volt::route('empresas/{client}', 'clients.show')->name('clients.show');

    Volt::route('usuarios', 'users.index')
        ->middleware('permission:users.manage')
        ->name('users.index');

    Volt::route('configuracion/tipos-de-proyecto', 'settings.project-types')
        ->middleware('permission:projects.manage')
        ->name('settings.project-types');

    Volt::route('configuracion/marca', 'settings.branding')
        ->middleware('permission:settings.manage')
        ->name('settings.branding');
});

require __DIR__.'/auth.php';
