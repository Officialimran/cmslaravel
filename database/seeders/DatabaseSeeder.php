<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            SuperAdminSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call(DemoContentSeeder::class);
            $this->call(NavigationSeeder::class);
            $this->call(SiteOptionSeeder::class);
            $this->call(EcommerceDemoSeeder::class);
            $this->call(InventoryDemoSeeder::class);
            $this->call(StoreSetupDemoSeeder::class);
            $this->call(SalesDemoSeeder::class);
            $this->call(AfterSalesDemoSeeder::class);
        }
    }
}
