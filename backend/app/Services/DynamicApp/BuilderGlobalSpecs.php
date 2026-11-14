<?php

namespace App\Services\DynamicApp;

/** Preapproved design-only theme and navigation blueprints; never exported in public manifest. */
final class BuilderGlobalSpecs
{
    public const ROUTES = ['HOME','CENTER','MOCKS','WEAKNESS','PRACTICE','RECOVERY','REVISION',
        'ANALYTICS','HISTORY','BOOKMARKS','PROFILE','NOTIFICATIONS','SETTINGS','PLANS'];

    public static function key(string $kind):string
    {
        return match($kind){'theme'=>'GLOBAL_THEME','navigation'=>'GLOBAL_NAV',default=>throw new \InvalidArgumentException('Unknown global studio configuration.')};
    }

    public static function defaults(string $kind):array
    {
        self::key($kind);
        if($kind==='theme')return ['schemaVersion'=>1,'kind'=>'theme',
            'tokens'=>['accent'=>'primary','radiusDp'=>12,'spacingDp'=>12,'textScale'=>'normal']];
        return ['schemaVersion'=>1,'kind'=>'navigation',
            'items'=>array_map(static fn($route)=>['route'=>$route,'visible'=>true],self::ROUTES)];
    }

    public static function validate(string $kind,array $doc):array
    {
        self::key($kind);
        $keys=array_keys($doc);sort($keys);
        $expected=$kind==='theme'?['kind','schemaVersion','tokens']:['items','kind','schemaVersion'];
        if($keys!==$expected||($doc['kind']??null)!==$kind||($doc['schemaVersion']??null)!==1)
            throw new \InvalidArgumentException('Unknown global design document structure.');
        if($kind==='theme'){
            $tokens=$doc['tokens']??null;
            if(!is_array($tokens)||array_is_list($tokens))throw new \InvalidArgumentException('Tokens object required.');
            $names=array_keys($tokens);sort($names);
            if($names!==['accent','radiusDp','spacingDp','textScale'])throw new \InvalidArgumentException('Unknown theme token.');
            if(!in_array($tokens['accent'],['primary','teal','indigo','neutral'],true)||
               !in_array($tokens['textScale'],['normal','large'],true)||
               !is_int($tokens['radiusDp'])||$tokens['radiusDp']<4||$tokens['radiusDp']>24||
               !is_int($tokens['spacingDp'])||$tokens['spacingDp']<4||$tokens['spacingDp']>24)
                throw new \InvalidArgumentException('Unsupported native theme preset.');
        }else{
            $items=$doc['items']??null;
            if(!is_array($items)||!array_is_list($items)||count($items)!==count(self::ROUTES))
                throw new \InvalidArgumentException('All approved native routes must appear once.');
            $seen=[];
            foreach($items as $item){
                if(!is_array($item)||array_is_list($item)||count($item)!==2||
                    !isset($item['route'])||!array_key_exists('visible',$item)||
                    !is_string($item['route'])||!is_bool($item['visible'])||
                    !in_array($item['route'],self::ROUTES,true)||isset($seen[$item['route']]))
                    throw new \InvalidArgumentException('Unsafe, missing or repeated navigation route.');
                if($item['route']==='HOME'&&!$item['visible'])
                    throw new \InvalidArgumentException('HOME must remain visible.');
                $seen[$item['route']]=true;
            }
        }
        return $doc;
    }
}
