<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Los roles los crea una migración. Los datos de demostración solo se
     * crean con DemoSeeder, y solo en local.
     */
    public function run(): void
    {
        if (app()->isLocal()) {
            $this->call(DemoSeeder::class);
        }
    }
}
