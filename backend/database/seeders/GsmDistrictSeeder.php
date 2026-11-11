<?php
namespace Database\Seeders;
use App\Services\Gsm\GsmPolicy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
final class GsmDistrictSeeder extends Seeder {
    public function run():void {
        // 23 districts including Hansi (official hansi.haryana.gov.in, formed 22 Dec 2025).
        $districts=['Ambala','Bhiwani','Charkhi Dadri','Faridabad','Fatehabad','Gurugram','Hansi','Hisar','Jhajjar','Jind','Kaithal','Karnal','Kurukshetra','Mahendragarh','Nuh','Palwal','Panchkula','Panipat','Rewari','Rohtak','Sirsa','Sonipat','Yamunanagar'];
        foreach($districts as $name)DB::table('gsm_districts')->updateOrInsert(['slug'=>GsmPolicy::slug($name)],['name'=>$name,'active'=>true,'updated_at'=>now()]);
        DB::table('gsm_settings')->updateOrInsert(['id'=>1],['annual_fee_paise'=>100000,'activation_mode'=>'scheduled','scheduled_start_at'=>'2027-01-01 00:00:00','require_student_verification'=>true,'updated_at'=>now()]);
    }
}
