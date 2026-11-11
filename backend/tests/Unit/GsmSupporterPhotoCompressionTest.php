<?php

namespace Tests\Unit;

use App\Services\Gsm\GsmSupporterPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class GsmSupporterPhotoCompressionTest extends TestCase
{
    public function test_large_valid_photo_is_converted_to_private_webp_under_three_megabytes(): void
    {
        Storage::fake('local');
        $upload=UploadedFile::fake()->image('large-supporter.jpg',3000,2400)->size(10 * 1024);

        $stored=(new GsmSupporterPhoto())->store($upload,'00000000-0000-4000-8000-000000000001');

        $this->assertSame('image/webp',$stored['mime']);
        $this->assertLessThanOrEqual(3 * 1024 * 1024,$stored['size']);
        Storage::disk('local')->assertExists($stored['path']);
    }
}
