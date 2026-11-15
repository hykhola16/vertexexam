<?php
namespace App\Domain\Mocks;
/** Canonical, portable fingerprints with no dependency on mutable authoring rows. */
final class FrozenPaperHash {
    public static function paper(array $rows):string {
        return self::digest($rows);
    }
    public static function publication(array $version):string {
        $fields=['mock_test_id','exam_id','version','syllabus_version_id','pattern_version_id',
            'question_count','duration_seconds','test_type','name_en','name_hi',
            'blueprint_snapshot','pattern_snapshot','paper_sha256'];
        $values=[];
        foreach($fields as $field)$values[$field]=$version[$field]??null;
        foreach(['mock_test_id','exam_id','version','syllabus_version_id','pattern_version_id','question_count','duration_seconds'] as $key)
            $values[$key]=(int)$values[$key];
        return self::digest($values);
    }
    /** Compatibility for papers published before canonical JSON hashing was introduced. */
    public static function legacyPaper(array $rows):string {
        return self::legacyDigest($rows);
    }
    /** Compatibility for publication snapshots created by the legacy hash implementation. */
    public static function legacyPublication(array $version):string {
        $fields=['mock_test_id','exam_id','version','syllabus_version_id','pattern_version_id',
            'question_count','duration_seconds','test_type','name_en','name_hi',
            'blueprint_snapshot','pattern_snapshot','paper_sha256'];
        $values=[];
        foreach($fields as $field)$values[$field]=$version[$field]??null;
        foreach(['mock_test_id','exam_id','version','syllabus_version_id','pattern_version_id','question_count','duration_seconds'] as $key)
            $values[$key]=(int)$values[$key];
        return self::legacyDigest($values);
    }
    private static function digest(array $value):string {
        return self::legacyDigest(self::canonicalize($value));
    }
    private static function legacyDigest(array $value):string {
        return hash('sha256',json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    }
    /** MySQL JSON may reorder object keys; lists retain their editorial order. */
    private static function canonicalize(mixed $value):mixed {
        if(!is_array($value))return $value;
        if(array_is_list($value))return array_map([self::class,'canonicalize'],$value);
        ksort($value,SORT_STRING);
        foreach($value as $key=>$item)$value[$key]=self::canonicalize($item);
        return $value;
    }
}
