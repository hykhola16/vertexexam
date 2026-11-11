<?php
namespace App\Services\Gsm;

use Illuminate\Support\Facades\DB;

/**
 * Imports an independently verified LGD District -> Development Block -> Village ->
 * Panchayat mapping. Review-only records MUST NOT be passed to this importer.
 * LGD codes are identities; a matching human-readable name is never sufficient
 * to merge two distinct coded villages.
 */
final class GsmDirectoryImport {
    public function import(string $path, bool $dryRun=true): array {
        $f = fopen($path, 'rb');
        if (!$f) throw new \RuntimeException('CANNOT_OPEN_CSV');
        $head = fgetcsv($f);
        if (!$head) { fclose($f); throw new \DomainException('EMPTY_CSV'); }
        $head = array_map(fn($s)=>strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $s))), $head);
        if (count($head)!==count(array_unique($head))) { fclose($f); throw new \DomainException('DUPLICATE_CSV_COLUMNS'); }
        foreach (['district_name','block_name','village_name'] as $required) {
            if (!in_array($required, $head, true)) { fclose($f); throw new \DomainException('MISSING_COLUMN_'.$required); }
        }
        $stats = ['rows'=>0,'validated'=>0,'created'=>0,'updated'=>0,'rejected'=>0,'errors'=>[],'dry_run'=>$dryRun];
        $rows=[]; $seenCodes=[];
        try {
            while (($values=fgetcsv($f))!==false) {
                $stats['rows']++;
                if ($stats['rows']>15000) throw new \DomainException('MAX_15000_ROWS');
                if (count($values)!==count($head)) {
                    $stats['rejected']++; $stats['errors'][]='Row '.$stats['rows'].': mismatched columns'; continue;
                }
                $r=array_combine($head,array_map('trim',$values));
                $invalid=false;
                foreach (['district_name'=>125,'block_name'=>125,'village_name'=>160] as $key=>$max) {
                    if ($r[$key]==='' || self::length($r[$key])>$max) $invalid=true;
                }
                foreach (['district_lgd_code','block_lgd_code','village_lgd_code','panchayat_lgd_code'] as $key) {
                    if (!self::validCode($r[$key]??'')) $invalid=true;
                }
                if (self::length($r['panchayat_display_name']??'')>220 || self::length($r['panchayat_official_name']??'')>220) $invalid=true;
                if ($invalid) { $stats['rejected']++; $stats['errors'][]='Row '.$stats['rows'].': invalid names/codes'; continue; }
                $vcode=$r['village_lgd_code']??'';
                if ($vcode!=='') {
                    $identity=implode('|',[$r['district_lgd_code']??'', $r['block_lgd_code']??'', $r['panchayat_lgd_code']??'']);
                    if (isset($seenCodes[$vcode]) && $seenCodes[$vcode]!==$identity) {
                        $stats['rejected']++; $stats['errors'][]='Row '.$stats['rows'].': duplicate village LGD with conflicting mapping'; continue;
                    }
                    if (isset($seenCodes[$vcode])) { $stats['rejected']++; $stats['errors'][]='Row '.$stats['rows'].': repeated village LGD'; continue; }
                    $seenCodes[$vcode]=$identity;
                }
                $rows[]=$r;
                $stats['validated']++;
            }
        } finally { fclose($f); }
        $stats['errors']=array_slice($stats['errors'],0,50);
        // Never mutate a subset of an invalid input file. A later unexpected DB
        // conflict stops commit with a clear error; earlier rows are retry-safe.
        if ($dryRun || $stats['rejected']>0) return $stats;
        foreach ($rows as $r) {
            DB::transaction(fn()=> $this->apply($r,$stats),3);
        }
        return $stats;
    }

    private function apply(array $r,array &$stats):void {
        $d=$r['district_name'];$b=$r['block_name'];$v=$r['village_name'];
        $dc=$r['district_lgd_code']??'';$bc=$r['block_lgd_code']??'';
        $vc=$r['village_lgd_code']??'';$pc=$r['panchayat_lgd_code']??'';
        $custom=trim($r['panchayat_display_name']??'');
        $official=trim($r['panchayat_official_name']??'');
        $group=$custom!==''?$custom:self::displayName($v);

        $dist=$dc!==''?DB::table('gsm_districts')->where('lgd_code',$dc)->first():null;
        if (!$dist) $dist=DB::table('gsm_districts')->where('slug',GsmPolicy::slug($d))->first();
        if ($dist) {
            if ($dc!=='' && $dist->lgd_code!==null && (string)$dist->lgd_code!==$dc) throw new \DomainException('DISTRICT_LGD_CONFLICT: '.$d);
            if ($dc!=='' && $dist->lgd_code===null) DB::table('gsm_districts')->where('id',$dist->id)->update(['lgd_code'=>$dc,'updated_at'=>now()]);
            $did=$dist->id;
        } else {
            $did=DB::table('gsm_districts')->insertGetId(['name'=>$d,'slug'=>GsmPolicy::slug($d),'lgd_code'=>$dc?:null,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
            $stats['created']++;
        }

        $block=$bc!==''?DB::table('gsm_blocks')->where('lgd_code',$bc)->first():null;
        if (!$block) $block=DB::table('gsm_blocks')->where('district_id',$did)->where('slug',GsmPolicy::slug($b))->first();
        if ($block) {
            if ((int)$block->district_id!==(int)$did || ($bc!=='' && $block->lgd_code!==null && (string)$block->lgd_code!==$bc)) throw new \DomainException('BLOCK_LGD_CONFLICT: '.$b);
            if ($bc!=='' && $block->lgd_code===null) DB::table('gsm_blocks')->where('id',$block->id)->update(['lgd_code'=>$bc,'updated_at'=>now()]);
            $bid=$block->id;
        } else {
            $bid=DB::table('gsm_blocks')->insertGetId(['district_id'=>$did,'name'=>$b,'slug'=>GsmPolicy::slug($b),'lgd_code'=>$bc?:null,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
            $stats['created']++;
        }

        $g=$pc!==''?DB::table('gsm_village_groups')->where('block_id',$bid)->where('panchayat_lgd_code',$pc)->first():null;
        $groupSlug=$pc!==''?'lgd-gp-'.$pc:GsmPolicy::slug($group);
        if (!$g) $g=DB::table('gsm_village_groups')->where('block_id',$bid)->where('slug',$groupSlug)->first();
        if ($g && $pc!=='' && $g->panchayat_lgd_code!==null && (string)$g->panchayat_lgd_code!==$pc) throw new \DomainException('PANCHAYAT_LGD_CONFLICT: '.$group);
        if (!$g) {
            $gid=DB::table('gsm_village_groups')->insertGetId(['block_id'=>$bid,'display_name'=>$group,'slug'=>$groupSlug,
                'panchayat_lgd_code'=>$pc?:null,'panchayat_official_name'=>$official?:null,'custom_display'=>$custom!=='',
                'created_at'=>now(),'updated_at'=>now()]);$stats['created']++;
        } else {
            $gid=$g->id;$patch=[];
            if ($pc!=='' && $g->panchayat_lgd_code===null) $patch['panchayat_lgd_code']=$pc;
            if ($official!=='' && $g->panchayat_official_name===null) $patch['panchayat_official_name']=$official;
            if ($patch) DB::table('gsm_village_groups')->where('id',$gid)->update($patch+['updated_at'=>now()]);
        }

        // Code-first lookup is critical: different official villages sometimes have
        // identical names within the SAME block (three such cases in Haryana LGD).
        $existing=$vc!==''?DB::table('gsm_villages')->where('lgd_code',$vc)->first():null;
        $vslug=GsmPolicy::slug($v);
        if (!$existing) {
            $collider=DB::table('gsm_villages')->where('block_id',$bid)->where('slug',$vslug)->first();
            if ($collider && $vc!=='' && $collider->lgd_code!==null && (string)$collider->lgd_code!==$vc) {
                $suffix='-lgd-'.$vc; $vslug=substr($vslug,0,max(1,165-strlen($suffix))).$suffix;
                $collider=DB::table('gsm_villages')->where('block_id',$bid)->where('slug',$vslug)->first();
            }
            $existing=$collider;
        }
        if ($existing) {
            if ((int)$existing->block_id!==(int)$bid || (int)$existing->village_group_id!==(int)$gid)
                throw new \DomainException('VILLAGE_GROUP_CONFLICT_REQUIRES_ADMIN_REVIEW: '.$v);
            if ($vc!=='' && $existing->lgd_code!==null && (string)$existing->lgd_code!==$vc)
                throw new \DomainException('VILLAGE_LGD_CONFLICT: '.$v);
            if ($vc!=='' && $existing->lgd_code===null)
                DB::table('gsm_villages')->where('id',$existing->id)->update(['lgd_code'=>$vc,'updated_at'=>now()]);
            $stats['updated']++;
        } else {
            DB::table('gsm_villages')->insert(['block_id'=>$bid,'village_group_id'=>$gid,'name'=>$v,'slug'=>$vslug,'lgd_code'=>$vc?:null,
                'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
            $stats['created']++;
        }
        if ($pc!=='' && $custom==='' && (!isset($g) || !$g || !$g->custom_display)) {
            $names=DB::table('gsm_villages')->where('village_group_id',$gid)->where('active',true)->orderBy('name')->pluck('name')->all();
            $displayNames=array_map([self::class,'displayName'],$names);
            // Census suffixes differentiate namesakes; don't hide two distinct villages.
            if (count(array_unique($displayNames))!==count(array_unique($names))) $displayNames=$names;
            $joined=implode(' / ',array_unique($displayNames));
            if ($joined!=='' && self::length($joined)<=220) DB::table('gsm_village_groups')->where('id',$gid)
                ->update(['display_name'=>$joined,'updated_at'=>now()]);
        }
    }
    private static function displayName(string $name):string {
        return trim(preg_replace('/\s*\([0-9]+\)\s*$/u','',$name));
    }
    private static function length(string $s):int {return function_exists('mb_strlen') ? mb_strlen($s,'UTF-8') : (preg_match_all('/./us',$s) ?: 0);}
    private static function validCode(string $code):bool {
        return $code===''||(bool)preg_match('/^[0-9]{1,24}$/D',$code);
    }
}
