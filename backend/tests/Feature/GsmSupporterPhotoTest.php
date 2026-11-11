<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class GsmSupporterPhotoTest extends TestCase
{
    use RefreshDatabase;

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
        $payload['supporter_photo']=UploadedFile::fake()->image('supporter.jpg',300,300)->size(250);

        $response=$this->post('/api/v1/gsm/register',$payload)->assertCreated();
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
        $payload['supporter_photo']=UploadedFile::fake()->create('document.pdf',50,'application/pdf');

        $this->post('/api/v1/gsm/register',$payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supporter_photo');
        $this->assertDatabaseCount('gsm_contributions',0);
    }
}
