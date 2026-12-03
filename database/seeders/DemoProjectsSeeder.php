<?php

namespace Database\Seeders;

use App\Enums\ProjectStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Client;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Empresas (clientes), proyectos y tareas de ejemplo. Solo para desarrollo. */
class DemoProjectsSeeder extends Seeder
{
    public function run(): void
    {
        if (Client::exists()) {
            return;
        }

        $users = User::orderBy('id')->get();

        $data = [
            ['Mueblería Demo', '#ea580c', [
                ['Sitio web corporativo', 'WEB', [
                    ['Diseñar home en Figma', TaskType::Design, TaskStatus::Done, TaskPriority::High, -10],
                    ['Maquetar catálogo de productos', TaskType::Task, TaskStatus::InProgress, TaskPriority::High, 3],
                    ['Formulario de cotización', TaskType::Task, TaskStatus::Todo, TaskPriority::Medium, 7],
                    ['El menú no abre en iPhone', TaskType::Bug, TaskStatus::Review, TaskPriority::Urgent, -1],
                    ['Textos de la sección Nosotros', TaskType::Content, TaskStatus::Todo, TaskPriority::Low, null],
                ]],
                ['Campaña Black Friday', 'BF', [
                    ['Piezas para Instagram', TaskType::Design, TaskStatus::InProgress, TaskPriority::High, 2],
                    ['Copy de anuncios', TaskType::Content, TaskStatus::Todo, TaskPriority::Medium, 4],
                ]],
            ]],
            ['Relojería Demo', '#0891b2', [
                ['Tienda en línea', 'TIE', [
                    ['Configurar pasarela de pago', TaskType::Task, TaskStatus::Todo, TaskPriority::Urgent, -2],
                    ['Fotos de producto', TaskType::Content, TaskStatus::InProgress, TaskPriority::Medium, 5],
                    ['Optimizar velocidad de carga', TaskType::Improvement, TaskStatus::Todo, TaskPriority::Medium, 14],
                    ['Carrito pierde artículos al recargar', TaskType::Bug, TaskStatus::Done, TaskPriority::High, -5],
                ]],
            ]],
            ['Agua Purificada Demo', '#16a34a', [
                ['Branding y logo', 'BRA', [
                    ['Propuestas de logotipo', TaskType::Design, TaskStatus::Review, TaskPriority::High, 1],
                    ['Manual de identidad', TaskType::Design, TaskStatus::Todo, TaskPriority::Medium, 20],
                ]],
            ]],
        ];

        $i = 0;
        foreach ($data as [$clientName, $color, $projects]) {
            $client = Client::create(['name' => $clientName, 'color' => $color]);
            $client->contacts()->create(['name' => 'Contacto '.$clientName, 'position' => 'Gerente de marketing', 'is_primary' => true]);

            foreach ($projects as [$projectName, $key, $tasks]) {
                $project = $client->projects()->create([
                    'name' => $projectName,
                    'key' => $key,
                    'status' => ProjectStatus::Active,
                    'color' => $color,
                    'starts_on' => today()->subWeeks(3),
                    'due_on' => today()->addWeeks(4),
                ]);

                foreach ($tasks as [$title, $type, $status, $priority, $dueInDays]) {
                    Task::create([
                        'project_id' => $project->id,
                        'title' => $title,
                        'type' => $type,
                        'status' => $status,
                        'priority' => $priority,
                        'due_on' => $dueInDays === null ? null : today()->addDays($dueInDays),
                        'assignee_id' => $users[$i++ % $users->count()]->id,
                        'reporter_id' => $users->first()->id,
                    ]);
                }
            }
        }
    }
}
