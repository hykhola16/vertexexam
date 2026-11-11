<?php
namespace App\Services\Gsm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class GsmPolicy {
    public static function slug(string $s):string {return Str::slug(trim(preg_replace('/\s+/u',' ',$s))) ?: substr(hash('sha256',function_exists('mb_strtolower') ? mb_strtolower(trim($s),'UTF-8') : trim($s)),0,18);}
    public static function settings():object {return DB::table('gsm_settings')->first() ?: (object)['annual_fee_paise'=>100000,'activation_mode'=>'scheduled','scheduled_start_at'=>'2027-01-01 00:00:00','require_student_verification'=>true];}
    public static function start(object $settings):?\Illuminate\Support\Carbon {return match($settings->activation_mode){'immediate'=>now(), 'scheduled'=>max(now(),\Illuminate\Support\Carbon::parse((string)$settings->scheduled_start_at,'Asia/Kolkata')->utc()),default=>null};}
    /** A scheduled or campaign-held PAID annual period is sponsored even before students get access. Expired periods are not. */
    public static function coverageFunded(int $groupId):bool {
        return DB::table('gsm_coverages as x')->join('gsm_contributions as c','c.id','=','x.funding_contribution_id')
            ->where('x.village_group_id',$groupId)->where('c.status','paid')->where(function($q){
                $q->where('x.status','pending_campaign')
                    ->orWhere(function($active){$active->where('x.status','active')->whereNotNull('x.expires_at')->where('x.expires_at','>',now());});
            })->exists();
    }
    public static function activeCoverage(int $groupId):?object {
        return DB::table('gsm_coverages as x')->join('gsm_contributions as c','c.id','=','x.funding_contribution_id')
            ->where('x.village_group_id',$groupId)->where('x.status','active')->where('c.status','paid')
            ->where('x.starts_at','<=',now())->where('x.expires_at','>',now())->first(['x.starts_at','x.expires_at','c.id as contribution_id']);
    }
    public static function groupEligible(int $groupId):bool {return (bool)self::activeCoverage($groupId);}
    public static function studentCoverage(int $userId):?object {
        $address=DB::table('gsm_student_addresses')->where('user_id',$userId)->first();
        if(!$address||$address->area!=='haryana_village'||!$address->village_group_id)return null;
        if(self::settings()->require_student_verification && !$address->verified_at)return null;
        if(!DB::table('gsm_village_groups as g')->join('gsm_blocks as b','b.id','=','g.block_id')
            ->join('gsm_districts as d','d.id','=','b.district_id')
            ->where('g.id',$address->village_group_id)->where('g.active',true)->where('b.active',true)->where('d.active',true)
            ->whereExists(function($q){$q->selectRaw('1')->from('gsm_villages as v')->whereColumn('v.village_group_id','g.id')->where('v.active',true);})
            ->exists())return null;
        return self::activeCoverage((int)$address->village_group_id);
    }
    public static function audit(?int $actor,string $action,string $type,string|int $id,array $details=[]):void {
        DB::table('gsm_audit_events')->insert(['actor_id'=>$actor,'action'=>$action,'entity_type'=>$type,'entity_id'=>(string)$id,'details'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
    }
}
