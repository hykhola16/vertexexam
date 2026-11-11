<?php
namespace App\Http\Controllers\Api\V1;

use App\Services\WebsiteBrandingHtml;
use App\Services\WebsiteCms;
use Illuminate\Http\Response;

final class PublicCmsPageController
{
    public function __invoke(string $slug, WebsiteCms $cms, WebsiteBrandingHtml $renderer):Response
    {
        $published=$cms->published();
        if(!$published)abort(404);
        $page=null;
        foreach($published['custom_pages']??[] as $item)
            if($item['slug']===$slug && $item['visible'])$page=$item;
        if(!$page)abort(404);
        // Reuse the audited, fixed public layout; never accept user-provided HTML.
        $template=file_get_contents(public_path('about.html'));
        if($template===false)abort(500,'Public layout unavailable.');
        $e=static fn(string $text):string=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $heading=$e($page['title']);$intro=$e($page['intro']);
        $content='<main id="main"><section class="ve-cms-page wrap">';
        $content.='<h1>'.$heading.'</h1><p class="lead">'.$intro.'</p>';
        if($page['image_url'])$content.='<img loading="lazy" alt="'. $heading .'" src="'.$e($page['image_url']).'" style="max-width:100%;height:auto;border-radius:12px">';
        foreach(preg_split('/\R{2,}/u',trim($page['body'])) as $paragraph){
            if(trim($paragraph)==='')continue;
            $content.='<p>'.nl2br($e($paragraph)).'</p>';
        }
        $content.='<p class="cms-disclaimer">Vertex Exam एक स्वतंत्र निजी शैक्षणिक प्लेटफ़ॉर्म है। सरकारी नियमों एवं भर्ती सूचना के लिए संबंधित आधिकारिक वेबसाइट देखें।</p>';
        $content.='</section></main>';
        $template=preg_replace_callback('~<main id="main">.*?</main>~s',static fn()=> $content,$template,1)??$template;
        $template=preg_replace_callback('~<title>.*?</title>~s',static fn()=>'<title>'.$heading.' | Vertex Exam</title>',$template,1)??$template;
        $template=preg_replace_callback('~(<link rel="canonical" href=")[^"]*(")~',
            static fn($m)=>$m[1].'https://vertexexam.in/pages/'.$e($slug).$m[2],$template,1)??$template;
        $template=preg_replace_callback('~(<meta property="og:url" content=")[^"]*(")~',
            static fn($m)=>$m[1].'https://vertexexam.in/pages/'.$e($slug).$m[2],$template,1)??$template;
        $template=preg_replace_callback('~(<meta property="og:title" content=")[^"]*(")~',
            static fn($m)=>$m[1].$heading.$m[2],$template,1)??$template;
        $template=preg_replace_callback('~(<meta property="og:description" content=")[^"]*(")~',
            static fn($m)=>$m[1].$intro.$m[2],$template,1)??$template;
        $template=preg_replace_callback('~(<meta name="description" content=")[^"]*(")~',
            static fn($m)=>$m[1].$intro.$m[2],$template,1)??$template;
        // Source label must not be a known built-in page, to avoid unrelated content overrides.
        return $renderer->renderMarkup($template,public_path('cms-custom-'.$slug.'.html'));
    }
}
