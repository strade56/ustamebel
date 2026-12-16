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
        // Kuzatuv demo buyurtmalari testlarga aralashmasin (alohida test: OrderDemoSeederTest)
        if (! app()->runningUnitTests()) {
            $this->call(OrderDemoSeeder::class);
        }
    }
}
