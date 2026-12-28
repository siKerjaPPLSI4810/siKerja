<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            JobseekerSprint1Seeder::class,
            CompanyJobSprint1Seeder::class,
            CompanyWorkerSalarySprint2Seeder::class,
            GovernmentWorkforceMappingSeeder::class,
            ComplianceDemoSeeder::class,
        ]);
    }
}
