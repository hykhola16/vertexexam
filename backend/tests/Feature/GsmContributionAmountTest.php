<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GsmContributionAmountTest extends TestCase
{
    use RefreshDatabase;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token=bin2hex(random_bytes(32));
        $accountId=DB::table('gsm_supporter_accounts')->insertGetId([
            'phone_e164'=>'+919876543210','status'=>'active','phone_verified_at'=>now(),
            'last_login_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('gsm_supporter_sessions')->insert([
            'id'=>(string)Str::uuid(),'supporter_account_id'=>$accountId,
            'token_digest'=>hash('sha256',$this->token),'last_seen_at'=>now(),
            'expires_at'=>now()->addDay(),'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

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

    private function prepareDraft(array $directory): void
    {
        $this->withToken($this->token)->putJson('/api/v1/gsm/supporter/draft/location',[
            'district_id'=>$directory['districtId'],'block_id'=>$directory['blockId'],
            'village_group_id'=>$directory['groupId'],
        ])->assertOk();
        $this->withToken($this->token)->postJson('/api/v1/gsm/supporter/draft/details',[
            'supporter_name'=>'Test Supporter','supporter_role'=>'gramvasi',
        ])->assertOk();
    }

    public function test_configured_minimum_amount_is_enforced_server_side(): void
    {
        $directory=$this->directory();
        $this->prepareDraft($directory);
        $this->withToken($this->token)->postJson('/api/v1/gsm/supporter/draft/complete',[
            'agree'=>true,'amount_rupees'=>1499,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('error','MINIMUM_CONTRIBUTION_AMOUNT')
            ->assertJsonPath('minimum_amount_rupees',1500);
        $this->assertDatabaseCount('gsm_contributions',0);
    }

    public function test_higher_total_amount_is_saved_without_double_counting(): void
    {
        $directory=$this->directory();
        $this->prepareDraft($directory);
        $response=$this->withToken($this->token)->postJson('/api/v1/gsm/supporter/draft/complete',[
            'agree'=>true,'amount_rupees'=>2500,
        ])
            ->assertCreated()
            ->assertJsonPath('data.amount_paise',250000);
        $this->assertDatabaseHas('gsm_contributions',[
            'id'=>$response->json('data.registration_id'),'amount_paise'=>250000,'kind'=>'annual_service',
        ]);
    }
}
