<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_palette_is_rendered_in_the_layout(): void
    {
        $this->actingAs($this->userWithRole('colaborador'))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Buscar…');
    }

    public function test_finds_tasks_projects_and_companies(): void
    {
        $user = $this->userWithRole('colaborador');
        $client = Client::factory()->create(['name' => 'Mantelek']);
        $project = Project::factory()->for($client)->create(['name' => 'Página Mantelek', 'key' => 'MTK']);
        $task = $project->tasks()->create(['title' => 'Banner Mantelek navidad']);
        $project->tasks()->create(['title' => 'Otra cosa']);

        $results = Volt::actingAs($user)->test('search.palette')
            ->set('query', 'mantelek')
            ->assertSee(['Banner Mantelek navidad', 'Página Mantelek', 'MTK-1'])
            ->assertDontSee('Otra cosa')
            ->instance()->results();

        $this->assertSame(['Tareas', 'Proyectos', 'Empresas'], array_values(array_unique(array_column($results, 'type'))));
        $this->assertSame(route('tasks.show', $task), $results[0]['url']);
        $this->assertSame(route('clients.show', $client), end($results)['url']);
    }

    public function test_finds_task_by_key(): void
    {
        $user = $this->userWithRole('colaborador');
        $project = Project::factory()->for(Client::factory())->create(['key' => 'WEB']);
        $project->tasks()->create(['title' => 'Primera']);
        $second = $project->tasks()->create(['title' => 'Segunda']);

        $results = Volt::actingAs($user)->test('search.palette')
            ->set('query', 'web-2')
            ->instance()->results();

        $this->assertSame('Segunda', $results[0]['label']);
        $this->assertSame(route('tasks.show', $second), $results[0]['url']);
    }

    public function test_short_queries_and_wildcards_return_nothing(): void
    {
        $user = $this->userWithRole('colaborador');
        Project::factory()->for(Client::factory())->create()->tasks()->create(['title' => 'Algo']);

        $component = Volt::actingAs($user)->test('search.palette');

        $this->assertSame([], $component->set('query', 'a')->instance()->results());
        $this->assertSame([], $component->set('query', '%%')->instance()->results());
    }
}
