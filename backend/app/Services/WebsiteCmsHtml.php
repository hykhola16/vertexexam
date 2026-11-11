<?php
namespace App\Services;

use Carbon\CarbonImmutable;

final class WebsiteCmsHtml
{
    public function __construct(private readonly WebsiteCms $cms) {}

    private static function e(string $text):string
    {
        return htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
    public function apply(string $html,string $file,bool $homepage=false):string
    {
        $published=$this->cms->published();
        if(!$published)return $html; // Never alter the old public presentation before first CMS Publish.
        $page=pathinfo($file,PATHINFO_FILENAME);
        $html=$this->navigation($html,$published['navigation'],$homepage?'/':'/'.$page);
        $html=$this->footer($html,$published['footer']);
        if($homepage)$html=$this->home($html,$published);
        else $html=$this->infoPage($html,$page,$published);
        $html=str_replace('</head>','<link rel="stylesheet" href="/assets/website-cms-public.css"></head>',$html);
        return $html;
    }
    private function navigation(string $html,array $items,string $page):string
    {
        $links='';
        foreach($items as $item) {
            if(!$item['visible'])continue;
            $current=$item['url']===$page;
            $class=$current?' class="nav-active" aria-current="page"':'';
            $links.='<a href="'.self::e($item['url']).'"'.$class.'>'.self::e($item['label']).'</a>';
        }
        // Existing native mobile menu toggles are preserved.
        $html=preg_replace_callback('~(<nav id="top-nav" class="navigation"[^>]*>).*?(</nav>)~s',
            fn($m)=>$m[1].$links.$m[2],$html,1)??$html;
        return preg_replace_callback('~(<nav id="ve-public-nav" class="ve-header-nav"[^>]*>).*?(</nav>)~s',
            fn($m)=>$m[1].$links.$m[2],$html,1)??$html;
    }
    private function footer(string $html,array $groups):string
    {
        $cards='';
        foreach($groups as $group) {
            $links='';
            foreach($group['links'] as $link) {
                $links.='<a href="'.self::e($link['url']).'">'.self::e($link['label']).'</a>';
            }
            $cards.='<div class="ve-footer-group"><h2>'.self::e($group['title']).'</h2>'.$links.'</div>';
        }
        $replacement='<div class="ve-footer-grid">'.$cards.'</div>'."\n";
        return preg_replace_callback('~<div class="ve-footer-grid">.*?(?=<div class="ve-footer-bottom">)~s',
            fn()=> $replacement,$html,1)??$html;
    }
    private function heading(string $html,array $section):string
    {
        return preg_replace_callback('~(<div class="section-heading"><div><h2>).*?(</h2><p>).*?(</p>)~s',
            fn($m)=>$m[1].self::e($section['title']).$m[2].self::e($section['description']).$m[3],$html,1)??$html;
    }
    private function section(string $fragment,array $value,array $home):string
    {
        $id=$value['id'];
        if($id==='hero'){
            $fragment=preg_replace_callback('~(<h1 id="heroTitle">).*?(</h1>)~s',
                fn($m)=>$m[1].self::e($value['title']).$m[2],$fragment,1)??$fragment;
            $fragment=preg_replace_callback('~(<div class="hero-copy">.*?<p>).*?(</p>)~s',
                fn($m)=>$m[1].self::e($value['description']).$m[2],$fragment,1)??$fragment;
            if($value['cta_label']!=='')
                $fragment=preg_replace_callback('~<a class="btn orange strong" href="[^"]*">.*?</a>~s',
                    fn()=>'<a class="btn orange strong" href="'.self::e($value['cta_url']).'">'.self::e($value['cta_label']).' ›</a>',$fragment,1)??$fragment;
            if($value['image_url']!=='')
                $fragment=preg_replace_callback('~(<div class="dashboard-frame"><img src=")[^"]*(")~s',
                    fn($m)=>$m[1].self::e($value['image_url']).$m[2],$fragment,1)??$fragment;
        }elseif($id==='gsm'){
            if($value['image_url'])
                $fragment=preg_replace_callback('~<div class="gsm-scene"[^>]*>.*?</div>~s',
                    fn()=>'<div class="gsm-scene"><img src="'.self::e($value['image_url']).'" alt="Gram Shiksha Mission promotion"></div>',$fragment,1)??$fragment;
            $fragment=preg_replace_callback('~(<div class="gsm-message"><h2>).*?(</h2><p>).*?(</p>)~s',
                fn($m)=>$m[1].self::e($value['title']).$m[2].self::e($value['description']).$m[3],$fragment,1)??$fragment;
            if($value['cta_label']!=='')
                $fragment=preg_replace_callback('~<a class="btn gsm-btn" href="[^"]*">.*?</a>~s',
                    fn()=>'<a class="btn gsm-btn" href="'.self::e($value['cta_url']).'">'.self::e($value['cta_label']).' ›</a>',$fragment,1)??$fragment;
        }else{
            $fragment=$this->heading($fragment,$value);
            if($id==='exams'){
                $fragment=preg_replace_callback('~(<a class="text-link" href=")[^"]*(")>.*?(</a>)~s',
                    fn($m)=>$m[1].self::e($value['cta_url']).$m[2].self::e($value['cta_label']).' ›'.$m[3],$fragment,1)??$fragment;
                preg_match_all('~<article class="exam-card ([a-z]+)">.*?</article>~s',$fragment,$matches,PREG_SET_ORDER);
                $old=[];foreach($matches as $m)$old[$m[1]]=$m[0];
                $new='';foreach($home['exam_cards'] as $card)if($card['visible'] && isset($old[$card['id']]))$new.=$old[$card['id']];
                if($matches)$fragment=preg_replace_callback('~(<div class="exam-grid">).*?(</div></section>)~s',
                    fn($m)=>$m[1].$new.$m[2],$fragment,1)??$fragment;
                // Exact capture avoids requiring database exam IDs or re-creating billing claims.
            }elseif($id==='features'){
                $cards=[];foreach($home['feature_cards'] as $item)$cards[$item['id']]=$item;
                $icons=['mock'=>'▤','weak'=>'▥','coverage'=>'◈','revision'=>'⟳',
                    'star'=>'★','book'=>'▤','target'=>'◎','clock'=>'◷'];
                $fragment=preg_replace_callback('~<a href="[^"]*" class="feature-card (mock|weak|coverage|revision)">.*?</a>~s',
                    function($m)use($cards,$icons){
                        $item=$cards[$m[1]]??null;
                        if(!$item||!$item['visible'])return '';
                        return '<a href="'.self::e($item['url']).'" class="feature-card '.$m[1].'"><span class="feature-icon">'.$icons[$m[1]].'</span><span><strong>'.
                            self::e($item['title']).'</strong><small>'.self::e($item['description']).'</small></span></a>';
                    },$fragment)??$fragment;
                // Preserve feature card order from the Admin list, not just original markup order.
                $featureHtml='';
                foreach($home['feature_cards'] as $item) {
                    if(!$item['visible'])continue;
                    $icon=$icons[$item['icon']];
                    $featureHtml.='<a href="'.self::e($item['url']).'" class="feature-card '.$item['id'].'"><span class="feature-icon">'.$icon.'</span><span><strong>'.
                        self::e($item['title']).'</strong><small>'.self::e($item['description']).'</small></span></a>';
                }
                $fragment=preg_replace_callback('~(<div class="feature-grid">).*?(</div></section>)~s',
                    fn($m)=>$m[1].$featureHtml.$m[2],$fragment,1)??$fragment;
            }elseif($id==='why'){
                if($value['image_url'])
                    $fragment=preg_replace_callback('~(<div class="why-art"><img src=")[^"]*(")~s',
                        fn($m)=>$m[1].self::e($value['image_url']).$m[2],$fragment,1)??$fragment;
                $list='<ul class="why-list">';
                foreach($home['why_points'] as $point)$list.='<li>'.self::e($point).'</li>';
                $list.='</ul>';
                $fragment=preg_replace_callback('~<ul class="why-list">.*?</ul>~s',fn()=> $list,$fragment,1)??$fragment;
            }
        }
        return $fragment;
    }
    private function banners(array $bannerData):string
    {
        $now=CarbonImmutable::now('UTC');
        $active=array_values(array_filter($bannerData['items'],function($b)use($now){
            if(!$b['active'])return false;
            if($b['start_at'] && CarbonImmutable::parse($b['start_at'])->greaterThan($now))return false;
            if($b['end_at'] && CarbonImmutable::parse($b['end_at'])->lessThanOrEqualTo($now))return false;
            return true;
        }));
        usort($active,fn($a,$b)=>$b['priority']<=>$a['priority']);
        $active=array_slice($active,0,$bannerData['max_visible']);
        if(!$active)return '';
        $out='<section class="ve-cms-banners wrap" aria-label="Website announcements">';
        foreach($active as $b){
            $out.='<article class="ve-cms-banner"><picture>';
            if($b['mobile_image'])$out.='<source media="(max-width:600px)" srcset="'.self::e($b['mobile_image']).'">';
            $out.='<img loading="lazy" src="'.self::e($b['desktop_image']).'" alt="'.self::e($b['title']).'"></picture>';
            $out.='<div class="ve-cms-banner-copy"><h2>'.self::e($b['title']).'</h2><p>'.self::e($b['subtitle']).'</p>';
            if($b['cta_label']!=='')$out.='<a href="'.self::e($b['cta_url']).'">'.self::e($b['cta_label']).'</a>';
            $out.='</div></article>';
        }
        return $out.'</section>';
    }
    private function home(string $html,array $data):string
    {
        $start=strpos($html,'<main id="main">');
        $end=$start===false?false:strpos($html,'</main>',$start);
        if($start===false||$end===false)return $html;
        $body=substr($html,$start+strlen('<main id="main">'),$end-$start-strlen('<main id="main">'));
        $markers=[
          'hero'=>'<section class="hero"',
          'exams'=>'<section class="home-section exams-section',
          'features'=>'<section class="home-section prep-section',
          'whyplans'=>'<div class="wrap why-plans">',
          'gsm'=>'<section class="gsm-promo wrap"',
        ];
        $starts=[];foreach($markers as $key=>$needle){
            $pos=strpos($body,$needle);
            if($pos===false)return $html;
            $starts[$key]=$pos;
        }
        asort($starts);
        if(array_keys($starts)!==array_keys($markers))return $html;
        $keys=array_keys($starts);$chunks=[];
        foreach($keys as $i=>$key){
            $pos=$starts[$key];
            $next=$i+1<count($keys)?$starts[$keys[$i+1]]:strlen($body);
            $chunks[$key]=substr($body,$pos,$next-$pos);
        }
        $pair=$chunks['whyplans'];
        $split=strpos($pair,'<section class="home-section plans-section"');
        if($split===false)return $html;
        $chunks['why']=substr($pair,0,$split).'</div>';
        $chunks['plans']='<div class="wrap why-plans">'.substr($pair,$split);
        unset($chunks['whyplans']);
        $byId=[];foreach($data['homepage']['sections'] as $section)$byId[$section['id']]=$section;
        $out='<div class="ve-cms-home">';
        foreach($data['homepage']['order'] as $id){
            $settings=$byId[$id];
            if(!$settings['visible'])continue;
            $content=$this->section($chunks[$id],$settings,$data['homepage']);
            $kind=in_array($id,['why','plans'],true)?' ve-cms-half':'';
            $out.='<div class="ve-cms-block ve-cms-'.$id.$kind.'">'.$content.'</div>';
        }
        $out.='</div>';
        $replacement='<main id="main">'.$this->banners($data['banners']).$out.'</main>';
        return substr($html,0,$start).$replacement.substr($html,$end+strlen('</main>'));
    }
    private function infoPage(string $html,string $slug,array $data):string
    {
        $page=null;foreach($data['pages'] as $value)if($value['slug']===$slug)$page=$value;
        if($page&&$page['enabled']){
            // Edit intro without replacing important existing legal, contact or payment statements.
            $html=preg_replace_callback('~(<section class="page-hero"[^>]*>.*?<h1>).*?(</h1>.*?<p class="lead">).*?(</p>)~s',
                fn($m)=>$m[1].self::e($page['heading']).$m[2].self::e($page['intro']).$m[3],$html,1)??$html;
            if(trim($page['body'])!==''){
                $body='<section class="ve-cms-page wrap"><h2>'.self::e($page['heading']).'</h2>';
                foreach(preg_split('/\R{2,}/u',trim($page['body'])) as $para)
                    $body.='<p>'.nl2br(self::e($para)).'</p>';
                $body.='</section>';
                $html=str_replace('</main>',$body.'</main>',$html);
            }
        }
        if($slug==='help' && $data['faqs']){
            $faq='<section class="ve-cms-page wrap" aria-label="Frequently asked questions"><h2>अक्सर पूछे जाने वाले प्रश्न / FAQ</h2>';
            foreach($data['faqs'] as $item)if($item['visible'])
                $faq.='<details><summary>'.self::e($item['question']).'</summary><p>'.nl2br(self::e($item['answer'])).'</p></details>';
            $faq.='</section>';
            $html=str_replace('</main>',$faq.'</main>',$html);
        }
        return $html;
    }
}
