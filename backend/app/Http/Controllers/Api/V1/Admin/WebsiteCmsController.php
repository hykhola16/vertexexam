<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\AuditWriter;
use App\Services\WebsiteCms;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class WebsiteCmsController
{
    public function index(WebsiteCms $cms):JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>$cms->overview()])->header('Cache-Control','no-store');
    }
    public function save(Request $request,WebsiteCms $cms):JsonResponse
    {
        $data=$request->validate(['expected_revision'=>'required|integer|min:0','content'=>'required|array']);
        return response()->json(['ok'=>true,'data'=>$cms->save(
            $data['content'],(int)$data['expected_revision'],(int)$request->user()->id,
            $request->attributes->get('request_id')
        )])->header('Cache-Control','no-store');
    }
    public function publish(Request $request,WebsiteCms $cms):JsonResponse
    {
        $data=$request->validate(['expected_revision'=>'required|integer|min:0','reason'=>'required|string|min:8|max:250']);
        return response()->json(['ok'=>true,'data'=>$cms->publish(
            (int)$data['expected_revision'],(int)$request->user()->id,$data['reason'],
            $request->attributes->get('request_id')
        )])->header('Cache-Control','no-store');
    }
    public function schedule(Request $request,WebsiteCms $cms):JsonResponse
    {
        $data=$request->validate(['expected_revision'=>'required|integer|min:0','reason'=>'required|string|min:8|max:250',
            'scheduled_at'=>['required','date_format:Y-m-d\TH:i:s.v\Z']]);
        $at=CarbonImmutable::createFromFormat('!Y-m-d\TH:i:s.v\Z',$data['scheduled_at'],'UTC');
        if(!$at)throw ValidationException::withMessages(['scheduled_at'=>'Invalid schedule time. Please choose it using the IST date picker.']);
        return response()->json(['ok'=>true,'data'=>$cms->schedule(
            (int)$data['expected_revision'],(int)$request->user()->id,$data['reason'],$at,
            $request->attributes->get('request_id')
        )])->header('Cache-Control','no-store');
    }
    public function cancelSchedule(Request $request,WebsiteCms $cms):JsonResponse
    {
        $data=$request->validate(['expected_revision'=>'required|integer|min:0']);
        return response()->json(['ok'=>true,'data'=>$cms->cancelSchedule(
            (int)$data['expected_revision'],(int)$request->user()->id,$request->attributes->get('request_id')
        )])->header('Cache-Control','no-store');
    }
    public function restore(Request $request,WebsiteCms $cms):JsonResponse
    {
        $data=$request->validate(['version'=>'required|integer|min:1','expected_revision'=>'required|integer|min:0',
            'reason'=>'required|string|min:8|max:250']);
        return response()->json(['ok'=>true,'data'=>$cms->restore(
            (int)$data['version'],(int)$data['expected_revision'],(int)$request->user()->id,$data['reason'],
            $request->attributes->get('request_id')
        )])->header('Cache-Control','no-store');
    }
    public function media(Request $request):JsonResponse
    {
        $items=DB::table('website_cms_media')->whereNull('archived_at')->orderByDesc('id')
            ->paginate(min(100,max(1,(int)$request->input('per_page',30))));
        $items->getCollection()->transform(fn($r)=>[
            'id'=>$r->id,'name'=>$r->name,'url'=>'/storage/'.$r->path,'slot'=>$r->slot,
            'width'=>$r->width,'height'=>$r->height,'bytes'=>$r->bytes,'created_at'=>$r->created_at,
        ]);
        return response()->json(['ok'=>true,'data'=>$items])->header('Cache-Control','no-store');
    }
    public function upload(Request $request,AuditWriter $audit):JsonResponse
    {
        $data=$request->validate([
            'slot'=>['required',Rule::in(['banner-desktop','banner-mobile','section','page','general'])],
            'file'=>'required|file|mimes:png,jpg,jpeg,webp|max:4096',
        ]);
        $file=$data['file'];
        $size=@getimagesize($file->getRealPath());
        if(!$size)throw ValidationException::withMessages(['file'=>'Cannot decode image.']);
        [$w,$h]=$size;
        $ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$size['mime']??'']??null;
        if(!$ext || $w<320 || $h<180 || $w>3000 || $h>3000)
            throw ValidationException::withMessages(['file'=>'Image must be PNG/JPG/WebP, 320–3000px wide and 180–3000px tall.']);
        if(str_starts_with($data['slot'],'banner-') && ($w/$h<1.2 || $w/$h>3.5))
            throw ValidationException::withMessages(['file'=>'Banner aspect ratio must be 1.2–3.5.']);
        $path='website-cms/'.Str::random(40).'.'.$ext;
        if(!$file->storeAs('website-cms',basename($path),'public'))
            throw ValidationException::withMessages(['file'=>'Upload failed. Check public storage permissions.']);
        $id=DB::table('website_cms_media')->insertGetId([
            'path'=>$path,'name'=>(function_exists('mb_substr') ? mb_substr($file->getClientOriginalName(),0,180) : substr($file->getClientOriginalName(),0,180)),
            'mime'=>$size['mime'],'bytes'=>(int)$file->getSize(),'width'=>$w,'height'=>$h,
            'slot'=>$data['slot'],'uploaded_by'=>(int)$request->user()->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $audit->record((int)$request->user()->id,'website.cms.media_uploaded','website_cms_media',(string)$id,
            ['slot'=>$data['slot'],'width'=>$w,'height'=>$h],$request->attributes->get('request_id'));
        return response()->json(['ok'=>true,'data'=>[
            'id'=>$id,'url'=>'/storage/'.$path,'width'=>$w,'height'=>$h,
            'message'=>'Image uploaded. Save Draft and Publish before it is live.',
        ]],201)->header('Cache-Control','no-store');
    }
    public function archive(Request $request,int $media,AuditWriter $audit):JsonResponse
    {
        DB::transaction(function()use($request,$media,$audit):void{
            // Lock content first, then media: same order as the draft save transaction.
            $state=DB::table('website_cms_state')->where('id',1)->lockForUpdate()->first();
            $item=DB::table('website_cms_media')->where('id',$media)->whereNull('archived_at')->lockForUpdate()->first();
            if(!$item)abort(404);
            $needle='/storage/'.$item->path;
            foreach(['draft_json','published_json','scheduled_json'] as $field)
                if($state && str_contains((string)$state->$field,$needle))
                    throw ValidationException::withMessages(['media'=>'Image is still used by a draft, published page or scheduled release.']);
            if(DB::table('website_cms_versions')->where('snapshot_json','like','%'.$needle.'%')->exists())
                throw ValidationException::withMessages(['media'=>'This image belongs to publication history. Preserve it for rollback.']);
            DB::table('website_cms_media')->where('id',$media)->update(['archived_at'=>now(),'updated_at'=>now()]);
            $audit->record((int)$request->user()->id,'website.cms.media_archived','website_cms_media',(string)$media,
                [],$request->attributes->get('request_id'));
        },3);
        // The binary is retained for backup/forensics and may be removed only by a reviewed retention process.
        return response()->json(['ok'=>true,'data'=>['archived'=>true]]);
    }
}
