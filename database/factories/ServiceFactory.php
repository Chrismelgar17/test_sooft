<?php

namespace Database\Factories;

use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

class ServiceFactory extends Factory
{
    protected $model = Service::class;

    public function definition(): array
    {
        return [
            'name'                  => $this->faker->words(2, true),
            'description'           => $this->faker->sentence(),
            'price'                 => $this->faker->randomFloat(2, 1, 200),
            'is_available'          => true,
            'depends_on_product_id' => null,
        ];
    }

    public function unavailable(): static
    {
        return $this->state(['is_available' => false]);
    }
}
