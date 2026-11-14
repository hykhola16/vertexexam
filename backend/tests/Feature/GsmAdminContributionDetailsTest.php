<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class GsmAdminContributionDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_contribution_list_contains_complete_supporter_and_location_details(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $admin=User::create([
            'name'=>'GSM Admin','phone_e164'=>'+919850000190','status'=>'active','phone_verified_at'=>now(),
        ]);
        $admin->roles()->attach(Role::where('slug','super_admin')->firstOrFail());
        Sanctum::actingAs($admin,['admin']);

        $districtId=DB::table('gsm_districts')->insertGetId([
            'name'=>'Rewari','slug'=>'rewari','active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $blockId=DB::table('gsm_blocks')->insertGetId([
            'district_id'=>$districtId,'name'=>'Khol','slug'=>'khol','active'=>true,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $groupId=DB::table('gsm_village_groups')->insertGetId([
            'block_id'=>$blockId,'display_name'=>'Majra Village','slug'=>'majra-village','active'=>true,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $id=(string)Str::uuid();
        DB::table('gsm_contributions')->insert([
            'id'=>$id,'village_group_id'=>$groupId,'supporter_name'=>'Amit Kumar',
            'supporter_role'=>'gramvasi','phone'=>'9876543210','email'=>'amit@example.test',
            'secret_hash'=>hash('sha256','contribution-test-secret'),'public_recognition_consent'=>true,
            'amount_paise'=>150000,'kind'=>'annual_service','status'=>'paid','paid_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);

        $this->getJson('/api/v1/admin/gsm/contributions')
            ->assertOk()
            ->assertJsonPath('data.data.0.id',$id)
            ->assertJsonPath('data.data.0.supporter_name','Amit Kumar')
            ->assertJsonPath('data.data.0.phone','9876543210')
            ->assertJsonPath('data.data.0.email','amit@example.test')
            ->assertJsonPath('data.data.0.village','Majra Village')
            ->assertJsonPath('data.data.0.block','Khol')
            ->assertJsonPath('data.data.0.district','Rewari')
            ->assertJsonPath('data.data.0.supporter_role','gramvasi');
    }
}
