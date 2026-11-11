<?php
namespace App\Services\Billing;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use DomainException;
/** Quotas are checked inside existing per-student DB row lock in start transactions. */
final class FreePremiumPolicy {
    public function __construct(private readonly Entitlements $entitlements){}
    public function limit(string $key,int $default):int {
        $val=DB::table('billing_policy')->where('key',$key)->value('value');
        return $val===null?$default:max(0,min(1000,(int)$val));
    }
    public function status(User $user):array {
        $premium=$this->entitlements->active((int)$user->id);
        // Daily quota resets at midnight Asia/Kolkata, not UTC midnight.
        $today=now('Asia/Kolkata')->startOfDay()->utc();
        $used=(int)DB::table('practice_sessions')->where('user_id',$user->id)->where('access_tier_at_start','free')->where('started_at','>=',$today)->sum('question_count');
        $max=$this->limit('free_practice_daily_questions',10);
        return ['tier'=>$premium?'premium':'free','premium'=>$premium,'ads'=>false,'trial'=>false,
            'free_practice_used'=>$used,'free_practice_daily_questions'=>$max,
            'free_practice_remaining'=>max(0,$max-$used),
            'free_mock_interval_days'=>max(1,$this->limit('free_mocks_period_days',7)),
            'free_mock_count'=>$this->limit('free_mocks_per_period',1),
            'free_review_wrong_limit'=>$this->limit('free_review_wrong_limit',5),
            'free_weak_subjects'=>$this->limit('free_weak_subjects',1),
            'reset_timezone'=>'Asia/Kolkata'];
    }
    public function assertMock(User $user,bool $isFree,string $testType="full"):void {
        if($this->entitlements->active((int)$user->id))return;
        if($testType==='expert')throw new DomainException('PREMIUM_REQUIRED_FOR_EXPERT_MOCK');
        if(!$isFree)throw new DomainException('PREMIUM_REQUIRED_FOR_MOCK');
        // Free scheduled Live Tests obey published schedule/admin access, not regular mock quota.
        if($testType==='live')return;
        $days=max(1,$this->limit('free_mocks_period_days',7));
        $limit=$this->limit('free_mocks_per_period',1);
        $used=DB::table('test_attempts as a')
            ->join('mock_test_versions as v','v.id','=','a.mock_test_version_id')
            ->where('a.user_id',$user->id)->where('a.access_tier_at_start','free')
            ->where('v.test_type','!=','live') // scheduled Live never consumes the regular free mock quota
            ->where('a.started_at','>=',now('UTC')->subDays($days))->count();
        if($used>=$limit)throw new DomainException('FREE_MOCK_LIMIT_REACHED');
    }
    public function assertPractice(User $user,string $mode,int $questions):void {
        if($this->entitlements->active((int)$user->id))return;
        if(in_array($mode,['weakness','coverage_gap','smart_mixed'],true))
            throw new DomainException('PREMIUM_REQUIRED_FOR_ADAPTIVE_PRACTICE');
        $status=$this->status($user);
        if($questions>$status['free_practice_remaining'])throw new DomainException('FREE_PRACTICE_DAILY_LIMIT_REACHED');
    }
}
