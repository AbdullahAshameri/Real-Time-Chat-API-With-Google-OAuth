<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        // استدعاء السيدرز الخاصة بالـ users و messages
        $this->call([
            UserSeeder::class,
            MessageSeeder::class,
        ]);
    }
}
