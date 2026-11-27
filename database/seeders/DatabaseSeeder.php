<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([AccessSeeder::class, StatusSeeder::class, ClientProjectMastersSeeder::class, ErrorLogMastersSeeder::class, QueueMastersSeeder::class, SiteSeeder::class]);
    }
}
