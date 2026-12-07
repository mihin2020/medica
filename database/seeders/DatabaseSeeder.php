<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Les événements de modèle restent actifs : ils génèrent les jetons QR et de suivi.
     */
    public function run(): void
    {
        $this->call([
            ReferenceSeeder::class,
            ParkSeeder::class,
            ActivitySeeder::class,
        ]);
    }
}
