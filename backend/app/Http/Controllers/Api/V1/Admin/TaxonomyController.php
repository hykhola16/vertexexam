<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\Exam;
use App\Services\Taxonomy\TaxonomyWriter;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
final class TaxonomyController extends Controller {
    public function __construct(private readonly TaxonomyWriter $writer) {}
    private function check(string $level):void {abort_unless(in_array($level,['subjects','masters','categories','concepts'],true),404);}
    private function normalizeLegacyName(Request $request):void {
        if($request->filled('name'))return;
        $legacy=$request->input('name_en') ?: $request->input('name_hi');
        if(is_string($legacy) && trim($legacy)!=='')$request->merge(['name'=>$legacy]);
    }
    public function index(Exam $exam,string $level):JsonResponse {
        $this->check($level);
        return response()->json(['ok'=>true,'data'=>$this->writer->list($exam,$level)]);
    }
    private function rules(string $level,bool $create):array {
        $req=$create?'required':'sometimes';
        $rules=[
            // A single original-language Name; Hindi or English, never mandatory translation.
            'name'=>[$req,'string','max:160'],
            'weight_bps'=>[$level==='subjects'?$req:'sometimes','integer','min:0','max:10000'],
            'sort_order'=>'sometimes|integer|min:0|max:100000','is_active'=>'sometimes|boolean',
        ];
        if($create){
            $rules['code']=['required','string','max:80','regex:/^[a-z][a-z0-9_-]{1,79}$/'];
            if($level!=='subjects')$rules['parent_id']='required|integer|min:1';
        }else{$rules['revision']='required|integer|min:1';}
        if($level==='subjects'){
            $rules+=['catalog_subject_id'=>['nullable','integer',Rule::exists('subject_catalog','id')],
                // Difficulty policy is server-owned: fixed 20 / 50 / 30.

                'expected_time_seconds'=>'nullable|integer|min:10|max:7200'];
        }
        return $rules;
    }
    public function store(Request $request,Exam $exam,string $level):JsonResponse {
        $this->check($level);$this->normalizeLegacyName($request);$d=$request->validate($this->rules($level,true));
        if($level!=='subjects')$d['weight_bps']=0; // DB-compatible draft placeholder; publish computes effective weights.
        try{$record=$this->writer->create($exam,$level,$d,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$record],201);
    }
    public function update(Request $request,Exam $exam,string $level,int $id):JsonResponse {
        $this->check($level);$this->normalizeLegacyName($request);$d=$request->validate($this->rules($level,false));
        try{$record=$this->writer->update($exam,$level,$id,$d,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],$e->getMessage()==='STALE_REVISION'?409:422);}
        return response()->json(['ok'=>true,'data'=>$record]);
    }
    public function destroy(Request $request,Exam $exam,string $level,int $id):JsonResponse {
        $this->check($level);
        try{$this->writer->delete($exam,$level,$id,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],$e->getMessage()==='SUBJECT_HAS_QUESTIONS'?409:422);}
        return response()->json(['ok'=>true,'data'=>['deleted'=>true]]);
    }
}
