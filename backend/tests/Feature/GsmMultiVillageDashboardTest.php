<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GsmMultiVillageDashboardTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private int $accountId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token=bin2hex(random_bytes(32));
        $phone='+919'.str_pad((string)random_int(100000000,999999999),9,'0',STR_PAD_LEFT);
        $this->accountId=DB::table('gsm_supporter_accounts')->insertGetId([
            'phone_e164'=>$phone,'status'=>'active','phone_verified_at'=>now(),
            'last_login_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('gsm_supporter_sessions')->insert([
            'id'=>(string)Str::uuid(),'supporter_account_id'=>$this->accountId,
            'token_digest'=>hash('sha256',$this->token),'last_seen_at'=>now(),
            'expires_at'=>now()->addDay(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('gsm_settings')->updateOrInsert(['id'=>1],[
            'annual_fee_paise'=>150000,'activation_mode'=>'immediate',
            'require_student_verification'=>true,'updated_at'=>now(),
        ]);
    }

    private function village(string $name,string $slug): array
    {
        $slug.='-'.strtolower(Str::random(8));
        $districtId=DB::table('gsm_districts')->where('slug','rewari')->value('id');
        if(!$districtId)$districtId=DB::table('gsm_districts')->insertGetId([
            'name'=>'Rewari','slug'=>'rewari','active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $blockId=DB::table('gsm_blocks')->where('district_id',$districtId)->where('slug','khol')->value('id');
        if(!$blockId)$blockId=DB::table('gsm_blocks')->insertGetId([
            'district_id'=>$districtId,'name'=>'Khol','slug'=>'khol','active'=>true,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $groupId=DB::table('gsm_village_groups')->insertGetId([
            'block_id'=>$blockId,'display_name'=>$name,'slug'=>$slug,'active'=>true,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('gsm_villages')->insert([
            'block_id'=>$blockId,'village_group_id'=>$groupId,'name'=>$name,'slug'=>$slug,
            'active'=>true,'created_at'=>now(),'updated_at'=>now(),
        ]);
        return compact('districtId','blockId','groupId');
    }

    private function paidContribution(int $groupId,string $name='GSM Supporter'): string
    {
        $id=(string)Str::uuid();
        DB::table('gsm_contributions')->insert([
            'id'=>$id,'supporter_account_id'=>$this->accountId,'village_group_id'=>$groupId,
            'supporter_name'=>$name,'supporter_role'=>'gramvasi','phone'=>'9876543210',
            'email'=>'supporter@example.com','secret_hash'=>hash('sha256',Str::random(64)),
            'amount_paise'=>150000,'kind'=>'annual_service','status'=>'paid','paid_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        return $id;
    }

    public function test_dashboard_lists_each_paid_village_with_its_own_activation_and_assets(): void
    {
        $first=$this->village('Village One','village-one');
        $second=$this->village('Village Two','village-two');
        $firstContribution=$this->paidContribution($first['groupId']);
        $secondContribution=$this->paidContribution($second['groupId']);
        DB::table('gsm_coverages')->insert([
            ['village_group_id'=>$first['groupId'],'funding_contribution_id'=>$firstContribution,'status'=>'active',
                'starts_at'=>now(),'expires_at'=>now()->addYear(),'created_at'=>now(),'updated_at'=>now()],
            ['village_group_id'=>$second['groupId'],'funding_contribution_id'=>$secondContribution,'status'=>'pending_campaign',
                'starts_at'=>null,'expires_at'=>null,'created_at'=>now(),'updated_at'=>now()],
        ]);

        $this->withToken($this->token)->getJson('/api/v1/gsm/supporter/dashboard')
            ->assertOk()->assertJsonPath('data.can_add_village',true)
            ->assertJsonPath('data.active_villages',1)
            ->assertJsonCount(2,'data.contributions')
            ->assertJsonFragment(['village'=>'Village One','block'=>'Khol','district'=>'Rewari',
                'activation_status'=>'active','assets_ready'=>true])
            ->assertJsonFragment(['village'=>'Village Two','activation_status'=>'pending_campaign',
                'assets_ready'=>true]);
    }

    public function test_returning_supporter_can_add_another_village_without_reentering_profile(): void
    {
        $first=$this->village('Village One','village-one');
        $second=$this->village('Village Two','village-two');
        $this->paidContribution($first['groupId'],'Existing Supporter');

        $draft=$this->withToken($this->token)->putJson('/api/v1/gsm/supporter/draft/location',[
            'district_id'=>$second['districtId'],'block_id'=>$second['blockId'],
            'village_group_id'=>$second['groupId'],
        ])->assertOk()->assertJsonPath('data.status','details_completed')
            ->assertJsonPath('data.supporter_name','Existing Supporter')->json('data');

        $created=$this->withToken($this->token)->postJson('/api/v1/gsm/supporter/draft/complete',[
            'amount_rupees'=>1500,'agree'=>true,
        ])->assertCreated()->json('data');

        $this->assertDatabaseHas('gsm_contributions',[
            'id'=>$created['registration_id'],'gsm_draft_id'=>$draft['id'],
            'supporter_account_id'=>$this->accountId,'village_group_id'=>$second['groupId'],
            'supporter_name'=>'Existing Supporter','amount_paise'=>150000,
        ]);
    }

    public function test_same_supporter_cannot_accidentally_pay_for_the_same_village_twice(): void
    {
        $village=$this->village('Village One','village-one');
        $this->paidContribution($village['groupId']);
        $this->withToken($this->token)->putJson('/api/v1/gsm/supporter/draft/location',[
            'district_id'=>$village['districtId'],'block_id'=>$village['blockId'],
            'village_group_id'=>$village['groupId'],
        ])->assertOk();

        $this->withToken($this->token)->postJson('/api/v1/gsm/supporter/draft/complete',[
            'amount_rupees'=>1500,'agree'=>true,
        ])->assertConflict()->assertJsonPath('error','This village is already added to your GSM dashboard.');
    }
}
