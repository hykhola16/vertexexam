<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    private function payload(array $directory,int $amount): array
    {
        return [
            'district_id'=>$directory['districtId'],'block_id'=>$directory['blockId'],
            'village_group_id'=>$directory['groupId'],'supporter_name'=>'Test Supporter',
            'supporter_role'=>'gramvasi','phone'=>'9876543210','agree'=>true,'amount_rupees'=>$amount,
        ];
    }

    public function test_configured_minimum_amount_is_enforced_server_side(): void
    {
        $directory=$this->directory();
        $this->postJson('/api/v1/gsm/register',$this->payload($directory,1499))
            ->assertUnprocessable()
            ->assertJsonPath('error','MINIMUM_CONTRIBUTION_AMOUNT')
            ->assertJsonPath('minimum_amount_rupees',1500);
        $this->assertDatabaseCount('gsm_contributions',0);
    }

    public function test_higher_total_amount_is_saved_without_double_counting(): void
    {
        $directory=$this->directory();
        $response=$this->postJson('/api/v1/gsm/register',$this->payload($directory,2500))
            ->assertCreated()
            ->assertJsonPath('data.amount_paise',250000)
            ->assertJsonPath('data.kind','annual_service');
        $this->assertDatabaseHas('gsm_contributions',[
            'id'=>$response->json('data.registration_id'),'amount_paise'=>250000,'kind'=>'annual_service',
        ]);
    }
}
