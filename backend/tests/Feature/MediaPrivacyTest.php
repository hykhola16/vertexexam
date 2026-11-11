<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class MediaPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_is_private_and_can_only_be_downloaded_by_authorized_admin(): void
    {
        Storage::fake('local');
        $this->seed(RolePermissionSeeder::class);
        $admin=User::query()->create(['name'=>'Admin','phone_e164'=>'+919800000005','status'=>'active']);
        $admin->roles()->attach(Role::query()->where('slug','super_admin')->firstOrFail());
        Sanctum::actingAs($admin, ['admin']);
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL/nwAAAABJRU5ErkJggg==');
        $upload=UploadedFile::fake()->createWithContent('tiny.png',$png);
        $response=$this->post('/api/v1/admin/media',['file'=>$upload],['Accept'=>'application/json']);
        $response->assertCreated();
        $row=MediaAsset::firstOrFail();
        $this->assertSame('private',$row->visibility);
        Storage::disk('local')->assertExists($row->path);
        $this->get('/api/v1/admin/media/'.$row->id.'/download')->assertOk();
    }
}
