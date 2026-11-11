<?php
namespace Database\Seeders;
use App\Domain\Practice\PracticePolicy;
use App\Models\PracticeRuleVersion;
use Illuminate\Database\Seeder;
final class PracticeRuleSeeder extends Seeder {
    public function run():void {
        $rules=PracticePolicy::DEFAULTS;
        PracticeRuleVersion::firstOrCreate(['version'=>1],['status'=>'published',
            'rules_json'=>$rules,'rules_sha256'=>\App\Services\Practice\PracticeRulesManager::sha($rules),
            'published_at'=>now('UTC')]);
    }
}
