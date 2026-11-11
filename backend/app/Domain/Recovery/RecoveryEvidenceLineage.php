<?php
namespace App\Domain\Recovery;
use DomainException;
/** Stable across UTC-day reruns; changes when released result evidence or scoring rule changes. */
final class RecoveryEvidenceLineage {
    public static function sha(int $engineVersion,iterable $items):string {
        if($engineVersion<1)throw new DomainException('RECOVERY_ENGINE_VERSION_INVALID');
        $rows=[];$unique=[];
        foreach($items as $item){
            $i=is_array($item)?$item:(array)$item;
            foreach(['result_item_id','result_revision_id','question_sha256','classification','concept_id',
                'difficulty','independent_answer'] as $key)
                if(!array_key_exists($key,$i))throw new DomainException('RECOVERY_LINEAGE_FIELD_MISSING');
            $id=(int)$i['result_item_id'];
            if($id<1 || (int)$i['result_revision_id']<1 ||(int)$i['concept_id']<1 ||
                isset($unique[$id])||!preg_match('/^[a-f0-9]{64}$/D',(string)$i['question_sha256']))
                throw new DomainException('RECOVERY_LINEAGE_INVALID_ITEM');
            $unique[$id]=true;
            $rows[]=[$id,(int)$i['result_revision_id'],(int)$i['concept_id'],
                (string)$i['question_sha256'],(string)$i['classification'],
                (string)$i['difficulty'],(bool)$i['independent_answer']];
        }
        usort($rows,static fn($a,$b)=>$a[0]<=>$b[0]);
        return hash('sha256',json_encode(['schema'=>1,'engine_version'=>$engineVersion,
            'evidence'=>$rows],JSON_THROW_ON_ERROR));
    }
}
