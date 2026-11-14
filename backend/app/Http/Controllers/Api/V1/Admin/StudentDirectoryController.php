<?php
namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\User;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StudentDirectoryController
{
    public function __construct(private readonly AuditWriter $audit) {}

    public static function maskPhone(?string $phone): ?string
    {
        if (!$phone) return null;
        return str_repeat('•', max(0, strlen($phone)-4)).substr($phone,-4);
    }
    public static function maskEmail(?string $email): ?string
    {
        if (!$email || !str_contains($email,'@')) return null;
        [$left,$domain]=explode('@',$email,2);
        return substr($left,0,1).'***@'.$domain;
    }
    private static function rules():array
    {
        return [
            'search'=>'nullable|string|max:160','status'=>'nullable|in:active,suspended,deletion_requested',
            'plan'=>'nullable|in:all,paid_premium,free_or_gsm,expired_paid',
            'provider'=>'nullable|in:cashfree,google_play',
            'exam'=>'nullable|string|max:80','gsm'=>'nullable|in:verified,pending,none',
            'district_id'=>'nullable|integer|min:1','learning'=>'nullable|in:practice_7d,weakness_available,recovery_due',
            'activity'=>'nullable|in:active_7d,inactive_30d',
            'from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from',
            'per_page'=>'nullable|integer|min:1|max:50','page'=>'nullable|integer|min:1|max:100000',
        ];
    }
    private function filters(Request $r):array
    {
        return $r->validate(self::rules());
    }
    private function filtered(array $d)
    {
        $q=User::query()->whereDoesntHave('roles');
        if(isset($d['search'])&&trim($d['search'])!==''){
            $search=trim($d['search']);$safe=addcslashes($search,'%_\\');
            $q->where(function($sub)use($safe,$search):void {
                $sub->where('name','like','%'.$safe.'%')
                    ->orWhere('phone_e164','like','%'.$safe.'%')
                    ->orWhere('email','like','%'.$safe.'%');
                if(ctype_digit($search))$sub->orWhere('id',(int)$search);
            });
        }
        if(!empty($d['status']))$q->where('status',$d['status']);
        if(!empty($d['exam']))$q->whereExists(fn($sub)=>$sub->selectRaw('1')->from('user_exam_preferences as ep')
            ->whereColumn('ep.user_id','users.id')->where('ep.exam_slug',$d['exam']));
        if(!empty($d['from']))$q->whereDate('users.created_at','>=',$d['from']);
        if(!empty($d['to']))$q->whereDate('users.created_at','<=',$d['to']);
        if(!empty($d['gsm'])) {
            if($d['gsm']==='none')$q->whereNotExists(fn($sub)=>$sub->selectRaw('1')->from('gsm_student_addresses as ad')->whereColumn('ad.user_id','users.id'));
            elseif($d['gsm']==='verified')$q->whereExists(fn($sub)=>$sub->selectRaw('1')->from('gsm_student_addresses as ad')->whereColumn('ad.user_id','users.id')->whereNotNull('ad.verified_at'));
            else $q->whereExists(fn($sub)=>$sub->selectRaw('1')->from('gsm_student_addresses as ad')->whereColumn('ad.user_id','users.id')->whereNull('ad.verified_at'));
        }
        if(!empty($d['district_id']))$q->whereExists(fn($sub)=>$sub->selectRaw('1')->from('gsm_student_addresses as ad')
            ->whereColumn('ad.user_id','users.id')->where('ad.district_id',(int)$d['district_id']));
        if(!empty($d['learning'])){
            if($d['learning']==='practice_7d')$q->whereExists(fn($sub)=>$sub->selectRaw('1')->from('practice_sessions as ps')
                ->whereColumn('ps.user_id','users.id')->where('ps.started_at','>=',now()->subDays(7)));
            elseif($d['learning']==='weakness_available')$q->whereExists(fn($sub)=>$sub->selectRaw('1')->from('weakness_analysis_runs as wr')
                ->whereColumn('wr.user_id','users.id')->where('wr.status','completed'));
            else $q->whereExists(fn($sub)=>$sub->selectRaw('1')->from('student_concept_recovery_states as st')
                ->join('recovery_revision_schedules as sc','sc.state_id','=','st.id')
                ->whereColumn('st.user_id','users.id')->where('sc.status','pending')->where('sc.due_at','<=',now()));
        }
        if(!empty($d['activity'])){
            $cutoff=now()->subDays($d['activity']==='active_7d'?7:30);
            $method=$d['activity']==='active_7d'?'whereExists':'whereNotExists';
            $q->$method(fn($sub)=>$sub->selectRaw('1')->from('auth_device_sessions as se')->whereColumn('se.user_id','users.id')->where('se.last_seen_at','>=',$cutoff));
        }
        $active=function($sub)use($d):void {
            $sub->selectRaw('1')->from('billing_purchases as bp')->whereColumn('bp.user_id','users.id')
                ->where('bp.status','active')->where('bp.expires_at','>',now());
            if(!empty($d['provider']))$sub->where('bp.provider',$d['provider']);
        };
        if(($d['plan']??'')==='paid_premium')$q->whereExists($active);
        elseif(($d['plan']??'')==='free_or_gsm')$q->whereNotExists($active);
        elseif(($d['plan']??'')==='expired_paid')$q->whereNotExists($active)->whereExists(
            fn($sub)=>$sub->selectRaw('1')->from('billing_purchases as bp')
                ->whereColumn('bp.user_id','users.id')->where('bp.expires_at','<=',now()));
        elseif(!empty($d['provider']))$q->whereExists($active);
        return $q;
    }
    public function exams():JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>DB::table('exams')
            ->where('status','published')
            ->orderBy('sort_order')->limit(300)
            ->get(['slug','name_en','name_hi'])])
            ->header('Cache-Control','no-store');
    }
    public function districts():JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>DB::table('gsm_districts')->where('active',true)
            ->orderBy('name')->limit(100)->get(['id','name'])])->header('Cache-Control','no-store');
    }
    public function savedViews(Request $request):JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>DB::table('student_directory_saved_views')
            ->where('staff_id',$request->user()->id)->orderBy('name')->limit(15)
            ->get(['id','name','filters_json'])])->header('Cache-Control','no-store');
    }
    public function saveView(Request $request):JsonResponse
    {
        $d=$request->validate(['name'=>'required|string|min:2|max:60','filters'=>'required|array']);
        $name=trim($d['name']);
        if($name==='')throw ValidationException::withMessages(['name'=>'Enter a view name.']);
        $filters=Validator::make($d['filters'],self::rules())->validate();
        // Saved views preserve reusable segments, never persistent student phone/email search terms.
        unset($filters['search']);
        $uid=(int)$request->user()->id;
        DB::transaction(function()use($request,$name,$filters,$uid):void {
            $existing=DB::table('student_directory_saved_views')->where('staff_id',$uid)->where('name',$name)->first();
            if(!$existing&&DB::table('student_directory_saved_views')->where('staff_id',$uid)->count()>=15)
                throw ValidationException::withMessages(['name'=>'Maximum 15 saved views per staff member.']);
            DB::table('student_directory_saved_views')->updateOrInsert(['staff_id'=>$uid,'name'=>$name],[
                'filters_json'=>json_encode($filters,JSON_THROW_ON_ERROR),
                'created_at'=>$existing? $existing->created_at : now(),'updated_at'=>now()
            ]);
            $this->audit->record($uid,'student.directory.view_saved','student_directory_view',$name,
                ['filter_keys'=>array_keys($filters)],$request->attributes->get('request_id'));
        },3);
        return response()->json(['ok'=>true,'data'=>['saved'=>true]])->header('Cache-Control','no-store');
    }
    public function deleteView(Request $request,int $view):JsonResponse
    {
        $uid=(int)$request->user()->id;
        DB::transaction(function()use($request,$view,$uid):void {
            $row=DB::table('student_directory_saved_views')->where('id',$view)->where('staff_id',$uid)->lockForUpdate()->first();
            if(!$row)abort(404);
            DB::table('student_directory_saved_views')->where('id',$view)->where('staff_id',$uid)->delete();
            $this->audit->record($uid,'student.directory.view_deleted','student_directory_view',(string)$view,
                ['name'=>$row->name],$request->attributes->get('request_id'));
        },3);
        return response()->json(['ok'=>true,'data'=>['deleted'=>true]]);
    }
    public function overview():JsonResponse
    {
        $student=User::query()->whereDoesntHave('roles');
        $numbers=[
            'total'=>(clone $student)->count(),
            'active'=>(clone $student)->where('status','active')->count(),
            'suspended'=>(clone $student)->where('status','suspended')->count(),
            'deletion_requested'=>(clone $student)->where('status','deletion_requested')->count(),
            'new_7d'=>(clone $student)->where('created_at','>=',now()->subDays(7))->count(),
            'verified_paid_premium'=>DB::table('billing_purchases')->where('status','active')
                ->where('expires_at','>',now())->distinct('user_id')->count('user_id'),
            'expiring_paid_7d'=>DB::table('billing_purchases')->where('status','active')
                ->whereBetween('expires_at',[now(),now()->addDays(7)])->distinct('user_id')->count('user_id'),
            'gsm_address_pending'=>DB::table('gsm_student_addresses')->whereNull('verified_at')->count(),
            'deletion_pending'=>DB::table('account_deletion_requests')->where('status','pending')->count(),
        ];
        return response()->json(['ok'=>true,'data'=>$numbers])->header('Cache-Control','no-store');
    }
    public function directory(Request $request):JsonResponse
    {
        $data=$this->filters($request);
        $rows=$this->filtered($data)->select(['users.id','users.name','users.phone_e164','users.email','users.status',
                'users.locale','users.created_at'])
            ->withCount(['roles'])
            ->orderByDesc('users.id')->paginate($data['per_page']??25);
        // Full contacts are useful to authorized operators, not every staff role.
        // Authorization is server-side; the same rule applies if the API is called directly.
        $canViewContact=$request->user()->hasPermission('users.contact.read');
        $rows->getCollection()->transform(static function($user) use($canViewContact){
            return [
                'id'=>$user->id,'name'=>$user->name,
                'phone'=>$canViewContact ? $user->phone_e164 : self::maskPhone($user->phone_e164),
                'email'=>$canViewContact ? $user->email : self::maskEmail($user->email),
                'contact_visibility'=>$canViewContact ? 'full' : 'masked',
                'status'=>$user->status,'registered_at'=>$user->created_at,
            ];
        });
        if($canViewContact) {
            $this->audit->record((int)$request->user()->id,'student.contacts_directory_viewed',
                'student_directory','page',
                ['count'=>$rows->count(),'page'=>$rows->currentPage()],
                $request->attributes->get('request_id'));
        }
        return response()->json(['ok'=>true,'data'=>$rows])->header('Cache-Control','no-store');
    }
    private static function csvSafe(mixed $raw):string
    {
        $value=(string)($raw??'');
        if(preg_match('/^[\x00-\x20]*[=+\-@\t\r\n]/u',$value))$value="'".$value;
        return $value;
    }
    public function export(Request $request):StreamedResponse
    {
        $d=$this->filters($request);
        $action=$request->validate(['reason'=>'required|string|min:8|max:250']);
        // Bounded, deliberately masked export. No email, mobile, payment or security secrets.
        $rows=$this->filtered($d)->select(['users.id','users.name','users.phone_e164','users.status','users.created_at'])
            ->orderByDesc('users.id')->limit(1000)->get();
        $this->audit->record((int)$request->user()->id,'student.directory.masked_export','student_directory','filtered',
            ['reason'=>$action['reason'],'row_count'=>$rows->count(),'filters'=>array_diff_key($d,['search'=>1])],
            $request->attributes->get('request_id'));
        return response()->streamDownload(static function()use($rows):void{
            $fp=fopen('php://output','w');
            fwrite($fp,"\xEF\xBB\xBF");
            fputcsv($fp,['Student ID','Name','Masked Mobile','Account Status','Registered At']);
            foreach($rows as $row)fputcsv($fp,[
                self::csvSafe($row->id),self::csvSafe($row->name),self::csvSafe(self::maskPhone($row->phone_e164)),
                self::csvSafe($row->status),self::csvSafe($row->created_at)
            ]);
            fclose($fp);
        },'vertexexam-students-masked-'.now()->format('Ymd-His').'.csv',[
            'Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'
        ]);
    }
}
