<?php

namespace Database\Factories;

use App\Enums\LinkIcon;
use App\Models\LinkPageLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LinkPageLink>
 */
class LinkPageLinkFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'url' => 'https://'.fake()->domainName().'/'.fake()->slug(2),
            'icon' => LinkIcon::Link,
            'position' => 0,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
