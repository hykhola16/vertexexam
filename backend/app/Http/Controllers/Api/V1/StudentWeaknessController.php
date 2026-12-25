<?php
namespace App\Http\Controllers\Api\V1;
use App\Jobs\RecomputeStudentWeakness;
use App\Domain\Practice\{PracticePlan,PracticePolicy};
use App\Services\Practice\PracticeRulesManager;
use App\Models\{Exam,ExamSubject,WeaknessAnalysisRun};
use App\Services\Weakness\WeaknessAnalysisService;
use DomainException;
use Illuminate\Http\{Request,JsonResponse};
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

/** Student reads are owner-scoped from auth context; never accept a client-provided user_id. */
final class StudentWeaknessController extends Controller {
    public function __construct(private readonly WeaknessAnalysisService $engine){}
    /** Build the same subject-level mastery contract consumed by web and Android. */
    private function subjectSummaries(array $profiles,Exam $exam):array {
        $groups=[];
        foreach($profiles as $profile){
            $subjectId=(int)($profile['subject_id']??0);
            if($subjectId<1)continue;
            $groups[$subjectId]??=['subject_id'=>$subjectId,'concepts'=>0,'assessed'=>0,
                'critical'=>0,'high'=>0,'moderate'=>0,'unknown'=>0,'strong'=>0,
                'mastery_values'=>[],'confidence_values'=>[]];
            $groups[$subjectId]['concepts']++;
            $severity=(string)($profile['severity']??'unknown');
            if(isset($groups[$subjectId][$severity]))$groups[$subjectId][$severity]++;
            if(($profile['evidence_status']??'')==='sufficient')$groups[$subjectId]['assessed']++;
            // Prior-only estimates are useful internally for ranking, but they
            // must not be presented as measured subject mastery/confidence.
            if(($profile['evidence_status']??'')==='sufficient'){
                if(is_numeric($profile['mastery_bps']??null))$groups[$subjectId]['mastery_values'][]=(int)$profile['mastery_bps'];
                if(is_numeric($profile['confidence_bps']??null))$groups[$subjectId]['confidence_values'][]=(int)$profile['confidence_bps'];
            }
        }
        if(!$groups)return [];
        $names=ExamSubject::where('exam_id',$exam->id)->whereIn('id',array_keys($groups))
            ->get(['id','name_en','name_hi'])->keyBy('id');
        $rows=[];
        foreach($groups as $id=>$group){
            $subject=$names->get($id);
            $group['name_en']=$subject?->name_en;
            $group['name_hi']=$subject?->name_hi;
            $m=$group['mastery_values'];$c=$group['confidence_values'];
            $group['mastery_bps']=$m? (int)round(array_sum($m)/count($m)):null;
            $group['confidence_bps']=$c? (int)round(array_sum($c)/count($c)):null;
            unset($group['mastery_values'],$group['confidence_values']);
            $rows[]=$group;
        }
        usort($rows,static fn($a,$b)=>($a['mastery_bps']??10001)<=>($b['mastery_bps']??10001));
        return $rows;
    }
    private function respond(Request $r,Exam $exam,?string $section=null,?int $concept=null):JsonResponse {
        try{$result=$section==='practice_input'
                ?$this->engine->practiceReport((int)$r->user()->id,$exam)
                :$this->engine->report((int)$r->user()->id,$exam);
            if($result['status']!=='ready'){
                $this->schedule((int)$r->user()->id,(int)$exam->id);
                return response()->json(['ok'=>true,'data'=>$result],202);
            }
            $data=$result['data'];
            $weaknessRules=app(\App\Services\Weakness\WeaknessRulesManager::class)->active()->rules_json;
            $result['data']['evidence_requirements']=[
                'independent_questions'=>(int)$weaknessRules['minimum_independent_questions'],
                'distinct_tests'=>(int)$weaknessRules['minimum_distinct_tests'],
            ];
            $premium=app(\App\Services\Billing\Entitlements::class)->active((int)$r->user()->id);
            if(!$premium){
                // Never leak concept-level weakness evidence, priorities or practice targets to Free tier.
                if(in_array($section,['concept','concepts','priorities','practice_input','progress','subjects'],true))
                    return response()->json(['ok'=>false,'error'=>'PREMIUM_REQUIRED_FOR_WEAKNESS_DETAILS'],403);
                $groups=[];
                foreach(($data['profiles']??[]) as $p){
                    $sid=(int)($p['subject_id']??0);
                    if($sid<=0 || ($p['evidence_status']??'')!=='sufficient')continue;
                    $groups[$sid]??=['subject_id'=>$sid,'correct'=>0,'wrong'=>0];
                    $groups[$sid]['correct']+=(int)($p['correct']??0);
                    $groups[$sid]['wrong']+=(int)($p['wrong']??0);
                }
                $preview=[];
                foreach($groups as $g){
                    $den=$g['correct']+$g['wrong'];
                    if($den>0){$preview[]=['subject_id'=>$g['subject_id'],
                        'accuracy_pct'=>round(100*$g['correct']/$den,1),'graded_count'=>$den];}
                }
                if($preview){
                    $subjectNames=\App\Models\ExamSubject::where('exam_id',$exam->id)
                        ->whereIn('id',array_column($preview,'subject_id'))->get(['id','name_hi','name_en'])->keyBy('id');
                    foreach($preview as &$entry){
                        $subject=$subjectNames->get($entry['subject_id']);
                        $entry['name_hi']=$subject?->name_hi;
                        $entry['name_en']=$subject?->name_en;
                    }
                    unset($entry);
                }
                usort($preview,static fn($a,$b)=>$a['accuracy_pct']<=>$b['accuracy_pct']);
                $count=app(\App\Services\Billing\FreePremiumPolicy::class)->limit('free_weak_subjects',1);
                $result['data']=['limited'=>true,'profiles'=>[],
                    'weak_subject_preview'=>array_slice($preview,0,$count),
                    'concept_count'=>count($data['profiles']??[]),
                    'upgrade_required'=>true];
                return response()->json(['ok'=>true,'data'=>$result]);
            }
            // Keep the subject-wise score in the base report so every client
            // renders the same dashboard without a second, optional request.
            $result['data']['subjects']=$this->subjectSummaries($data['profiles']??[],$exam);
            if($section==='concept'){
                $match=null;
                foreach($data['profiles'] as $p)if($p['id']===$concept){$match=$p;break;}
                abort_unless($match!==null,404);
                $result['data']=['concept'=>$match,'method'=>$data['method'],
                    'evidence_requirements'=>$result['data']['evidence_requirements']];
            }elseif($section==='subjects'){
                $result['data']=['subjects'=>$result['data']['subjects'],'method'=>$data['method']];
            }elseif($section==='priorities'){
                $priorities=array_values(array_filter($data['profiles'],fn($p)=>$p['severity']!=='strong'));
                // Surface diagnosed weaknesses before coverage gaps. Unknown
                // concepts remain actionable, but must not look like confirmed weakness.
                usort($priorities,static function($a,$b){
                    $aGroup=($a['evidence_status']??'')==='sufficient'?0:1;
                    $bGroup=($b['evidence_status']??'')==='sufficient'?0:1;
                    return [$aGroup,-(int)($a['priority_bps']??0),(int)($a['id']??0)]
                        <=>[$bGroup,-(int)($b['priority_bps']??0),(int)($b['id']??0)];
                });
                $result['data']=['priorities'=>array_slice($priorities,0,20),'method'=>$data['method']];
            }elseif($section==='concepts'){
                $page=max(1,min(10000,(int)$r->query('page',1)));
                $size=max(1,min(50,(int)$r->query('per_page',25)));
                $result['data']=['concepts'=>array_slice($data['profiles'],($page-1)*$size,$size),
                    'page'=>$page,'per_page'=>$size,'total'=>count($data['profiles'])];
            }elseif($section==='practice_input'){
                $rules=app(PracticeRulesManager::class)->active()->rules_json;
                $count=(int)$rules['default_questions'];
                $bps=(int)$rules['mixed_weakness_bps'];
                $stage=PracticePlan::stage($data['profiles'],(int)($data['data_quality']['released_result_revisions']??0));
                $target=match($stage){
                    'initial'=>array_sum(array_slice(PracticePlan::initialBudgets($count,$bps),0,2)),
                    'syllabus'=>0,
                    default=>PracticePolicy::budgets($count,$bps)['weakness'],
                };
                $result['data']=['exam_id'=>(int)$exam->id,'syllabus_version_id'=>$result['syllabus_version_id'],
                    'weakness_run_id'=>$result['run_id'],'engine_version'=>$result['engine_version'],
                    'source_sha256'=>$result['source_sha256'],
                    'analysis_stage'=>$stage,'default_question_count'=>$count,'targeted_question_budget'=>$target,
                    'coverage_revision_budget'=>$count-$target,
                    'concept_candidates'=>array_map(static fn($p)=>[
                        'practice_group'=>PracticePlan::lane($p),'concept_id'=>$p['id'],'exam_subject_id'=>$p['subject_id'],
                        'priority_bps'=>$p['priority_bps'],'recommendation'=>$p['recommendation'],
                        'confidence_bps'=>$p['confidence_bps'],'severity'=>$p['severity'],
                        'prerequisite_candidates'=>$p['potential_prerequisites']],
                        array_slice($data['profiles'],0,30)),
                    'selection_policy'=>'Part 10 must validate approved exam-specific pools and unseen questions'];
            }elseif($section==='progress'){
                // Do not conflate changing difficulty/sample mixes with proven learning progress.
                $history=WeaknessAnalysisRun::where('user_id',(int)$r->user()->id)
                    ->where('exam_id',$exam->id)->where('syllabus_version_id',$result['syllabus_version_id'])
                    ->where('status','completed')->orderByDesc('id')->limit(12)
                    ->get(['id','engine_version_id','coverage_bps','assessed_coverage_bps',
                        'result_count','evidence_count','completed_at']);
                $result['data']=['as_of'=>$data['as_of'],'history'=>$history,'concepts'=>array_map(static fn($p)=>[
                    'concept_id'=>$p['id'],'severity'=>$p['severity'],'trend'=>$p['trend'],
                    'evidence_status'=>$p['evidence_status']],$data['profiles']),
                    'limitation'=>'Descriptive trend from non-duplicate scored evidence; not a causal progress claim'];
            }
            return response()->json(['ok'=>true,'data'=>$result]);
        }catch(DomainException $e){
            $pending=in_array($e->getMessage(),['WEAKNESS_CORRECTION_IN_PROGRESS',
                'WEAKNESS_CORRECTION_NOT_RECONCILED'],true);
            return response()->json(['ok'=>false,'error'=>$e->getMessage()],$pending?423:422);
        }
    }
    private function schedule(int $userId,int $examId):void {
        if(Cache::add('weakness:queued:'.$userId.':'.$examId,1,60))
            RecomputeStudentWeakness::dispatch($userId,$examId)->onQueue('learning');
    }
    public function index(Request $r,Exam $exam):JsonResponse{return $this->respond($r,$exam);}
    public function subjects(Request $r,Exam $exam):JsonResponse{return $this->respond($r,$exam,'subjects');}
    public function concepts(Request $r,Exam $exam):JsonResponse{return $this->respond($r,$exam,'concepts');}
    public function concept(Request $r,Exam $exam,int $concept):JsonResponse{return $this->respond($r,$exam,'concept',$concept);}
    public function priorities(Request $r,Exam $exam):JsonResponse{return $this->respond($r,$exam,'priorities');}
    public function progress(Request $r,Exam $exam):JsonResponse{return $this->respond($r,$exam,'progress');}
    public function practiceInput(Request $r,Exam $exam):JsonResponse{return $this->respond($r,$exam,'practice_input');}
    public function refresh(Request $r,Exam $exam):JsonResponse {
        $this->schedule((int)$r->user()->id,(int)$exam->id);
        return response()->json(['ok'=>true,'data'=>['status'=>'refresh_queued']],202);
    }
}
