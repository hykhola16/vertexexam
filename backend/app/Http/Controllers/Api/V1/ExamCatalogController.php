<?php
namespace App\Http\Controllers\Api\V1;
use App\Models\Exam;
use App\Services\Taxonomy\SyllabusPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
final class ExamCatalogController extends Controller {
    public function __construct(private readonly SyllabusPublisher $publisher) {}
    private function readable(Exam $exam):array {
        abort_unless($exam->status==='published',404);
        $s=$this->publisher->published($exam);
        abort_unless($s!==null,404);
        return $s;
    }
    public function index(Request $request):JsonResponse {
        $d=$request->validate(['q'=>'sometimes|string|max:100']);
        $query=Exam::where('status','published')->whereNotNull('published_syllabus_version_id');
        if(isset($d['q']))$query->where('name_en','like','%'.$d['q'].'%');
        $data=[];
        foreach($query->orderBy('sort_order')->orderBy('id')->limit(100)->get() as $exam){
            $s=$this->publisher->published($exam);
            if(!$s)continue;
            $data[]=['id'=>$exam->id,'slug'=>$exam->slug,'name_en'=>$s['syllabus']['exam']['name_en'],
                'name_hi'=>$s['syllabus']['exam']['name_hi'],'version'=>$s['version'],'logo_id'=>$exam->logo_id];
        }
        return response()->json(['ok'=>true,'data'=>$data]);
    }
    /**
     * Registration-only preview catalog. Draft names are public roadmap
     * metadata; syllabus, taxonomy and question data remain unpublished.
     */
    public function registration():JsonResponse {
        $data=[];
        $exams=Exam::whereIn('status',['draft','published'])
            ->orderBy('sort_order')->orderBy('id')->limit(100)->get();
        foreach($exams as $exam){
            $published=$exam->status==='published' && $exam->published_syllabus_version_id
                && ($snapshot=$this->publisher->published($exam))!==null;
            $syllabus=$published?$snapshot['syllabus']['exam']:null;
            $data[]=[
                'id'=>(int)$exam->id,
                'slug'=>$exam->slug,
                'name_en'=>$syllabus['name_en']??$exam->name_en,
                'name_hi'=>$syllabus['name_hi']??$exam->name_hi,
                'status'=>$published?'published':'draft',
                'selectable'=>$published,
                'availability'=>$published?'active':'coming_soon',
            ];
        }
        return response()->json(['ok'=>true,'data'=>$data])
            ->header('Cache-Control','public, max-age=60');
    }
    public function show(Exam $exam):JsonResponse {
        $s=$this->readable($exam);
        return response()->json(['ok'=>true,'data'=>['exam'=>$s['syllabus']['exam'],'version'=>$s['version'],'published_at'=>$s['published_at']]]);
    }
    public function syllabus(Exam $exam):JsonResponse{return response()->json(['ok'=>true,'data'=>$this->readable($exam)]);}
    public function subjects(Exam $exam):JsonResponse {
        $s=$this->readable($exam);
        return response()->json(['ok'=>true,'data'=>$s['syllabus']['subjects'],'version'=>$s['version']]);
    }
    public function topics(Exam $exam,string $subject):JsonResponse {
        $s=$this->readable($exam);
        foreach($s['syllabus']['subjects'] as $row){
            if($row['code']===$subject)return response()->json(['ok'=>true,'data'=>$row['masters'],'version'=>$s['version']]);
        }
        abort(404);
    }
    public function concept(Exam $exam,int $id):JsonResponse {
        $s=$this->readable($exam);
        foreach($s['syllabus']['subjects'] as $subject){foreach($subject['masters'] as $master){
            foreach($master['categories'] as $category){foreach($category['concepts'] as $concept){
                if((int)$concept['id']===$id)return response()->json(['ok'=>true,'data'=>$concept,'version'=>$s['version']]);
            }}
        }}
        abort(404);
    }
}
