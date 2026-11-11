<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\SiteContent;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AdminContentController {
    public function __construct(private readonly AuditWriter $audit){}
    public function index(Request $request):JsonResponse {
        $d=$request->validate(['type'=>'sometimes|in:page,faq,banner,announcement',
            'status'=>'sometimes|in:draft,published,archived','per_page'=>'sometimes|integer|min:1|max:100']);
        $q=SiteContent::query();if(isset($d['type']))$q->where('type',$d['type']);
        if(isset($d['status']))$q->where('status',$d['status']);
        return response()->json(['ok'=>true,'data'=>$q->orderByDesc('id')->paginate($d['per_page']??25)]);
    }
    public function show(SiteContent $content):JsonResponse{return response()->json(['ok'=>true,'data'=>$content]);}
    private function rules(bool $creating):array {
        return ['slug'=>$creating?['required','string','regex:/^[a-z][a-z0-9-]{2,119}$/',Rule::unique('site_contents','slug')]:['prohibited'],
            'type'=>$creating?'required|in:page,faq,banner,announcement':'sometimes|in:page,faq,banner,announcement',
            'title_en'=>$creating?'required|string|max:200':'sometimes|required|string|max:200',
            'title_hi'=>'nullable|string|max:200','body_en'=>'nullable|string|max:50000','body_hi'=>'nullable|string|max:50000',
            'meta_description'=>'nullable|string|max:250'];
    }
    public function create(Request $request):JsonResponse {
        $d=$request->validate($this->rules(true));
        $r=DB::transaction(function()use($request,$d){
            $row=SiteContent::create($d+['status'=>'draft','revision'=>1,'updated_by'=>$request->user()->id]);
            $this->audit->record($request->user()->id,'content.created','site_content',(string)$row->id,['slug'=>$row->slug],$request->attributes->get('request_id'));
            return $row;
        },3);
        return response()->json(['ok'=>true,'data'=>$r],201);
    }
    public function update(Request $request,SiteContent $content):JsonResponse {
        $d=$request->validate(array_merge($this->rules(false),['expected_revision'=>'required|integer|min:1']));
        $r=DB::transaction(function()use($request,$content,$d){
            $row=SiteContent::whereKey($content->id)->lockForUpdate()->firstOrFail();
            if($row->status==='archived')throw ValidationException::withMessages(['content'=>'Archived content cannot be edited.']);
            if($row->revision!==(int)$d['expected_revision'])throw ValidationException::withMessages(['expected_revision'=>'Stale content revision.']);
            unset($d['expected_revision']);$row->fill($d);$row->status='draft';$row->published_at=null;
            $row->revision++;$row->updated_by=$request->user()->id;$row->save();
            $this->audit->record($request->user()->id,'content.edited','site_content',(string)$row->id,['revision'=>$row->revision],$request->attributes->get('request_id'));
            return $row;
        },3);
        return response()->json(['ok'=>true,'data'=>$r]);
    }
    public function publish(Request $request,SiteContent $content):JsonResponse {
        $d=$request->validate(['expected_revision'=>'required|integer|min:1']);
        $r=DB::transaction(function()use($request,$content,$d){
            $row=SiteContent::whereKey($content->id)->lockForUpdate()->firstOrFail();
            if($row->status==='archived')throw ValidationException::withMessages(['content'=>'Archived content cannot be published.']);
            if($row->revision!==(int)$d['expected_revision'])throw ValidationException::withMessages(['expected_revision'=>'Stale content revision.']);
            if(trim((string)$row->title_en)==='' || (trim((string)$row->body_en)==='' && trim((string)$row->body_hi)===''))
                throw ValidationException::withMessages(['content'=>'Title and content body are required.']);
            $snapshot=json_encode($row->only(['slug','type','title_en','title_hi','body_en','body_hi','meta_description']),
                JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
            $publishedAt=now();
            DB::table('site_content_publications')->insert([
                'site_content_id'=>$row->id,'version'=>$row->revision,
                'payload_json'=>$snapshot,'payload_sha256'=>hash('sha256',$snapshot),
                'published_by'=>$request->user()->id,'published_at'=>$publishedAt,
            ]);
            $row->status='published';$row->published_at=$publishedAt;$row->revision++;$row->save();
            $this->audit->record($request->user()->id,'content.published','site_content',(string)$row->id,
                ['slug'=>$row->slug,'revision'=>$row->revision],$request->attributes->get('request_id'));
            return $row;
        },3);
        return response()->json(['ok'=>true,'data'=>$r]);
    }
}
