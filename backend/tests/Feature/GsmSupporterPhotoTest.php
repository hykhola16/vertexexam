<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class GsmSupporterPhotoTest extends TestCase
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

    private function payload(): array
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

        return [
            'district_id'=>$districtId,'block_id'=>$blockId,'village_group_id'=>$groupId,
            'supporter_name'=>'Photo Supporter','supporter_role'=>'gramvasi','phone'=>'9876543210',
            'agree'=>'1','amount_rupees'=>'1500',
        ];
    }

    public function test_supporter_photo_is_validated_and_stored_privately(): void
    {
        Storage::fake('local');
        $payload=$this->payload();
        $this->withToken($this->token)->putJson('/api/v1/gsm/supporter/draft/location',[
            'district_id'=>$payload['district_id'],'block_id'=>$payload['block_id'],
            'village_group_id'=>$payload['village_group_id'],
        ])->assertOk();
        $this->withToken($this->token)->post('/api/v1/gsm/supporter/draft/details',[
            'supporter_name'=>$payload['supporter_name'],'supporter_role'=>$payload['supporter_role'],
            'supporter_photo'=>UploadedFile::fake()->image('supporter.jpg',300,300)->size(250),
        ])->assertOk();
        $response=$this->withToken($this->token)->postJson('/api/v1/gsm/supporter/draft/complete',[
            'agree'=>true,'amount_rupees'=>1500,
        ])->assertCreated();
        $row=DB::table('gsm_contributions')->where('id',$response->json('data.registration_id'))->first();

        $this->assertSame('image/webp',$row->supporter_photo_mime);
        $this->assertNotNull($row->supporter_photo_path);
        $this->assertLessThanOrEqual(3 * 1024 * 1024,$row->supporter_photo_size);
        Storage::disk('local')->assertExists($row->supporter_photo_path);
    }

    public function test_non_image_supporter_upload_is_rejected(): void
    {
        Storage::fake('local');
        $payload=$this->payload();
        $this->withToken($this->token)->putJson('/api/v1/gsm/supporter/draft/location',[
            'district_id'=>$payload['district_id'],'block_id'=>$payload['block_id'],
            'village_group_id'=>$payload['village_group_id'],
        ])->assertOk();
        $this->withToken($this->token)->post('/api/v1/gsm/supporter/draft/details',[
            'supporter_name'=>$payload['supporter_name'],'supporter_role'=>$payload['supporter_role'],
            'supporter_photo'=>UploadedFile::fake()->create('document.pdf',50,'application/pdf'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supporter_photo');
        $this->assertDatabaseCount('gsm_contributions',0);
    }
}
