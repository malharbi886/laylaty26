<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class FoundationSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ActivitySeeder::class, TaskTemplateSeeder::class]);
    }
}
