<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void { $this->call(RolePermissionSeeder::class); $this->call(BillingPlanSeeder::class); $this->call(WeaknessEngineSeeder::class); $this->call(PracticeRuleSeeder::class); $this->call(RecoveryRuleSeeder::class); $this->call(GsmDistrictSeeder::class); }
}
