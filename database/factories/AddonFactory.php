<?php

namespace Database\Factories;

use App\Models\Addon;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Addon> */
class AddonFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Sample extra '.fake()->unique()->numberBetween(1, 99999);

        return ['name' => $name, 'slug' => str($name)->slug()->toString(), 'icon' => 'cooler'];
    }
}
