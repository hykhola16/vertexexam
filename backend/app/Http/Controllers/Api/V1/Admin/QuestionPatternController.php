<?php
namespace App\Http\Controllers\Api\V1\Admin;
use App\Models\Exam;
use App\Models\ExamQuestionPatternVersion;
use App\Services\Questions\PatternManager;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
final class QuestionPatternController extends Controller {
    public function __construct(private readonly PatternManager $patterns){}
    public function index(Exam $exam):JsonResponse {
        return response()->json(['ok'=>true,'data'=>ExamQuestionPatternVersion::where('exam_id',$exam->id)->orderByDesc('version')->get()]);
    }
    public function store(Request $request,Exam $exam):JsonResponse {
        $data=$request->validate([
            'fifth_option_mode'=>'required|in:none,decline,answer','answer_choice_count'=>'required|integer|in:4,5',
            'correct_marks'=>['required','numeric','between:0,10000','regex:/^-?\d{1,5}(?:\.\d{1,3})?$/'],'wrong_marks'=>['required','numeric','between:-10000,10000','regex:/^-?\d{1,5}(?:\.\d{1,3})?$/'],
            'explicit_skip_marks'=>['required','numeric','between:-10000,10000','regex:/^-?\d{1,5}(?:\.\d{1,3})?$/'],'blank_marks'=>['required','numeric','between:-10000,10000','regex:/^-?\d{1,5}(?:\.\d{1,3})?$/'],
            'source_reference'=>'nullable|string|max:255','source_note'=>'nullable|string|max:4000',
        ]);
        try{$pattern=$this->patterns->draft($exam,$data,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$pattern],201);
    }
    public function discard(Request $request,Exam $exam,int $version):JsonResponse {
        try{$this->patterns->discardDraft($exam,$version,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true]);
    }
    public function publish(Request $request,Exam $exam,int $version):JsonResponse {
        try{$pattern=$this->patterns->publish($exam,$version,$request->user()->id);}
        catch(DomainException $e){return response()->json(['ok'=>false,'error'=>$e->getMessage()],422);}
        return response()->json(['ok'=>true,'data'=>$pattern]);
    }
}
