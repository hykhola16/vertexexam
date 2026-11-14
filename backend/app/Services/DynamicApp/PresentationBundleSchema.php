<?php

namespace App\Services\DynamicApp;

/** VDAE advanced screens: immutable, declarative layout only. No executable actions. */
final class PresentationBundleSchema
{
    public const SCHEMA = 4;
    public const MIN_NATIVE_VERSION = 39;
    public const MAX_BYTES = 262144;
    public const CAPABILITY = 'screen_widgets.v3';

    /** Native widgets are compiled; a release changes only presentation, never their behaviour. */
    public static function eligible(string $screen): bool
    {
        $spec = BuilderCatalog::find($screen);
        return $spec !== null && $screen !== 'HOME' && $screen !== 'INSTRUCTIONS' && $spec['mode'] !== 'native';
    }

    public static function protected(string $screen): bool
    {
        $spec=BuilderCatalog::find($screen);
        return $spec!==null && $screen!=='HOME' && !self::eligible($screen);
    }

    public static function publishable(string $screen): bool
    { return self::eligible($screen) || self::protected($screen); }

    private static function nativeText(string $text, int $max): void
    {
        if (preg_match('//u',$text)!==1 || preg_match('/[\x00-\x1F\x7F-\x9F]/u',$text))
            throw new \InvalidArgumentException('Unsafe display text.');
        $unicode = function_exists('iconv') ? iconv('UTF-8','UTF-16LE',$text) : false;
        $length = $unicode!==false ? strlen($unicode)/2 : preg_match_all('/./us',$text) + preg_match_all('/[\x{10000}-\x{10FFFF}]/u',$text);
        if($length>$max)throw new \InvalidArgumentException('Display text is too long for native renderer.');
    }

    /** Resolver is required for media; only allowlisted, existing admin assets may be published. */
    public static function project(string $screen, array $draft, ?callable $resolveAsset=null): array
    {
        if(!self::publishable($screen))throw new \InvalidArgumentException('Unregistered presentation screen.');
        BuilderCatalog::validateStage($screen,$draft);
        $spec=BuilderCatalog::find($screen);
        if($draft['schemaVersion']===1)$draft=BuilderPresentation::convertV1($draft,$spec);
        if($draft['schemaVersion']!==2)throw new \InvalidArgumentException('V2 draft required.');
        $options=array_intersect_key($draft['settings'],array_fill_keys(
            ['titleHi','titleEn','subtitleHi','subtitleEn','accent','layoutPreset'],true));
        foreach(['titleHi'=>100,'titleEn'=>100,'subtitleHi'=>180,'subtitleEn'=>180] as $key=>$max)
            self::nativeText($options[$key],$max);
        if(self::protected($screen)) {
            // Deliberately ignore protected widget order, visibility, text and targeting.
            // Theme token affects MaterialTheme only, not exam/OTP/consent/player elements.
            return ['screenId'=>$screen,'mode'=>'protected','settings'=>[
                'accent'=>$options['accent'],'layoutPreset'=>$options['layoutPreset']
            ],'widgets'=>[]];
        }
        $ordered=[];
        foreach($draft['widgets'] as $widget){
            foreach(['titleHi'=>100,'titleEn'=>100,'subtitleHi'=>180,'subtitleEn'=>180] as $key=>$max)
                self::nativeText($widget['content'][$key],$max);
            $media=null;
            if($widget['mediaId']!==null){
                if(!$resolveAsset)throw new \InvalidArgumentException('Media resolver required.');
                $media=$resolveAsset($widget['mediaId']);
                if(!is_array($media) || array_keys($media)!==['id','sha256','bytes','width','height','mime']
                  || !is_int($media['id']) || $media['id']!==$widget['mediaId']
                  || !is_string($media['sha256']) || !preg_match('/^[a-f0-9]{64}$/D',$media['sha256'])
                  || !in_array($media['mime'],['image/jpeg','image/png','image/webp'],true)
                  || !is_int($media['bytes']) || $media['bytes']<1 || $media['bytes']>2097152
                  || !is_int($media['width']) || !is_int($media['height'])
                  || $media['width']<1 || $media['height']<1
                  || $media['width']>4096 || $media['height']>4096
                  || $media['width']*$media['height']>16000000)
                   throw new \InvalidArgumentException('Invalid published media descriptor.');
            }
            $ordered[]=['id'=>$widget['id'],'visible'=>$widget['visible'],
                'content'=>$widget['content'],'style'=>$widget['style'],
                'visibilityRule'=>$widget['visibilityRule'],
                'dataSource'=>$widget['dataSource'],'media'=>$media];
        }
        return ['screenId'=>$screen,'mode'=>'widgets','settings'=>$options,'widgets'=>$ordered];
    }

    /** Upgrade previously published V3 immutable records in-memory when creating a V4 release. */
    public static function migrateScreens(array $doc): array
    {
        $screens=$doc['screens']??[];
        if(($doc['schemaVersion']??null)===self::SCHEMA)return $screens;
        if(($doc['schemaVersion']??null)!==3)throw new \InvalidArgumentException('Unsupported historic release.');
        foreach($screens as $id=>&$screen){
            if(!self::eligible((string)$id))throw new \InvalidArgumentException('Unsupported legacy screen.');
            $screen['mode']='widgets';
            foreach($screen['widgets'] as &$w){
                $w['visibilityRule']=['audience'=>'all','device'=>'all','language'=>'all'];
                $w['dataSource']='sample';
                $w['media']=null;
            }
            unset($w);
        }
        unset($screen);
        return $screens;
    }

    public static function encode(int $version,array $screens):string
    {
        if($version<1 || count($screens)<1 || count($screens)>27)
            throw new \InvalidArgumentException('Invalid release.');
        foreach($screens as $screen=>$projection)
            if(!self::publishable((string)$screen)||($projection['screenId']??null)!==$screen)
                throw new \InvalidArgumentException('Invalid bundle screen.');
        ksort($screens,SORT_STRING);
        $json=json_encode(['schemaVersion'=>self::SCHEMA,'releaseVersion'=>$version,
            'minAppVersionCode'=>self::MIN_NATIVE_VERSION,'screens'=>(object)$screens],
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if(strlen($json)>self::MAX_BYTES)throw new \InvalidArgumentException('Bundle exceeds 256 KiB.');
        return $json;
    }
}
