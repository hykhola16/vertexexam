<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\SiteContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
final class PublicContentController {
    public function show(string $slug):JsonResponse {
        // Publish immutable revisions. A new draft does not unpublish the last approved text.
        $content=SiteContent::query()->where('slug',$slug)->firstOrFail();
        $release=DB::table('site_content_publications')->where('site_content_id',$content->id)
            ->orderByDesc('id')->first();abort_unless($release,404);
        abort_unless(hash_equals($release->payload_sha256,hash('sha256',$release->payload_json)),409,
            'Published content integrity error.');
        $snapshot=json_decode($release->payload_json,true,512,JSON_THROW_ON_ERROR);
        return response()->json(['ok'=>true,'data'=>$snapshot+['published_at'=>$release->published_at,'version'=>$release->version]]);
    }
}
