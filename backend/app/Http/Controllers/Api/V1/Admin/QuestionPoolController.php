<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\Exam;
use App\Services\Questions\ApprovedQuestionPool;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
final class QuestionPoolController extends Controller {
    public function __construct(private readonly ApprovedQuestionPool $pool){}
    public function index(Request $request,Exam $exam):JsonResponse {
        $d=$request->validate(['syllabus_version_id'=>'required|integer|min:1',
            'pattern_version_id'=>'required|integer|min:1',
            'exam_subject_id'=>'sometimes|integer|min:1','exam_micro_concept_id'=>'sometimes|integer|min:1',
            'difficulty'=>'sometimes|in:easy,medium,hard','search'=>'sometimes|string|max:100','per_page'=>'sometimes|integer|min:1|max:100']);
        try{$query=$this->pool->query($exam,(int)$d['syllabus_version_id'],(int)$d['pattern_version_id'],
            isset($d['exam_subject_id'])?(int)$d['exam_subject_id']:null,
            isset($d['exam_micro_concept_id'])?(int)$d['exam_micro_concept_id']:null,$d['difficulty']??null);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        if(!empty($d['search'])){
            $term=addcslashes(trim($d['search']),"%_\\");
            $query->whereHas('revision',fn($q)=>$q->where('stem_hi','like','%'.$term.'%')
                ->orWhere('stem_en','like','%'.$term.'%'));
        }
        $query->with('revision:id,stem_hi,stem_en');
        return response()->json(['ok'=>true,'data'=>$query->select(['id','question_id','revision_id','exam_id','exam_subject_id',
            'exam_micro_concept_id','effective_difficulty','approved_syllabus_version_id','pattern_version_id'])
            ->orderBy('id')->paginate($d['per_page']??25)]);
    }
}
