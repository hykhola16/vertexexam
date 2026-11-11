<?php
namespace App\Domain\Taxonomy;
use DomainException;
final class SyllabusRules {
    public static function validateBpsGroup(array $values,string $path):void {
        if($values===[])throw new DomainException("{$path}: at least one active child is required.");
        $sum=0;
        foreach($values as $v){
            if(!is_int($v) || $v<0 || $v>10000)throw new DomainException("{$path}: invalid weight.");
            $sum+=$v;
        }
        if($sum!==10000)throw new DomainException("{$path}: weight total must equal 10000 basis points, got {$sum}.");
    }
    public static function validateDifficulty(int $easy,int $medium,int $hard,string $path):void {
        foreach([$easy,$medium,$hard] as $n){if($n<0 || $n>100)throw new DomainException("{$path}: invalid difficulty percentage.");}
        if($easy!==20||$medium!==50||$hard!==30)
            throw new DomainException("{$path}: fixed difficulty policy requires Easy 20%, Medium 50%, Hard 30%. Apply the preset to legacy subjects before publishing.");
    }
    public static function validateExamTree(array $subjects):void {
        self::validateBpsGroup(array_column($subjects,'weight_bps'),'Exam subjects');
        foreach($subjects as $s){
            $path='Subject '.$s['code'];
            self::validateDifficulty($s['easy_pct'],$s['medium_pct'],$s['hard_pct'],$path);
            self::validateBpsGroup(array_column($s['masters'],'weight_bps'),$path.' masters');
            foreach($s['masters'] as $m){
                self::validateBpsGroup(array_column($m['categories'],'weight_bps'),$path.'/'.$m['code'].' categories');
                foreach($m['categories'] as $c){
                    self::validateBpsGroup(array_column($c['concepts'],'weight_bps'),$path.'/'.$m['code'].'/'.$c['code'].' concepts');
                }
            }
        }
    }
}
