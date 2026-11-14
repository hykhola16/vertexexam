<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\User;
use App\Services\AuditWriter;
use App\Services\Billing\Entitlements;
use App\Services\Gsm\GsmPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class StudentInsightController
{
    public function __construct(private readonly AuditWriter $audit,private readonly Entitlements $entitlements) {}

    private function student(User $user):User
    {
        abort_if($user->roles()->exists(),403,'Staff accounts are not student records.');
        return $user;
    }
    private function permitted(Request $r,string $permission):void
    {
        abort_unless($r->user()->hasPermission($permission),403,'Permission required: '.$permission);
    }
    private function result(array $data):JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>$data])->header('Cache-Control','no-store');
    }
    private static function records($query,int $limit=30):array
    {
        return $query->limit($limit)->get()->map(static fn($row)=>(array)$row)->all();
    }
    public function profile(Request $request,User $user):JsonResponse
    {
        $u=$this->student($user);$id=(int)$u->id;
        $canViewContact=$request->user()->hasPermission('users.contact.read');
        if($canViewContact){
            $this->audit->record((int)$request->user()->id,'student.contact_profile_viewed',
                'user',(string)$id,['contact_visibility'=>'full'],
                $request->attributes->get('request_id'));
        }
        $exam=DB::table('user_exam_preferences as p')->leftJoin('exams as e','e.slug','=','p.exam_slug')
          ->where('p.user_id',$id)->orderByDesc('p.is_primary')->first(['p.exam_slug','e.name_en','e.name_hi']);
        $paid=DB::table('billing_purchases as b')->leftJoin('billing_plans as p','p.id','=','b.billing_plan_id')
          ->where('b.user_id',$id)->where('b.status','active')->where('b.expires_at','>',now())
          ->orderByDesc('b.expires_at')->first(['b.provider','b.expires_at','p.name as plan_name']);
        $adminGrant=DB::table('admin_premium_grants')->where('user_id',$id)->where('status','active')
          ->whereNull('revoked_at')->where('expires_at','>',now())->orderByDesc('expires_at')->first();
        $entitlement=$this->entitlements->forUser($id);
        $coverage=GsmPolicy::studentCoverage($id);
        $gsm=DB::table('gsm_student_addresses')->where('user_id',$id)->first(['area','verified_at','village_group_id','district_id']);
        $latest=DB::table('auth_device_sessions')->where('user_id',$id)->max('last_seen_at');
        return $this->result([
          'student'=>['id'=>$id,'name'=>$u->name,
            'phone'=>$canViewContact ? $u->phone_e164 : StudentDirectoryController::maskPhone($u->phone_e164),
            'email'=>$canViewContact ? $u->email : StudentDirectoryController::maskEmail($u->email),
            'contact_visibility'=>$canViewContact ? 'full' : 'masked',
            'status'=>$u->status,'locale'=>$u->locale,
            'phone_verified'=>(bool)$u->phone_verified_at,'registered_at'=>$u->created_at],
          'primary_exam'=>$exam ? (array)$exam:null,
          'access'=>[
            'tier'=>$u->status!=='active'?'restricted':$entitlement['tier'],
            'provider'=>$paid? $paid->provider : ($coverage?'gsm':($adminGrant?'admin_grant':null)),
            'plan_name'=>$paid? $paid->plan_name : ($coverage?'GSM Coverage':($adminGrant?'Admin Premium Grant':null)),
            'expires_at'=>$entitlement['expires_at'],
            'admin_grant_active'=>(bool)$adminGrant,
            'admin_grant_expires_at'=>$adminGrant?->expires_at,
            'note'=>'Premium can come from verified purchase, GSM coverage, or an audited admin grant. Restricted accounts remain restricted regardless of entitlement.'
          ],
          'gsm'=>['address_completed'=>(bool)$gsm,'address_verified'=>(bool)($gsm?->verified_at),
            'eligible'=>(bool)$coverage],
          'activity'=>[
            'last_device_seen'=>$latest,
            'mock_attempts'=>DB::table('test_attempts')->where('user_id',$id)->count(),
            'practice_sessions'=>DB::table('practice_sessions')->where('user_id',$id)->count(),
            'recovery_sessions'=>DB::table('recovery_sessions')->where('user_id',$id)->count(),
            'open_tickets'=>DB::table('support_tickets')->where('user_id',$id)->whereIn('status',['open','in_progress'])->count(),
            'active_sessions'=>DB::table('auth_device_sessions')->where('user_id',$id)->count(),
          ],
        ]);
    }
    public function section(Request $request,User $user,string $section):JsonResponse
    {
        $this->student($user);
        $permissions=[
          'exams'=>'users.read','mocks'=>'results.read',
          'weakness'=>'learning.read','coverage'=>'learning.read',
          'practice'=>'learning.read','recovery'=>'learning.read',
          'billing'=>'billing.read','gsm'=>'gsm.manage',
          'security'=>'users.manage','support'=>'support.read',
          'privacy'=>'users.privacy.review','audit'=>'audit.read',
        ];
        abort_unless(isset($permissions[$section]),404);
        $this->permitted($request,$permissions[$section]);
        $filters=$request->validate(['exam'=>'sometimes|string|max:80']);
        $exam=$filters['exam']??null;
        return $this->result(match($section){
          'exams'=>$this->exams($user->id),
          'mocks'=>$this->mocks($user->id),
          'weakness'=>$this->weakness($user->id,$exam),
          'coverage'=>$this->coverage($user->id,$exam),
          'practice'=>$this->practice($user->id),
          'recovery'=>$this->recovery($user->id),
          'billing'=>$this->billing($user->id),
          'gsm'=>$this->gsm($user->id),
          'security'=>$this->security($user->id),
          'support'=>$this->support($user->id,$request),
          'privacy'=>$this->privacy($user->id),
          'audit'=>$this->audits($user->id),
        });
    }
    private function exams(int $id):array
    {
        return [
          'preferences'=>self::records(DB::table('user_exam_preferences as p')->leftJoin('exams as e','e.slug','=','p.exam_slug')
            ->where('p.user_id',$id)->orderByDesc('p.is_primary')
            ->select('p.exam_slug','p.is_primary','e.name_en','e.name_hi'),30),
          'recent_attempts'=>self::records(DB::table('test_attempts as a')->join('exams as e','e.id','=','a.exam_id')
            ->where('a.user_id',$id)->select('e.slug','e.name_en',DB::raw('COUNT(*) as attempts'))
            ->groupBy('e.slug','e.name_en')->orderByDesc('attempts'),30),
        ];
    }
    private function mocks(int $id):array
    {
        $data=self::records(DB::table('test_attempts as a')->join('exams as e','e.id','=','a.exam_id')
          ->join('mock_test_versions as mv','mv.id','=','a.mock_test_version_id')
          ->leftJoin('test_results as r','r.attempt_id','=','a.id')
          ->leftJoin('test_result_revisions as rev','rev.id','=','r.current_revision_id')
          ->leftJoin('test_result_release_policies as policy','policy.mock_test_version_id','=','a.mock_test_version_id')
          ->where('a.user_id',$id)->orderByDesc('a.id')
          ->select('a.id','e.slug as exam_slug','e.name_en as exam_name','a.status','a.started_at','a.submitted_at',
            'mv.name_en as mock_name','mv.test_type','r.id as result_id',
            'policy.result_releases_at as released_at',
            'rev.total_score_milli','rev.maximum_score_milli','rev.accuracy_bps','rev.correct_count','rev.wrong_count'),40);
        foreach($data as &$row){
            $released=$row['released_at'] && strtotime($row['released_at'])<=time();
            if(!$released) {
                // Unreleased results cannot leak through cross-student admin support inspection.
                unset($row['total_score_milli'],$row['maximum_score_milli'],$row['accuracy_bps'],$row['correct_count'],$row['wrong_count']);
                $row['result_id']=null;
            }
            $row['result_released']=(bool)$released;
        } unset($row);
        return ['attempts'=>$data,'note'=>'Only released results appear; no answer keys or score editing.'];
    }
    private function latestWeakRun(int $userId):array
    {
        $runs=self::records(DB::table('weakness_analysis_runs as w')->join('exams as e','e.id','=','w.exam_id')
          ->where('w.user_id',$userId)->where('w.status','completed')->orderByDesc('w.id')
          ->select('w.id','w.exam_id','e.slug as exam_slug','e.name_en','w.coverage_bps',
              'w.assessed_coverage_bps','w.evidence_count','w.concept_count',
              'w.result_count','w.completed_at','w.sample_truncated'),40);
        $unique=[];
        foreach($runs as $run) if(!isset($unique[$run['exam_id']]))$unique[$run['exam_id']]=$run;
        return array_values($unique);
    }
    private function weakness(int $id,?string $examSlug=null):array
    {
        $runs=$this->latestWeakRun($id);
        $matched=$examSlug?array_values(array_filter($runs,fn($r)=>$r['exam_slug']===$examSlug)):$runs;
        $first=$matched[0]['id']??null;
        return [
          'latest_exam_runs'=>$runs,
          'selected_exam'=>$matched[0]['exam_slug']??null,
          'priority_concepts'=>$first?self::records(DB::table('weakness_concept_scores as s')
            ->leftJoin('exam_micro_concepts as c','c.id','=','s.concept_id')
            ->leftJoin('exam_category_topics as t','t.id','=','c.category_topic_id')
            ->leftJoin('exam_subjects as sub','sub.id','=','c.exam_subject_id')
            ->where('s.run_id',$first)->orderByDesc('s.priority_bps')->select(
              's.concept_id','s.name_en','s.name_hi','sub.name_en as subject','t.name_en as category',
              's.severity','s.evidence_status','s.mastery_bps','s.confidence_bps',
              's.priority_bps','s.independent_questions','s.correct_count','s.wrong_count','s.trend'
            ),50):[],
          'note'=>'Weakness uses submitted evidence, not missing syllabus coverage. Select a run in the Weakness module for full details.',
        ];
    }
    private function coverage(int $id,?string $examSlug=null):array
    {
        $runs=$this->latestWeakRun($id);
        $matched=$examSlug?array_values(array_filter($runs,fn($r)=>$r['exam_slug']===$examSlug)):$runs;
        $latest=$matched[0]??null;
        $gaps=[];
        if($latest){
            $gaps=self::records(DB::table('exam_micro_concepts as c')
              ->leftJoin('exam_category_topics as t','t.id','=','c.category_topic_id')
              ->leftJoin('exam_subjects as sub','sub.id','=','c.exam_subject_id')
              ->leftJoin('weakness_concept_scores as s',function($join)use($latest){
                  $join->on('s.concept_id','=','c.id')->where('s.run_id','=',$latest['id']);
              })
              ->where('c.exam_id',$latest['exam_id'])
              ->where(function($q){$q->whereNull('s.id')->orWhere('s.evidence_status','!=','sufficient');})
              ->orderBy('c.id')
              ->select('c.id as concept_id','c.name_en','c.name_hi','sub.name_en as subject',
                't.name_en as category','s.evidence_status','s.independent_questions'),100);
        }
        return [
          'exam_coverage'=>$runs,
          'selected_exam'=>$latest['exam_slug']??null,
          'concept_gaps_first_100'=>$gaps,
          'note'=>'Coverage gap = unassessed or insufficient-evidence concepts. Absence of attempts does not mean the student answered incorrectly.',
        ];
    }
    private function practice(int $id):array
    {
        $rows=self::records(DB::table('practice_sessions as p')->join('exams as e','e.id','=','p.exam_id')
            ->where('p.user_id',$id)->orderByDesc('p.id')->select('p.id','e.slug as exam_slug',
            'p.mode','p.status','p.difficulty','p.question_count','p.started_at','p.submitted_at'),50);
        return ['sessions'=>$rows,'note'=>'Practice records are immutable student evidence.'];
    }
    private function recovery(int $id):array
    {
        return [
            'concept_states'=>self::records(DB::table('student_concept_recovery_states as s')
              ->join('exams as e','e.id','=','s.exam_id')->leftJoin('exam_micro_concepts as c','c.id','=','s.concept_id')
              ->where('s.user_id',$id)->orderByDesc('s.updated_at')
              ->select('s.id','e.slug as exam_slug','c.name_en as concept','s.status','s.cycle',
                's.verification_count','s.last_practice_at','s.verified_at'),50),
            'sessions'=>self::records(DB::table('recovery_sessions as s')
              ->join('exams as e','e.id','=','s.exam_id')->where('s.user_id',$id)
              ->orderByDesc('s.id')->select('s.id','e.slug as exam_slug','s.mode','s.phase','s.status',
                's.question_count','s.started_at','s.submitted_at'),30),
            'due_count'=>DB::table('recovery_revision_schedules as s')
              ->join('student_concept_recovery_states as c','c.id','=','s.state_id')
              ->where('c.user_id',$id)->where('s.status','pending')->where('s.due_at','<=',now())->count(),
        ];
    }
    private function billing(int $id):array
    {
        return [
          'purchases'=>self::records(DB::table('billing_purchases as p')
            ->join('billing_plans as b','b.id','=','p.billing_plan_id')->where('p.user_id',$id)
            ->orderByDesc('p.id')->select('p.id','p.provider','p.status','p.provider_state',
              'b.name as plan','p.starts_at','p.expires_at','p.revoked_at','p.last_verified_at'),40),
          'orders'=>self::records(DB::table('billing_orders as o')
            ->join('billing_plans as b','b.id','=','o.billing_plan_id')->where('o.user_id',$id)
            ->orderByDesc('o.created_at')->select('o.id','b.name as plan','o.amount_paise','o.currency',
              'o.status','o.paid_at','o.created_at'),40),
          'admin_grants'=>self::records(DB::table('admin_premium_grants as g')
            ->leftJoin('users as by','by.id','=','g.granted_by')->where('g.user_id',$id)
            ->orderByDesc('g.id')->select('g.id','g.status','g.starts_at','g.expires_at','g.reason',
              'by.name as granted_by','g.revoked_at','g.revocation_reason'),40),
          'note'=>'Provider tokens, payment session ciphertext and full payment identifiers are intentionally hidden.',
        ];
    }
    private function gsm(int $id):array
    {
        $address=DB::table('gsm_student_addresses as a')
          ->leftJoin('gsm_districts as d','d.id','=','a.district_id')
          ->leftJoin('gsm_blocks as b','b.id','=','a.block_id')
          ->leftJoin('gsm_village_groups as g','g.id','=','a.village_group_id')
          ->where('a.user_id',$id)->first(['a.area','d.name as district','b.name as block',
            'g.display_name as village_group','a.city','a.sector','a.other_state','a.other_district',
            'a.verified_at','a.updated_at']);
        $coverage=GsmPolicy::studentCoverage($id);
        return [
          'address'=>$address?(array)$address:null,
          'eligible'=>(bool)$coverage,
          'coverage'=>$coverage?['status'=>'active','starts_at'=>$coverage->starts_at,'expires_at'=>$coverage->expires_at]:null,
          'pending_changes'=>self::records(DB::table('gsm_address_change_requests')
            ->where('user_id',$id)->select('id','status','reason','created_at','reviewed_at','review_note')
            ->orderByDesc('id'),20),
          'note'=>'Eligibility is calculated by GSMPolicy, never manually granted by editing this profile.',
        ];
    }
    private function security(int $id):array
    {
        $sessions=self::records(DB::table('auth_device_sessions')
            ->where('user_id',$id)->orderByDesc('last_seen_at')
            ->select('id','device_name','last_seen_at','created_at'),30);
        return ['sessions'=>$sessions,'security_event_counts'=>self::records(
            DB::table('auth_security_events')->where('user_id',$id)
            ->select('event_type',DB::raw('COUNT(*) as events'))->groupBy('event_type'),20),
          'note'=>'Device/IP secrets, tokens, OTP codes and password values never appear here.'];
    }
    private function support(int $id,Request $request):array
    {
        $out=[
          'tickets'=>self::records(DB::table('support_tickets')->where('user_id',$id)
            ->orderByDesc('id')->select('id','subject','status','priority','assigned_to','created_at','resolved_at'),40),
          'notifications'=>self::records(DB::table('student_notifications')->where('user_id',$id)
            ->orderByDesc('id')->select('id','title','event_key','read_at','created_at'),30),
        ];
        if($request->user()->hasPermission('users.notes.read')){
            $out['private_notes']=self::records(DB::table('student_admin_notes as n')->leftJoin('users as u','u.id','=','n.admin_id')
                ->where('n.user_id',$id)->orderByDesc('n.id')
                ->select('n.id','n.category','n.body','u.name as author','n.created_at'),50);
        }
        return $out;
    }
    private function privacy(int $id):array
    {
        return [
          'consents'=>self::records(DB::table('user_consents')->where('user_id',$id)->orderByDesc('id')
              ->select('consent_type','document_version','accepted_at'),30),
          'deletion_requests'=>self::records(DB::table('account_deletion_requests as d')
              ->leftJoin('student_deletion_reviews as r','r.deletion_request_id','=','d.id')
              ->where('d.user_id',$id)->orderByDesc('d.id')
              ->select('d.id','d.status','d.requested_at','d.processed_at',
                'r.review_status','r.reason as review_reason','r.reviewed_at'),20),
          'note'=>'Review does not delete data. Actual deletion requires separate retention and financial-compliance processing.',
        ];
    }
    private function audits(int $id):array
    {
        return ['events'=>self::records(DB::table('audit_logs')->where('entity_type','user')
              ->where('entity_id',(string)$id)->orderByDesc('id')
              ->select('id','actor_id','action','created_at'),60)];
    }
    public function addNote(Request $request,User $user):JsonResponse
    {
        $this->student($user);$this->permitted($request,'users.notes.manage');
        $d=$request->validate(['category'=>'required|in:support,billing,security,gsm,technical,privacy',
             'body'=>'required|string|min:8|max:2000']);
        $note=DB::transaction(function()use($request,$user,$d){
            $id=DB::table('student_admin_notes')->insertGetId([
              'user_id'=>$user->id,'admin_id'=>$request->user()->id,
              'category'=>$d['category'],'body'=>$d['body'],'created_at'=>now(),'updated_at'=>now()
            ]);
            $this->audit->record($request->user()->id,'student.private_note_added','user',(string)$user->id,
              ['note_id'=>$id,'category'=>$d['category']],$request->attributes->get('request_id'));
            return $id;
        },3);
        return $this->result(['saved'=>true,'id'=>$note]);
    }
    public function reviewDeletion(Request $request,int $deletion):JsonResponse
    {
        $this->permitted($request,'users.privacy.review');
        $d=$request->validate([
           'review_status'=>'required|in:needs_attention,verified_for_processing',
           'reason'=>'required|string|min:10|max:500'
        ]);
        $record=DB::transaction(function()use($request,$deletion,$d){
            $entry=DB::table('account_deletion_requests')->where('id',$deletion)->lockForUpdate()->first();
            if(!$entry||$entry->status!=='pending')throw ValidationException::withMessages([
                'deletion'=>'Only pending deletion requests can be reviewed.']);
            $user=User::whereKey($entry->user_id)->firstOrFail();
            if($user->roles()->exists())abort(403);
            DB::table('student_deletion_reviews')->updateOrInsert(['deletion_request_id'=>$deletion],[
              'reviewed_by'=>$request->user()->id,'review_status'=>$d['review_status'],
              'reason'=>$d['reason'],'reviewed_at'=>now(),'updated_at'=>now(),'created_at'=>now()
            ]);
            $this->audit->record($request->user()->id,'student.deletion_reviewed','user',(string)$user->id,
              ['request_id'=>$deletion,'review_status'=>$d['review_status'],'reason'=>$d['reason']],
              $request->attributes->get('request_id'));
            return ['reviewed'=>true,'status'=>$d['review_status'],'deletion_performed'=>false];
        },3);
        return $this->result($record);
    }
    public function deletionQueue(Request $request):JsonResponse
    {
        $this->permitted($request,'users.privacy.review');
        $d=$request->validate(['status'=>'nullable|in:pending,processed','page'=>'nullable|integer|min:1']);
        $q=DB::table('account_deletion_requests as d')
            ->join('users as u','u.id','=','d.user_id')
            ->leftJoin('student_deletion_reviews as r','r.deletion_request_id','=','d.id')
            ->whereNotExists(fn($sub)=>$sub->selectRaw('1')->from('role_user as ru')->whereColumn('ru.user_id','u.id'))
            ->select('d.id','d.user_id','u.name','d.status','d.requested_at','r.review_status','r.reviewed_at')
            ->orderByDesc('d.id');
        if(!empty($d['status']))$q->where('d.status',$d['status']);
        return response()->json(['ok'=>true,'data'=>$q->paginate(25)])->header('Cache-Control','no-store');
    }
}
