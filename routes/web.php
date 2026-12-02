<?php

use App\Models\Company;
use App\Support\Branding;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::redirect('/', 'dashboard');

// Logo de marca de la plataforma (el que configura el super-admin, o un placeholder «sin imagen»).
Route::get('brand/logo.png', fn () => response(Branding::logoBytes(), 200, [
    'Content-Type' => Branding::logoContentType(),
    'Cache-Control' => 'public, max-age=300',
]))->name('brand.logo');

// Logo por empresa (el propio, o un placeholder «sin imagen» si no tiene).
Route::get('c/{company}/logo.png', fn (Company $company) => response($company->logoBytes(), 200, [
    'Content-Type' => $company->logoContentType(),
    'Cache-Control' => 'public, max-age=300',
]))->name('company.logo');

// Plataforma (super-admin): alta y gestión de empresas y marca de la instalación.
Route::middleware(['auth', 'super_admin'])->prefix('superadmin')->group(function () {
    Volt::route('empresas', 'superadmin.companies')->name('superadmin.companies');
    Volt::route('marca', 'superadmin.branding')->name('superadmin.branding');
});

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

// Operación de la empresa: clientes → proyectos → tareas.
Route::middleware(['auth', 'company'])->group(function () {
    Volt::route('dashboard', 'dashboard')->name('dashboard');

    Volt::route('tareas', 'tasks.index')->name('tasks.index');
    Volt::route('tareas/{task}', 'tasks.show')->name('tasks.show');

    Volt::route('proyectos', 'projects.index')->name('projects.index');
    Volt::route('proyectos/{project}', 'projects.show')->name('projects.show');

    Volt::route('clientes', 'clients.index')->name('clients.index');

    Volt::route('usuarios', 'users.index')
        ->middleware('permission:users.manage')
        ->name('users.index');

    Volt::route('configuracion/empresa', 'settings.company')
        ->middleware('permission:settings.manage')
        ->name('company.settings');
});

require __DIR__.'/auth.php';
