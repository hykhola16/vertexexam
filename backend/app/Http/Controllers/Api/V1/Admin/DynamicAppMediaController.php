<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Private admin media staging. Nothing here becomes a public Android asset automatically. */
final class DynamicAppMediaController
{
    private const EXT = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    private function ok(array $data):JsonResponse
    {return response()->json(['ok'=>true,'data'=>$data])->header('Cache-Control','private, no-store');}

    public function index():JsonResponse
    {
        $items=DB::table('app_builder_media')->whereNull('archived_at')->orderByDesc('id')->limit(100)
            ->get(['id','display_name','mime_type','byte_count','pixel_width','pixel_height','sha256','created_at']);
        return $this->ok(['media'=>$items,'publishable'=>false]);
    }

    public function upload(Request $request,AuditWriter $audit):JsonResponse
    {
        $request->validate(['image'=>'required|file|max:2048','name'=>'nullable|string|max:100']);
        $file=$request->file('image');
        if(!$file||!$file->isValid())throw ValidationException::withMessages(['image'=>'Invalid uploaded media.']);
        $mime=$file->getMimeType();
        if(!isset(self::EXT[$mime]))throw ValidationException::withMessages(['image'=>'Only JPEG, PNG and WebP images are allowed. SVG is not allowed.']);
        $info=@getimagesize($file->getRealPath());
        if(!is_array($info)||($info['mime']??'')!==$mime||($info[0]??0)<1||($info[1]??0)<1
            ||$info[0]>4096||$info[1]>4096||$info[0]*$info[1]>16000000){
            throw ValidationException::withMessages(['image'=>'Invalid or oversized image dimensions.']);
        }
        $display=trim((string)$request->input('name',$file->getClientOriginalName()));
        if($display===''||preg_match_all('/./us',$display)>100||preg_match('/[\x00-\x1F\x7F-\x9F]/u',$display))throw ValidationException::withMessages(['name'=>'Invalid media name.']);
        $sum=hash_file('sha256',$file->getRealPath());
        $path='app-builder-media/'.$sum.'-'.bin2hex(random_bytes(8)).'.'.self::EXT[$mime];
        // Files are private on the local disk, never in public/ or shared CDN folders.
        if(!$file->storeAs('app-builder-media',basename($path),'local')){
            throw ValidationException::withMessages(['image'=>'Upload could not be stored.']);
        }
        $actor=(int)$request->user()->id;
        $id=DB::table('app_builder_media')->insertGetId([
            'display_name'=>$display,'private_path'=>$path,'mime_type'=>$mime,
            'byte_count'=>$file->getSize(),'pixel_width'=>$info[0],'pixel_height'=>$info[1],
            'sha256'=>$sum,'uploaded_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $audit->record($actor,'dynamic_app.builder_media_uploaded','app_builder_media',(string)$id,
            ['mime'=>$mime,'bytes'=>$file->getSize(),'sha256'=>$sum],$request->attributes->get('request_id'));
        return $this->ok(['id'=>$id,'name'=>$display,'mimeType'=>$mime,'width'=>$info[0],'height'=>$info[1],
            'status'=>'private_design_asset_only']);
    }

    public function image(int $asset)
    {
        $row=DB::table('app_builder_media')->where('id',$asset)->whereNull('archived_at')->first();
        if(!$row||!in_array($row->mime_type,array_keys(self::EXT),true))abort(404);
        $disk=Storage::disk('local');
        if(!$disk->exists($row->private_path))abort(404);
        return response()->file($disk->path($row->private_path),[
            'Content-Type'=>$row->mime_type,'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff','Content-Disposition'=>'inline',
            'Content-Security-Policy'=>"default-src 'none'; sandbox",
        ]);
    }

    public function archive(int $asset,Request $request,AuditWriter $audit):JsonResponse
    {
        $row=DB::table('app_builder_media')->where('id',$asset)->whereNull('archived_at')->first();
        if(!$row)abort(404);
        $actor=(int)$request->user()->id;
        DB::table('app_builder_media')->where('id',$asset)->whereNull('archived_at')->update([
            'archived_at'=>now(),'archived_by'=>$actor,'updated_at'=>now(),
        ]);
        $audit->record($actor,'dynamic_app.builder_media_archived','app_builder_media',(string)$asset,
            ['sha256'=>$row->sha256],$request->attributes->get('request_id'));
        // Keep the private bytes for audit and for any other deduplicated media row.
        return $this->ok(['id'=>$asset,'archived'=>true]);
    }
}
