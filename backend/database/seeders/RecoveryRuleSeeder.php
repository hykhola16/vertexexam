<?php
namespace Database\Seeders;
use App\Domain\Recovery\RecoveryRules;
use App\Models\RecoveryRuleVersion;
use Illuminate\Database\Seeder;
final class RecoveryRuleSeeder extends Seeder {
    public function run():void {
        RecoveryRuleVersion::firstOrCreate(['version'=>1],['status'=>'published',
            'rules_json'=>RecoveryRules::DEFAULTS,'rules_sha256'=>RecoveryRules::sha(RecoveryRules::DEFAULTS),
            'published_at'=>now('UTC')]);
    }
}
