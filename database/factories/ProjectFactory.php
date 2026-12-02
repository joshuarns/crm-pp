<?php

namespace Database\Factories;

use App\Enums\ProjectStatus;
use App\Models\Client;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'company_id' => fn (array $attributes) => Client::withoutGlobalScopes()->find($attributes['client_id'])->company_id,
            'name' => Str::title(fake()->words(2, true)),
            'key' => Str::upper(fake()->unique()->lexify('???')),
            'description' => fake()->sentence(),
            'status' => ProjectStatus::Active,
            'color' => '#4f46e5',
        ];
    }
}
