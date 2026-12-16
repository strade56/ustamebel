<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            CatalogSeeder::class,
            SettingsSeeder::class,
            DemoSeeder::class,
            MarketSeeder::class,
        ]);
    }
}
