<?php

namespace App\Services\DynamicApp;

/**
 * VDAE-04 completion: richly editable, DESIGN-ONLY presentation schema.
 * Its full private draft NEVER enters the public manifest; a strict allowlist projection may be published as V4 native presentation.
 * Reject all unknown keys, executable inputs and remote data/asset URLs.
 */
final class BuilderPresentation
{
    public const ACCENTS = ['primary','secondary','teal','indigo','neutral'];
    public const VARIANTS = ['card','flat','outlined','filled'];
    public const ALIGNMENTS = ['start','center','end'];
    public const DENSITIES = ['compact','balanced','spacious'];
    public const AUDIENCES = ['all','free','premium'];
    public const DEVICES = ['all','compact','expanded'];
    public const LANGUAGES = ['all','hi','en'];
    /** Names are declarative binding references, never arbitrary API routes. */
    private const SOURCES = [
        'categories'=>'exam_catalog','exam_picker'=>'exam_catalog','exam_cards'=>'exam_catalog',
        'active_mocks'=>'mock_catalog','live_tests'=>'mock_catalog','mock_cards'=>'mock_catalog',
        'attempts'=>'attempt_summary','scores'=>'attempt_summary','score'=>'attempt_summary',
        'weak_topics'=>'weakness_summary','evidence'=>'weakness_summary','concept'=>'weakness_summary',
        'due_items'=>'revision_summary','timeline'=>'revision_summary',
        'progress'=>'progress_summary','metrics'=>'progress_summary','charts'=>'progress_summary',
        'plan_cards'=>'plans_summary','benefits'=>'plans_summary',
        'bookmarked_questions'=>'bookmark_summary','leaders'=>'leaderboard_summary',
        'notification_cards'=>'notification_summary',
    ];

    public static function sources(string $widgetId): array
    {
        $real=self::SOURCES[$widgetId]??null;
        return $real===null?['sample']:['sample',$real];
    }

    public static function widget(array $spec):array
    {
        $label=(string)$spec['label'];
        return [
            'id'=>$spec['id'],'visible'=>true,
            'content'=>['titleHi'=>$label,'titleEn'=>$label,'subtitleHi'=>'','subtitleEn'=>''],
            'style'=>['variant'=>'card','accent'=>'primary','density'=>'balanced','align'=>'start','paddingDp'=>12,'radiusDp'=>12],
            'visibilityRule'=>['audience'=>'all','device'=>'all','language'=>'all'],
            'dataSource'=>'sample','mediaId'=>null,
        ];
    }

    public static function convertV1(array $doc,array $screen):array
    {
        if (($doc['schemaVersion']??null)!==1) return $doc;
        $lookup=array_column($screen['widgets'],null,'id');
        $items=[];
        foreach(($doc['widgets']??[]) as $w){
            if(!is_array($w)||!isset($w['id'],$lookup[$w['id']]))return $doc;
            $item=self::widget($lookup[$w['id']]);$item['visible']=$w['visible']??true;$items[]=$item;
        }
        return ['schemaVersion'=>2,'screenId'=>$doc['screenId'],'settings'=>$doc['settings'],'widgets'=>$items];
    }

    public static function validate(array $w,array $spec):array
    {
        $keys=['id','visible','content','style','visibilityRule','dataSource'];
        if(array_key_exists('mediaId',$w))$keys[]='mediaId';
        self::keys($w,$keys,'Invalid widget presentation fields.');
        if(array_key_exists('mediaId',$w)&&$w['mediaId']!==null&&(!is_int($w['mediaId'])||$w['mediaId']<1||$w['mediaId']>2147483647)){
            throw new \InvalidArgumentException('Invalid approved asset ID.');
        }
        if($w['id']!==$spec['id']||!is_bool($w['visible'])) throw new \InvalidArgumentException('Invalid widget identity/visibility.');
        $content=$w['content'];
        self::keys($content,['titleHi','titleEn','subtitleHi','subtitleEn'],'Unknown localized presentation field.');
        foreach($content as $k=>$v)$content[$k]=self::text($v,str_starts_with($k,'title')?100:180);
        $w['content']=$content;
        $style=$w['style'];
        self::keys($style,['variant','accent','density','align','paddingDp','radiusDp'],'Unknown visual style property.');
        foreach(['variant'=>self::VARIANTS,'accent'=>self::ACCENTS,'density'=>self::DENSITIES,'align'=>self::ALIGNMENTS] as $k=>$allowed){
            if(!is_string($style[$k])||!in_array($style[$k],$allowed,true))throw new \InvalidArgumentException('Unsupported style '.$k.'.');
        }
        foreach(['paddingDp','radiusDp'] as $k){
            if(!is_int($style[$k])||$style[$k]<0||$style[$k]>32||$style[$k]%2!==0)throw new \InvalidArgumentException('Invalid style dimension '.$k.'.');
        }
        $rules=$w['visibilityRule'];
        self::keys($rules,['audience','device','language'],'Unknown visibility rule.');
        foreach(['audience'=>self::AUDIENCES,'device'=>self::DEVICES,'language'=>self::LANGUAGES] as $k=>$allowed){
            if(!is_string($rules[$k])||!in_array($rules[$k],$allowed,true))throw new \InvalidArgumentException('Invalid visibility rule '.$k.'.');
        }
        if(($spec['required']??false)&&(!$w['visible']||$rules!==['audience'=>'all','device'=>'all','language'=>'all'])){
            throw new \InvalidArgumentException('Protected native widget must remain visible to every user/device/language.');
        }
        if(!is_string($w['dataSource'])||!in_array($w['dataSource'],self::sources($w['id']),true)){
            throw new \InvalidArgumentException('Unapproved data binding for widget.');
        }
        return $w;
    }

    public static function keys($input,array $keys,string $message):void
    {
        if(!is_array($input)||array_is_list($input)){throw new \InvalidArgumentException($message);}
        $actual=array_keys($input);sort($actual);sort($keys);
        if($actual!==$keys)throw new \InvalidArgumentException($message);
    }

    public static function text($value,int $max):string
    {
        // ConvertEmptyStringsToNull runs before API validation. Optional blank
        // localized content is represented canonically as an empty string in
        // stored drafts and Android presentation contracts.
        if($value===null)$value='';
        if(!is_string($value)||preg_match('//u',$value)!==1||preg_match('/[\x00-\x1F\x7F-\x9F]/u',$value)===1||preg_match_all('/./us',$value)>$max){
            throw new \InvalidArgumentException('Invalid localized presentation text.');
        }
        return $value;
    }
}
