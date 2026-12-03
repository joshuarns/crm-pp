<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Subidas temporales de Livewire: hasta 20 MB por archivo (adjuntos de tareas).
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:20480']]);
    }
}
