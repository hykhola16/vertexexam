<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GsmContributionAmountTest extends TestCase
{
    use RefreshDatabase;

    private function directory(): array
    {
        $districtId=DB::table('gsm_districts')->insertGetId([
            'name'=>'Rewari','slug'=>'rewari','active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $blockId=DB::table('gsm_blocks')->insertGetId([
            'district_id'=>$districtId,'name'=>'Khol','slug'=>'khol','active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $groupId=DB::table('gsm_village_groups')->insertGetId([
            'block_id'=>$blockId,'display_name'=>'Test Village','slug'=>'test-village','active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('gsm_villages')->insert([
            'block_id'=>$blockId,'village_group_id'=>$groupId,'name'=>'Test Village','slug'=>'test-village',
            'active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('gsm_settings')->insert([
            'id'=>1,'annual_fee_paise'=>150000,'activation_mode'=>'scheduled','require_student_verification'=>true,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        return compact('districtId','blockId','groupId');
    }

    private function supporterDraft(array $directory): string
    {
        $now=now();
        $accountId=DB::table('gsm_supporter_accounts')->insertGetId([
            'phone_e164'=>'+919876543210','status'=>'active','phone_verified_at'=>$now,
            'last_login_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $token=str_repeat('a',64);
        DB::table('gsm_supporter_sessions')->insert([
            'id'=>(string)Str::uuid(),'supporter_account_id'=>$accountId,
            'token_digest'=>hash('sha256',$token),'last_seen_at'=>$now,
            'expires_at'=>$now->copy()->addDay(),'created_at'=>$now,'updated_at'=>$now,
        ]);
        DB::table('gsm_registration_drafts')->insert([
            'id'=>(string)Str::uuid(),'supporter_account_id'=>$accountId,
            'district_id'=>$directory['districtId'],'block_id'=>$directory['blockId'],
            'village_group_id'=>$directory['groupId'],'supporter_name'=>'Test Supporter',
            'supporter_role'=>'gramvasi','status'=>'details_completed','current_step'=>3,
            'details_completed_at'=>$now,'last_activity_at'=>$now,'created_at'=>$now,'updated_at'=>$now,
        ]);
        return $token;
    }

    public function test_configured_minimum_amount_is_enforced_server_side(): void
    {
        $directory=$this->directory();
        $token=$this->supporterDraft($directory);
        $this->withToken($token)->postJson('/api/v1/gsm/supporter/draft/complete',[
            'amount_rupees'=>1499,'agree'=>true,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error','MINIMUM_CONTRIBUTION_AMOUNT')
            ->assertJsonPath('minimum_amount_rupees',1500);
        $this->assertDatabaseCount('gsm_contributions',0);
    }

    public function test_higher_total_amount_is_saved_without_double_counting(): void
    {
        $directory=$this->directory();
        $token=$this->supporterDraft($directory);
        $response=$this->withToken($token)->postJson('/api/v1/gsm/supporter/draft/complete',[
            'amount_rupees'=>2500,'agree'=>true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.amount_paise',250000);
        $this->assertDatabaseHas('gsm_contributions',[
            'id'=>$response->json('data.registration_id'),'amount_paise'=>250000,'kind'=>'annual_service',
        ]);
    }
}
