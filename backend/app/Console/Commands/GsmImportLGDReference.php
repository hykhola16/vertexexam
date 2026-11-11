<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** All 7,090 village LGD records, including 966 unresolved mappings, remain in
 * a NON-ELIGIBILITY reference registry until separately reviewed. */
final class GsmImportLGDReference extends Command {
    protected $signature='gsm:import-lgd-reference {registry_csv : All official LGD villages registry CSV} {links_csv : All official village-panchayat links CSV} {--commit : Write validated reference rows to DB}';
    protected $description='Validate and store official Haryana LGD reference data without granting Premium eligibility';

    public function handle():int {
        try {
            $registry=$this->readRows((string)$this->argument('registry_csv'),['village_lgd_code','village_name','district_lgd_code','district_name','subdistrict_lgd_code','subdistrict_name','block_lgd_code','block_name','panchayat_link_count','mapping_status'],10000);
            $links=$this->readRows((string)$this->argument('links_csv'),['village_lgd_code','district_lgd_code','panchayat_lgd_code','panchayat_name'],15000);
            $villages=[];
            foreach ($registry as $r) {
                $v=$r['village_lgd_code'];
                if (!self::code($v) || !self::code($r['district_lgd_code']) || ($r['block_lgd_code']!==''&&!self::code($r['block_lgd_code'])) || !in_array($r['mapping_status'],['VERIFIED_FOR_IMPORT','MISSING_DEVELOPMENT_BLOCK_MAPPING','DISTRICT_BLOCK_MISMATCH','MULTIPLE_PANCHAYAT_LINKS','PANCHAYAT_LGD_CODE_MISSING','PANCHAYAT_LINK_MISSING'],true) && !preg_match('/^(?:MISSING_DEVELOPMENT_BLOCK_MAPPING|DISTRICT_BLOCK_MISMATCH|MULTIPLE_PANCHAYAT_LINKS|PANCHAYAT_LGD_CODE_MISSING|PANCHAYAT_LINK_MISSING)(?:\|(?:MISSING_DEVELOPMENT_BLOCK_MAPPING|DISTRICT_BLOCK_MISMATCH|MULTIPLE_PANCHAYAT_LINKS|PANCHAYAT_LGD_CODE_MISSING|PANCHAYAT_LINK_MISSING))*$/',$r['mapping_status']))
                    throw new \DomainException('INVALID_REGISTRY_ROW: '.$v);
                if (isset($villages[$v]) || self::length($r['village_name'])>160 || $r['village_name']==='' || !ctype_digit($r['panchayat_link_count'])) throw new \DomainException('DUPLICATE_OR_INVALID_VILLAGE: '.$v);
                $villages[$v]=$r;
            }
            $linkFingerprints=[];$counts=[];
            foreach ($links as $r) {
                $v=$r['village_lgd_code'];
                if (!self::code($v) || !isset($villages[$v]) || !self::code($r['district_lgd_code']) || $r['district_lgd_code']!==$villages[$v]['district_lgd_code'] || ($r['panchayat_lgd_code']!==''&&!self::code($r['panchayat_lgd_code'])))
                    throw new \DomainException('INVALID_PANCHAYAT_LINK: '.$v);
                if (self::length($r['panchayat_name'])>220) throw new \DomainException('PANCHAYAT_NAME_TOO_LONG: '.$v);
                $hash=hash('sha256',implode('|',[$v,$r['district_lgd_code'],$r['panchayat_lgd_code'],$r['panchayat_name']]));
                if (isset($linkFingerprints[$hash])) throw new \DomainException('DUPLICATE_PANCHAYAT_LINK: '.$v);
                $linkFingerprints[$hash]=true;
                $counts[$v]=($counts[$v]??0)+1;
            }
            // The reference file stores DISTINCT village-to-panchayat choices; in
            // this source export every raw link is unique.
            foreach ($villages as $v=>$r) {
                if ((int)$r['panchayat_link_count']!==($counts[$v]??0)) throw new \DomainException('PANCHAYAT_LINK_COUNT_MISMATCH: '.$v);
            }
            $result=['villages'=>count($registry),'panchayat_links'=>count($links),
                'verified_for_separate_import'=>count(array_filter($registry,fn($r)=>$r['mapping_status']==='VERIFIED_FOR_IMPORT')),
                'needs_review'=>count(array_filter($registry,fn($r)=>$r['mapping_status']!=='VERIFIED_FOR_IMPORT')),
                'dry_run'=>!$this->option('commit')];
            if ($this->option('commit')) {
                $at=now();
                DB::transaction(function() use($registry,$links,$at){
                    foreach (array_chunk($registry,350) as $chunk) {
                        $batch=[];
                        foreach ($chunk as $r) $batch[]=[
                            'village_lgd_code'=>$r['village_lgd_code'],'village_name'=>$r['village_name'],
                            'district_lgd_code'=>$r['district_lgd_code'],'district_name'=>$r['district_name'],
                            'subdistrict_lgd_code'=>$r['subdistrict_lgd_code']?:null,'subdistrict_name'=>$r['subdistrict_name']?:null,
                            'block_lgd_code'=>$r['block_lgd_code']?:null,'block_name'=>$r['block_name']?:null,
                            'panchayat_link_count'=>(int)$r['panchayat_link_count'],'mapping_status'=>$r['mapping_status'],
                            'created_at'=>$at,'updated_at'=>$at
                        ];
                        DB::table('gsm_lgd_village_registry')->upsert($batch,['village_lgd_code'],[
                            'village_name','district_lgd_code','district_name','subdistrict_lgd_code','subdistrict_name',
                            'block_lgd_code','block_name','panchayat_link_count','mapping_status','updated_at'
                        ]);
                    }
                    foreach (array_chunk($links,350) as $chunk) {
                        $batch=[];
                        foreach ($chunk as $r) $batch[]=[
                            'link_sha256'=>hash('sha256',implode('|',[$r['village_lgd_code'],$r['district_lgd_code'],$r['panchayat_lgd_code'],$r['panchayat_name']])),
                            'village_lgd_code'=>$r['village_lgd_code'],'district_lgd_code'=>$r['district_lgd_code'],
                            'panchayat_lgd_code'=>$r['panchayat_lgd_code']?:null,'panchayat_name'=>$r['panchayat_name']?:null,
                            'created_at'=>$at,'updated_at'=>$at
                        ];
                        DB::table('gsm_lgd_village_panchayat_links')->upsert($batch,['link_sha256'],['village_lgd_code','district_lgd_code','panchayat_lgd_code','panchayat_name','updated_at']);
                    }
                },3);
            }
            $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage()); return self::FAILURE;
        }
    }
    private function readRows(string $path,array $expected,int $max):array {
        $f=fopen($path,'rb');if (!$f) throw new \RuntimeException('CANNOT_OPEN_REFERENCE_CSV');
        try {
            $header=fgetcsv($f);if (!$header) throw new \DomainException('EMPTY_REFERENCE_CSV');
            $header=array_map(fn($v)=>trim(preg_replace('/^\xEF\xBB\xBF/','',$v)),$header);
            if ($header!==$expected) throw new \DomainException('REFERENCE_COLUMNS_MISMATCH: '.$path);
            $rows=[];
            while (($values=fgetcsv($f))!==false) {
                if (count($values)!==count($header)) throw new \DomainException('REFERENCE_ROW_COLUMN_MISMATCH: '.$path);
                $rows[]=array_combine($header,array_map('trim',$values));
                if (count($rows)>$max) throw new \DomainException('REFERENCE_TOO_MANY_ROWS: '.$path);
            }
            if (!$rows) throw new \DomainException('EMPTY_REFERENCE_ROWS');
            return $rows;
        } finally {fclose($f);}
    }
    private static function length(string $s):int {return function_exists('mb_strlen') ? mb_strlen($s,'UTF-8') : (preg_match_all('/./us',$s) ?: 0);}
    private static function code(string $v):bool{return (bool)preg_match('/^[0-9]{1,24}$/D',$v);}
}
