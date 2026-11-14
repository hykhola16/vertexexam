<?php
declare(strict_types=1);

namespace Carbon {
    // The portable renderer needs only the empty-banner current-time path.
    class CarbonImmutable {
        public static function now(string $zone='UTC'):self { return new self(); }
    }
}
namespace Illuminate\Validation {
    class ValidationException extends \RuntimeException {
        public static function withMessages(array $messages): self {
            return new self(implode('; ',array_map('strval',array_values($messages))));
        }
    }
}
namespace {
    function config(string $name, $fallback=null) {
        if ($name==='website_cms') return require __DIR__.'/../backend/config/website_cms.php';
        return $fallback;
    }
    function public_path(string $name=''):string {
        return __DIR__.'/../backend/public'.($name?'/'.$name:'');
    }
    require __DIR__.'/../backend/app/Services/WebsiteCms.php';
    require __DIR__.'/../backend/app/Services/WebsiteCmsHtml.php';

    $cms=(new \ReflectionClass(\App\Services\WebsiteCms::class))->newInstanceWithoutConstructor();
    $defaults=config('website_cms');
    $cms->validateDocument($defaults);
    $shifted=$defaults;
    $shifted['homepage']['order']=array_reverse($shifted['homepage']['order']);
    $shifted['homepage']['exam_cards']=array_reverse($shifted['homepage']['exam_cards']);
    $shifted['homepage']['feature_cards']=array_reverse($shifted['homepage']['feature_cards']);
    $cms->validateDocument($shifted);
    $blocked=0;
    $reject=function(array $doc)use($cms,&$blocked):void{
        try{$cms->validateDocument($doc);throw new \RuntimeException('Accepted unsafe document');}
        catch(\Illuminate\Validation\ValidationException $exception){$blocked++;}
    };
    $bad=$defaults;$bad['navigation'][0]['url']='javascript:alert(1)';$reject($bad);
    $bad=$defaults;$bad['navigation'][0]['visible']=false;$reject($bad);
    $bad=$defaults;$bad['footer'][3]['links']=[];$reject($bad);
    $bad=$defaults;$bad['homepage']['order'][]='other';$reject($bad);
    $bad=$defaults;$bad['banners']['max_visible']=15;$reject($bad);
    $bad=$defaults;$bad['pages'][0]['enabled']=true;$reject($bad);
    $bad=$defaults;$bad['homepage']['sections'][0]['image_url']='https://example.com/x.png';$reject($bad);
    assert($blocked===7);

    $view=(new \ReflectionClass(\App\Services\WebsiteCmsHtml::class))->newInstanceWithoutConstructor();
    $method=(new \ReflectionClass(\App\Services\WebsiteCmsHtml::class))->getMethod('navigation');
    $content='<nav id="ve-public-nav" class="ve-header-nav"><a href="/old">Old</a></nav>';
    $new=$method->invoke($view,$content,$defaults['navigation'],'/about');
    assert(str_contains($new,'href="/about"'));
    assert(!str_contains($new,'href="/old"'));
    $footer=(new \ReflectionClass(\App\Services\WebsiteCmsHtml::class))->getMethod('footer');
    $content='<div class="ve-footer-grid"><div class="ve-footer-group">Static</div></div><div class="ve-footer-bottom">End</div>';
    $new=$footer->invoke($view,$content,$defaults['footer']);
    assert(str_contains($new,'/privacy'));
    assert(str_contains($new,'/data-rights'));
    assert(!str_contains($new,'>Static<'));
    $homepage=(new \ReflectionClass(\App\Services\WebsiteCmsHtml::class))->getMethod('home');
    $raw=file_get_contents(__DIR__.'/../web/index.html');
    assert(is_string($raw));
    $rendered=$homepage->invoke($view,$raw,$defaults);
    foreach(['ve-cms-hero','ve-cms-exams','ve-cms-features','ve-cms-why','ve-cms-plans','ve-cms-gsm'] as $id) {
        assert(str_contains($rendered,$id),'Missing rendered section: '.$id);
    }
    assert(str_contains($rendered,'<div class="ve-cms-banners')===false,'No banner should render from empty defaults.');
    $alt=$defaults;
    $alt['homepage']['order']=array_reverse($alt['homepage']['order']);
    foreach($alt['homepage']['sections'] as &$section)if($section['id']==='plans')$section['visible']=false;
    unset($section);
    $reordered=$homepage->invoke($view,$raw,$alt);
    assert(strpos($reordered,'ve-cms-gsm')<strpos($reordered,'ve-cms-hero'),'Order did not change.');
    assert(!str_contains($reordered,'ve-cms-plans'),'Hidden section remained visible.');
    echo "Website CMS renderer: six homepage blocks rendered; reorder and visibility confirmed.\n";
    echo "Website CMS portable contract: default and reorder accepted; 7 unsafe documents blocked; nav/footer rendered.\n";
}
