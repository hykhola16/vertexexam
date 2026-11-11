<?php
namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class WebsiteCms
{
    public function __construct(private readonly AuditWriter $audit) {}

    private function defaults(): array { return (array) config('website_cms', []); }
    private function decode(?string $json): ?array
    {
        if (!$json) return null;
        $value = json_decode($json, true);
        return is_array($value) ? $value : null;
    }
    private function row(): ?object { return DB::table('website_cms_state')->where('id', 1)->first(); }
    private function ensure(): void
    {
        DB::table('website_cms_state')->insertOrIgnore([
            'id'=>1,'draft_json'=>null,'published_json'=>null,'revision'=>0,'published_version'=>0,
            'scheduled_json'=>null,'scheduled_at'=>null,'scheduled_by'=>null,'schedule_reason'=>null,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }
    private function checkRevision(object $row,int $expected): void
    {
        if ((int)$row->revision!==$expected) throw ValidationException::withMessages([
            'expected_revision'=>'Another admin updated this website content. Refresh before saving.'
        ]);
    }
    public function published(): ?array
    {
        return $this->decode($this->row()?->published_json);
    }
    public function overview(): array
    {
        $row=$this->row();
        $default=$this->defaults();
        return [
            'revision'=>(int)($row->revision??0),
            'published_version'=>(int)($row->published_version??0),
            'draft'=>$this->decode($row?->draft_json) ?? $this->decode($row?->published_json) ?? $default,
            'published'=>$this->decode($row?->published_json),
            'defaults'=>$default,
            'scheduled_at'=>$row?->scheduled_at,
            'scheduled_by'=>$row?->scheduled_by,
            'history'=>DB::table('website_cms_versions')->orderByDesc('version')->limit(30)
                ->get(['version','reason','published_at','published_by'])->all(),
        ];
    }

    private function image(string $value): void
    {
        if ($value==='') return;
        if (str_starts_with($value,'/assets/')) {
            if (!preg_match('~^/assets/[a-z0-9/_-]+\.(png|jpg|jpeg|webp)$~i',$value)
                || !is_file(public_path(ltrim($value,'/')))) {
                throw ValidationException::withMessages(['image_url'=>'Choose an existing approved website image or upload a new one.']);
            }
            return;
        }
        if (!preg_match('~^/storage/website-cms/[A-Za-z0-9_-]{40}\.(png|jpg|jpeg|webp)$~',$value)
            || !DB::table('website_cms_media')->where('path',substr($value,strlen('/storage/')))
                ->whereNull('archived_at')->exists()
            || !Storage::disk('public')->exists(substr($value,strlen('/storage/')))) {
            throw ValidationException::withMessages(['image_url'=>'Image is unavailable. Upload or select a valid image.']);
        }
    }

    private static function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value,'UTF-8') : (preg_match_all('/./us',$value) ?: 0);
    }
    private function link(string $value): void
    {
        // Only known Vertex Exam paths, no arbitrary external domains, JS URIs or open redirects.
        $allowed=['/','/exams','/features','/pricing','/about','/help','/contact',
          '/student#/login','/student#/register','/student#/plans','/student#/test-center',
          '/student#/practice','/student#/weakness','/student#/revision','/student#/support',
          '/gsm','/gsm/register','/privacy','/terms','/refunds','/cancellation',
          '/delivery','/grievance','/data-rights','/contact#public-contact'];
        if (preg_match('~^/pages/[a-z][a-z0-9-]{2,59}$~',$value)) return;
        if (!in_array($value,$allowed,true)) throw ValidationException::withMessages([
            'link'=>'For security, choose one of the supported internal Website destinations.'
        ]);
    }
    public function validateDocument(array $doc): void
    {
        $defaults=$this->defaults();
        if (array_keys($doc)!==array_keys($defaults)) throw ValidationException::withMessages([
            'content'=>'Website content sections do not match the approved schema.'
        ]);
        $home=$doc['homepage']??null;
        if(!is_array($home)||!isset($home['sections'],$home['order'])||!is_array($home['sections'])||!is_array($home['order']))
            throw ValidationException::withMessages(['homepage'=>'Homepage sections and order are required.']);
        $ids=array_column($defaults['homepage']['sections'],'id');
        if (array_keys($home)!==['sections','order','exam_cards','feature_cards','why_points'] || count($home['sections'])!==count($ids)
            || count($home['order'])!==count($ids)
            || count(array_unique($home['order']))!==count($ids)
            || array_diff($ids,$home['order'])!==[]) {
            throw ValidationException::withMessages(['homepage'=>'Every approved homepage section must have exactly one position.']);
        }
        $seen=[];
        foreach($home['sections'] as $item) {
            if (!is_array($item)||array_keys($item)!==['id','visible','title','description','cta_label','cta_url','image_url']
                || !in_array($item['id'],$ids,true)||in_array($item['id'],$seen,true)
                || !is_bool($item['visible'])
                || !is_string($item['title'])||self::length($item['title'])<2||self::length($item['title'])>170
                || !is_string($item['description'])||self::length($item['description'])>500
                || !is_string($item['cta_label'])||self::length($item['cta_label'])>75
                || !is_string($item['cta_url'])||!is_string($item['image_url'])) {
                throw ValidationException::withMessages(['homepage'=>'Invalid homepage section settings.']);
            }
            if ($item['cta_label']!=='') $this->link($item['cta_url']);
            elseif ($item['cta_url']!=='') $this->link($item['cta_url']);
            $this->image($item['image_url']);$seen[]=$item['id'];
        }

        $examIds=['cet','police','group','ssc','railway'];
        if(!is_array($home['exam_cards']) || count($home['exam_cards'])!==5
           || array_diff($examIds,array_column($home['exam_cards'],'id'))!==[]
           || count(array_unique(array_column($home['exam_cards'],'id')))!==5)
            throw ValidationException::withMessages(['homepage'=>'Exam card list must contain each supported exam exactly once.']);
        foreach($home['exam_cards'] as $card)
            if(!is_array($card)||array_keys($card)!==['id','visible']||!is_bool($card['visible']))
                throw ValidationException::withMessages(['homepage'=>'Invalid exam card settings.']);
        $featureIds=['mock','weak','coverage','revision'];
        if(!is_array($home['feature_cards'])||count($home['feature_cards'])!==4
            || array_diff($featureIds,array_column($home['feature_cards'],'id'))!==[]
            || count(array_unique(array_column($home['feature_cards'],'id')))!==4)
            throw ValidationException::withMessages(['homepage'=>'Four fixed feature cards are required.']);
        foreach($home['feature_cards'] as $card){
            if(!is_array($card)||array_keys($card)!==['id','visible','icon','title','description','url']
              || !is_bool($card['visible']) || !is_string($card['icon'])
              || !in_array($card['icon'],['mock','weak','coverage','revision','star','book','target','clock'],true)
              || !is_string($card['title'])
              || trim($card['title'])===''||self::length($card['title'])>80
              || !is_string($card['description'])||self::length($card['description'])>240
              || !is_string($card['url']))
                throw ValidationException::withMessages(['homepage'=>'Invalid feature card settings.']);
            $this->link($card['url']);
        }
        if(!is_array($home['why_points'])||count($home['why_points'])<3||count($home['why_points'])>8)
            throw ValidationException::withMessages(['homepage'=>'Use between 3 and 8 Why Vertex Exam benefit points.']);
        foreach($home['why_points'] as $point)
            if(!is_string($point)||trim($point)===''||self::length($point)>200)
                throw ValidationException::withMessages(['homepage'=>'Invalid benefit text.']);
        $nav=$doc['navigation'];$required=['home'=>'/','exams'=>'/exams','plans'=>'/pricing'];
        if(!is_array($nav)||count($nav)<3||count($nav)>12)throw ValidationException::withMessages(['navigation'=>'Navigation needs 3–12 links.']);
        $navSeen=[];
        foreach($nav as $link){
            if(!is_array($link)||array_keys($link)!==['id','label','url','visible'] ||
               !is_string($link['id'])||!preg_match('/^[a-z][a-z0-9_-]{1,30}$/',$link['id'])
               ||in_array($link['id'],$navSeen,true)||!is_string($link['label'])||
               trim($link['label'])===''||self::length($link['label'])>40||
               !is_bool($link['visible'])||!is_string($link['url'])) {
               throw ValidationException::withMessages(['navigation'=>'Invalid menu entry or duplicate menu ID.']);
            }
            $this->link($link['url']);$navSeen[]=$link['id'];
        }
        foreach($required as $key=>$url) {
            $matches=array_values(array_filter($nav,fn($n)=>$n['id']===$key));
            if(count($matches)!==1||!$matches[0]['visible']||$matches[0]['url']!==$url)
                throw ValidationException::withMessages(['navigation'=>"Required {$key} menu link must remain visible."]);
        }
        $footer=$doc['footer'];
        if(!is_array($footer)||count($footer)<4||count($footer)>6)throw ValidationException::withMessages(['footer'=>'Footer requires 4–6 columns.']);
        $footerSeen=[];$allPaths=[];
        foreach($footer as $group) {
            if(!is_array($group)||array_keys($group)!==['id','title','links']
                ||!is_string($group['id'])||!preg_match('/^[a-z][a-z0-9_-]{1,30}$/',$group['id'])
                ||in_array($group['id'],$footerSeen,true)
                ||!is_string($group['title'])||trim($group['title'])===''||self::length($group['title'])>60
                ||!is_array($group['links'])||count($group['links'])>12) {
                throw ValidationException::withMessages(['footer'=>'Invalid footer column.']);
            }
            $footerSeen[]=$group['id'];
            foreach($group['links'] as $link) {
                if(!is_array($link)||array_keys($link)!==['label','url']||
                    !is_string($link['label'])||trim($link['label'])===''||self::length($link['label'])>60
                    ||!is_string($link['url']))throw ValidationException::withMessages(['footer'=>'Invalid footer link.']);
                $this->link($link['url']);$allPaths[]=$link['url'];
            }
        }
        foreach(['/privacy','/terms','/refunds','/cancellation','/delivery','/grievance','/data-rights'] as $legal) {
            if(!in_array($legal,$allPaths,true))throw ValidationException::withMessages(['footer'=>'Mandatory legal/support link cannot be removed: '.$legal]);
        }
        $banners=$doc['banners'];
        if(!is_array($banners)||array_keys($banners)!==['max_visible','items']
           ||!is_int($banners['max_visible'])||$banners['max_visible']<1||$banners['max_visible']>8
           ||!is_array($banners['items'])||count($banners['items'])>30)
            throw ValidationException::withMessages(['banners'=>'Banner limit must be 1–8; maximum 30 saved banners.']);
        $bannerSeen=[];
        foreach($banners['items'] as $banner){
            if(!is_array($banner)||array_keys($banner)!==['id','title','subtitle','desktop_image','mobile_image','cta_label','cta_url','active','priority','start_at','end_at']
                ||!is_string($banner['id'])||!preg_match('/^banner-[a-z0-9]{8,24}$/',$banner['id'])
                ||in_array($banner['id'],$bannerSeen,true)||!is_string($banner['title'])
                ||trim($banner['title'])===''||self::length($banner['title'])>150
                ||!is_string($banner['subtitle'])||self::length($banner['subtitle'])>400
                ||!is_string($banner['cta_label'])||self::length($banner['cta_label'])>65
                ||!is_string($banner['cta_url'])||!is_bool($banner['active'])
                ||!is_int($banner['priority'])||abs($banner['priority'])>100
                ||!is_string($banner['desktop_image'])||!is_string($banner['mobile_image'])) {
                throw ValidationException::withMessages(['banners'=>'Invalid banner fields or duplicate banner.']);
            }
            if(!$banner['desktop_image'])throw ValidationException::withMessages(['banners'=>'Desktop banner image is required.']);
            $this->image($banner['desktop_image']);$this->image($banner['mobile_image']);
            if($banner['cta_label']!=='')$this->link($banner['cta_url']);
            if(!is_null($banner['start_at']) && !is_string($banner['start_at']))throw ValidationException::withMessages(['banners'=>'Invalid start date.']);
            if(!is_null($banner['end_at']) && !is_string($banner['end_at']))throw ValidationException::withMessages(['banners'=>'Invalid end date.']);
            if(($banner['start_at'] && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/',$banner['start_at']))
                ||($banner['end_at'] && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/',$banner['end_at'])))
                throw ValidationException::withMessages(['banners'=>'Use an IST date picker to generate ISO UTC timestamps.']);
            try {
                $start=$banner['start_at']?CarbonImmutable::parse($banner['start_at']):null;
                $end=$banner['end_at']?CarbonImmutable::parse($banner['end_at']):null;
            } catch(\Throwable) {
                throw ValidationException::withMessages(['banners'=>'Invalid banner schedule date.']);
            }
            if(($start && $start->getTimezone()->getName()!=='UTC' && !str_ends_with($banner['start_at'],'Z'))
               || ($end && $end->getTimezone()->getName()!=='UTC' && !str_ends_with($banner['end_at'],'Z')))
               throw ValidationException::withMessages(['banners'=>'Use ISO UTC timestamps from the IST picker.']);
            if($start && $end && $start->greaterThanOrEqualTo($end))
                throw ValidationException::withMessages(['banners'=>'End time must be later than start time.']);
            $bannerSeen[]=$banner['id'];
        }
        $pages=$doc['pages'];$supported=['about','features','help'];
        if(!is_array($pages)||count($pages)!==3||array_column($pages,'slug')!==$supported)
            throw ValidationException::withMessages(['pages'=>'Only About, Features and Help pages may be visually edited here.']);
        foreach($pages as $page) {
            if(!is_array($page)||array_keys($page)!==['slug','enabled','heading','intro','body']
                ||!is_bool($page['enabled']) || !is_string($page['heading'])||self::length($page['heading'])>150
                ||!is_string($page['intro'])||self::length($page['intro'])>500
                ||!is_string($page['body'])||self::length($page['body'])>6000)
                throw ValidationException::withMessages(['pages'=>'Invalid informational page content.']);
            if($page['enabled'] && (trim($page['heading'])==='' || trim($page['intro'])===''))
                throw ValidationException::withMessages(['pages'=>'Enabled pages need heading and intro.']);
        }
        if(!is_array($doc['faqs'])||count($doc['faqs'])>25)
            throw ValidationException::withMessages(['faqs'=>'Up to 25 FAQ entries supported.']);

        $custom=$doc['custom_pages'];
        if(!is_array($custom)||count($custom)>20)
            throw ValidationException::withMessages(['custom_pages'=>'Maximum 20 custom information pages supported.']);
        $slugs=[];
        foreach($custom as $page){
            if(!is_array($page)||array_keys($page)!==['slug','title','intro','body','image_url','visible']
               ||!is_string($page['slug'])||!preg_match('/^[a-z][a-z0-9-]{2,59}$/',$page['slug'])
               ||in_array($page['slug'],$slugs,true)
               ||!is_string($page['title'])||trim($page['title'])===''||self::length($page['title'])>150
               ||!is_string($page['intro'])||self::length($page['intro'])>500
               ||!is_string($page['body'])||self::length($page['body'])>10000
               ||!is_string($page['image_url'])||!is_bool($page['visible']))
                throw ValidationException::withMessages(['custom_pages'=>'Invalid custom page fields or duplicate page.']);
            $this->image($page['image_url']);$slugs[]=$page['slug'];
        }
        // Custom links must point to a real, visible content page; never to an unreviewed 404.
        $pageRefs=array_merge(array_column($nav,'url'),$allPaths,
            array_column($home['sections'],'cta_url'),array_column($home['feature_cards'],'url'),
            array_column($banners['items'],'cta_url'));
        $visibleCustom=array_column(array_filter($custom,fn($p)=>$p['visible']),'slug');
        foreach($pageRefs as $url)if(is_string($url)&&str_starts_with($url,'/pages/')){
            if(!in_array(substr($url,strlen('/pages/')),$visibleCustom,true))
                throw ValidationException::withMessages(['custom_pages'=>'A linked custom page must exist and be visible: '.$url]);
        }
        foreach($doc['faqs'] as $faq){
            if(!is_array($faq)||array_keys($faq)!==['question','answer','visible']
                ||!is_string($faq['question'])||trim($faq['question'])===''||self::length($faq['question'])>240
                ||!is_string($faq['answer'])||trim($faq['answer'])===''||self::length($faq['answer'])>2500
                ||!is_bool($faq['visible']))throw ValidationException::withMessages(['faqs'=>'Invalid FAQ entry.']);
        }
    }

    public function save(array $doc,int $expected,int $actor,?string $requestId):array
    {
        DB::transaction(function()use($doc,$expected,$actor,$requestId):void{
            $this->ensure();$row=DB::table('website_cms_state')->where('id',1)->lockForUpdate()->first();
            $this->checkRevision($row,$expected);
            $this->validateDocument($doc);
            DB::table('website_cms_state')->where('id',1)->update([
                'draft_json'=>json_encode($doc,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                'revision'=>$expected+1,'updated_at'=>now(),
            ]);
            $this->audit->record($actor,'website.cms.draft_saved','website_cms','1',['revision'=>$expected+1],$requestId);
        },3);
        return $this->overview();
    }
    private function release(object $row,string $snapshot,int $actor,string $reason,?string $requestId,string $action):void
    {
        $doc=$this->decode($snapshot);
        if(!$doc)throw ValidationException::withMessages(['draft'=>'Invalid content snapshot.']);
        $this->validateDocument($doc);
        $newVersion=(int)$row->published_version+1;
        DB::table('website_cms_versions')->insert([
            'version'=>$newVersion,'snapshot_json'=>$snapshot,'reason'=>$reason,
            'published_by'=>$actor,'published_at'=>now()
        ]);
        DB::table('website_cms_state')->where('id',1)->update([
            'published_json'=>$snapshot,'published_version'=>$newVersion,
            'scheduled_json'=>null,'scheduled_at'=>null,'scheduled_by'=>null,'schedule_reason'=>null,
            'revision'=>(int)$row->revision+1,'updated_at'=>now()
        ]);
        $this->audit->record($actor,$action,'website_cms','1',['published_version'=>$newVersion],$requestId);
    }
    public function publish(int $expected,int $actor,string $reason,?string $requestId):array
    {
        DB::transaction(function()use($expected,$actor,$reason,$requestId):void{
            $this->ensure();$row=DB::table('website_cms_state')->where('id',1)->lockForUpdate()->first();
            $this->checkRevision($row,$expected);
            if(!$row->draft_json)throw ValidationException::withMessages(['draft'=>'Save Draft before publishing.']);
            $this->release($row,$row->draft_json,$actor,$reason,$requestId,'website.cms.published');
        },3);
        return $this->overview();
    }
    public function restore(int $version,int $expected,int $actor,string $reason,?string $requestId):array
    {
        DB::transaction(function()use($version,$expected,$actor,$reason,$requestId):void{
            $this->ensure();$row=DB::table('website_cms_state')->where('id',1)->lockForUpdate()->first();
            $this->checkRevision($row,$expected);
            $snapshot=DB::table('website_cms_versions')->where('version',$version)->value('snapshot_json');
            if(!$snapshot)throw ValidationException::withMessages(['version'=>'No matching published snapshot.']);
            DB::table('website_cms_state')->where('id',1)->update(['draft_json'=>$snapshot]);
            $this->release($row,$snapshot,$actor,$reason,$requestId,'website.cms.restored');
        },3);
        return $this->overview();
    }
    public function schedule(int $expected,int $actor,string $reason,CarbonImmutable $at,?string $requestId):array
    {
        if(!$at->greaterThan(now('UTC')->addMinute())||$at->greaterThan(now('UTC')->addYear()))
            throw ValidationException::withMessages(['scheduled_at'=>'Choose a future date within the next year.']);
        DB::transaction(function()use($expected,$actor,$reason,$at,$requestId):void{
            $this->ensure();$row=DB::table('website_cms_state')->where('id',1)->lockForUpdate()->first();
            $this->checkRevision($row,$expected);
            if(!$row->draft_json)throw ValidationException::withMessages(['draft'=>'Save the draft before scheduling.']);
            $doc=$this->decode($row->draft_json);
            if(!$doc)throw ValidationException::withMessages(['draft'=>'Invalid draft.']);
            $this->validateDocument($doc);
            DB::table('website_cms_state')->where('id',1)->update([
                'scheduled_json'=>$row->draft_json,'scheduled_at'=>$at->utc(),'scheduled_by'=>$actor,'schedule_reason'=>$reason,
                'revision'=>$expected+1,'updated_at'=>now()
            ]);
            $this->audit->record($actor,'website.cms.scheduled','website_cms','1',['at'=>$at->utc()->toIso8601String()],$requestId);
        },3);
        return $this->overview();
    }
    public function cancelSchedule(int $expected,int $actor,?string $requestId):array
    {
        DB::transaction(function()use($expected,$actor,$requestId):void{
            $this->ensure();$row=DB::table('website_cms_state')->where('id',1)->lockForUpdate()->first();
            $this->checkRevision($row,$expected);
            if(!$row->scheduled_at)throw ValidationException::withMessages(['schedule'=>'No scheduled publication.']);
            DB::table('website_cms_state')->where('id',1)->update([
                'scheduled_json'=>null,'scheduled_at'=>null,'scheduled_by'=>null,'schedule_reason'=>null,
                'revision'=>$expected+1,'updated_at'=>now(),
            ]);
            $this->audit->record($actor,'website.cms.schedule_cancelled','website_cms','1',[],$requestId);
        },3);
        return $this->overview();
    }
    public function releaseDue(): int
    {
        return DB::transaction(function():int{
            $row=DB::table('website_cms_state')->where('id',1)->lockForUpdate()->first();
            if(!$row||!$row->scheduled_at||!$row->scheduled_json||CarbonImmutable::parse($row->scheduled_at)->isFuture())return 0;
            $this->release($row,$row->scheduled_json,(int)$row->scheduled_by,(string)$row->schedule_reason,null,'website.cms.scheduled_published');
            return 1;
        },3);
    }
}
