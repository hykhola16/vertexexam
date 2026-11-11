<?php
namespace App\Domain\Mocks;
/** Canonical, portable fingerprints with no dependency on mutable authoring rows. */
final class FrozenPaperHash {
    public static function paper(array $rows):string {
        return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    public static function publication(array $version):string {
        $fields=['mock_test_id','exam_id','version','syllabus_version_id','pattern_version_id',
            'question_count','duration_seconds','test_type','name_en','name_hi',
            'blueprint_snapshot','pattern_snapshot','paper_sha256'];
        $values=[];
        foreach($fields as $field)$values[$field]=$version[$field]??null;
        foreach(['mock_test_id','exam_id','version','syllabus_version_id','pattern_version_id','question_count','duration_seconds'] as $key)
            $values[$key]=(int)$values[$key];
        return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
}
