<?php
namespace Database\Seeders;
use App\Domain\Weakness\WeaknessEstimator;
use App\Services\Weakness\WeaknessRulesManager;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class WeaknessEngineSeeder extends Seeder {
    public function run():void {
        $rules=WeaknessEstimator::DEFAULTS;
        DB::table('weakness_engine_versions')->insertOrIgnore([
            'version'=>1,'status'=>'published','rules_json'=>json_encode($rules,JSON_THROW_ON_ERROR),
            'rules_sha256'=>WeaknessRulesManager::fingerprint($rules),
            'published_at'=>now('UTC'),'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
    }
}
