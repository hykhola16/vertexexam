<?php

namespace App\Services\DynamicApp;

/**
 * VDAE Studio registry: 28 *real* Android Page routes, not imaginary screens.
 * Staged settings are authoritative only for the approved V4 projection; native functionality is never replaced.
 * Only HOME uses the independently validated SDUI-03 release pipeline.
 */
final class BuilderCatalog
{
    private const GROUPS = [
        'Account' => [
            ['WELCOME','Welcome & Onboarding','native','screen01.png','logo,hero,language'],
            ['LOGIN','Login','native','screen02.png','branding,form,help'],
            ['REGISTER','Registration','native','screen03.png','fields,consent,help'],
            ['OTP','OTP Verification','native','screen04.png','otp,help,errors'],
            ['FORGOT','Forgot Password','native','screen05.png','instructions,form,help'],
            ['ADDRESS','Address Completion','native',null,'form,location,help'],
            ['ADDRESS_CHANGE','Address Change Request','native',null,'address,status,help'],
        ],
        'Exams' => [
            ['HOME','Home Dashboard','full','screen06.png','welcome,exam_picker,active_mocks,study_sections,continue_learning,learning_tools'],
            ['CENTER','Exam Center','full','screen07.png','categories,filters,exam_cards,help'],
            ['MOCKS','Mock & Live Listing','hybrid','screen08.png','live_tests,filters,mock_cards,premium_lock'],
            ['INSTRUCTIONS','Exam Instructions','hybrid','screen09.png','instructions,marking,consent'],
            ['PLAYER','Mock / Live Player','native','screen10.png','question,palette,navigation'],
            ['RESULT','Result Summary','hybrid','screen11.png','score,analysis,chart,actions'],
            ['REVIEW','Answer Review','native','screen12.png','solutions,filters,explanations'],
            ['LEADERBOARD','Leaderboard','hybrid','screen13.png','rank,leaders,filters'],
            ['HISTORY','Attempt History','hybrid','screen14.png','attempts,filters,empty_state'],
        ],
        'Learning' => [
            ['WEAKNESS','Weakness Intelligence','hybrid','screen15.png','weak_topics,evidence,practice_cta'],
            ['CONCEPT','Weak Concept Detail','hybrid','screen16.png','concept,evidence,learning_cta'],
            ['PRACTICE','Smart Practice','hybrid','screen17.png','mode_select,subjects,practice_cta'],
            ['RECOVERY','Recovery Path','hybrid','screen18.png','recovery_cards,progress,actions'],
            ['REVISION','Smart Revision','hybrid','screen19.png','due_items,timeline,progress'],
            ['ANALYTICS','Performance Analytics','hybrid','screen20.png','metrics,charts,filters'],
            ['BOOKMARKS','Bookmarks','hybrid',null,'bookmarked_questions,filters,empty_state'],
        ],
        'Account & Plans' => [
            ['PROFILE','Profile','hybrid','screen21.png','profile_header,statistics,achievements'],
            ['EDIT_PROFILE','Edit Profile','native','screen22.png','profile_form,avatar,help'],
            ['PLANS','Premium Plans','hybrid','screen23.png','plan_cards,benefits,comparison'],
            ['NOTIFICATIONS','Notifications','hybrid','screen24.png','categories,notification_cards,empty_state'],
            ['SETTINGS','Settings','hybrid','screen25.png','preferences,help,about'],
        ],
    ];

    private const SCREEN_OPTIONS = [
        'WELCOME'=>['showHero'=>'Show welcome artwork','showLanguage'=>'Show language choice'],
        'LOGIN'=>['showRecovery'=>'Show password recovery link','showHelp'=>'Show sign-in help'],
        'REGISTER'=>['showConsent'=>'Show consent explanation','showHelp'=>'Show registration help'],
        'OTP'=>['showTimer'=>'Show OTP countdown presentation','showHelp'=>'Show OTP troubleshooting'],
        'FORGOT'=>['showHelp'=>'Show recovery guidance','showInfo'=>'Show account security note'],
        'ADDRESS'=>['showHelp'=>'Show address instructions','showInfo'=>'Show state/district guidance'],
        'ADDRESS_CHANGE'=>['showHelp'=>'Show change request help','showInfo'=>'Show request status'],
        'CENTER'=>['showFilters'=>'Show exam filters','showCounts'=>'Show category counts'],
        'MOCKS'=>['showLive'=>'Show live mock group','showPremium'=>'Show premium lock styling'],
        'INSTRUCTIONS'=>['showMarking'=>'Show marking notice','showHelp'=>'Show instruction help'],
        'PLAYER'=>['showPalette'=>'Show question palette','showNavigation'=>'Show fixed navigation presentation'],
        'RESULT'=>['showChart'=>'Show chart','showRank'=>'Show rank presentation'],
        'REVIEW'=>['showExplanations'=>'Show explanations','showFilters'=>'Show answer filters'],
        'LEADERBOARD'=>['showAvatars'=>'Show avatars','showFilters'=>'Show leaderboard filters'],
        'HISTORY'=>['showFilters'=>'Show date filters','showScores'=>'Show attempt scores'],
        'WEAKNESS'=>['showEvidence'=>'Show evidence level','showPractice'=>'Show practice CTA'],
        'CONCEPT'=>['showEvidence'=>'Show concept evidence','showHelp'=>'Show concept help'],
        'PRACTICE'=>['showModes'=>'Show practice modes','showSubjects'=>'Show subject selection'],
        'RECOVERY'=>['showProgress'=>'Show recovery progress','showHelp'=>'Show recovery hints'],
        'REVISION'=>['showTimeline'=>'Show revision timeline','showProgress'=>'Show revision progress'],
        'ANALYTICS'=>['showCharts'=>'Show performance charts','showFilters'=>'Show analytics filters'],
        'BOOKMARKS'=>['showFilters'=>'Show subject filters','showEmpty'=>'Show empty state'],
        'PROFILE'=>['showStats'=>'Show profile statistics','showAchievements'=>'Show achievements'],
        'EDIT_PROFILE'=>['showAvatar'=>'Show avatar editor','showHelp'=>'Show profile guidance'],
        'PLANS'=>['showComparison'=>'Show plan comparison','showBenefits'=>'Show plan benefits'],
        'NOTIFICATIONS'=>['showCategories'=>'Show notification categories','showEmpty'=>'Show empty state'],
        'SETTINGS'=>['showHelp'=>'Show support shortcuts','showAbout'=>'Show app information'],
    ];

    public static function screens(): array
    {
        $result = [];
        foreach (self::GROUPS as $group => $screens) {
            foreach ($screens as [$id,$label,$mode,$reference,$rawWidgets]) {
                $widgets = array_map(static function (string $name): array {
                    return ['id'=>$name, 'label'=>ucwords(str_replace('_',' ',$name)),
                        'required'=>in_array($name, ['exam_picker','active_mocks','question','navigation','consent'],true)];
                }, explode(',', $rawWidgets));
                $result[] = [
                    'screenId'=>$id,'title'=>$label,'group'=>$group,'mode'=>$mode,
                    'reference'=>$reference,'widgets'=>array_map(static fn($w)=>$w+['dataSources'=>BuilderPresentation::sources($w['id'])],$widgets),
                    'nativePublishing'=>$id==='HOME',
                    'functionalSlotIntegration'=>in_array($id,[
                        'CENTER','MOCKS','RESULT','LEADERBOARD','HISTORY','WEAKNESS','CONCEPT',
                        'PRACTICE','RECOVERY','REVISION','ANALYTICS','BOOKMARKS','PROFILE',
                        'NOTIFICATIONS','SETTINGS'],true),
                    'publishStatus'=>$id==='HOME'?'home_pilot_only':($mode!=='native' && $id!=='INSTRUCTIONS'?'native_widgets_v2':'protected_theme_v2'),
                    'shellCapability'=>$id!=='HOME'?'screen_widgets.v3':null,
                    'shellLimit'=>$mode==='native'||$id==='INSTRUCTIONS'?'Only approved theme accent is live; protected functional components cannot be hidden.':'Native V4 appearance/order, approved summary and images; functional native components remain compiled.',
                    'options'=>self::controlsFor($id),
                    'designCapabilities'=>['screenSettings','perWidgetContent','perWidgetStyle','previewTargeting','allowlistedDataSource','approvedMedia','responsiveGrid','draftHistory','nativeTestPreview'],
                ];
            }
        }
        return $result;
    }

    public static function find(string $screen): ?array
    {
        foreach (self::screens() as $entry) if ($entry['screenId'] === $screen) return $entry;
        return null;
    }

    private static function controlsFor(string $id): array
    {
        $options = [
            ['key'=>'titleHi','label'=>'Hindi heading','type'=>'text','limit'=>100,'default'=>$id==='HOME'?'आज की तैयारी':''],
            ['key'=>'titleEn','label'=>'English heading','type'=>'text','limit'=>100,'default'=>$id==='HOME'?'Prepare smarter':''],
            ['key'=>'subtitleHi','label'=>'Hindi subtitle','type'=>'text','limit'=>180,'default'=>''],
            ['key'=>'subtitleEn','label'=>'English subtitle','type'=>'text','limit'=>180,'default'=>''],
            ['key'=>'layoutPreset','label'=>'Layout density','type'=>'enum','values'=>['compact','balanced','spacious'],'default'=>'balanced'],
            ['key'=>'accent','label'=>'Approved color token','type'=>'enum','values'=>['primary','secondary','teal','indigo','neutral'],'default'=>'primary'],
        ];
        foreach (self::SCREEN_OPTIONS[$id] ?? [] as $key => $label) {
            $options[]=['key'=>$key,'label'=>$label,'type'=>'boolean','default'=>true];
        }
        foreach($options as &$opt){
            $name=$opt['key'];
            $opt['helpHi']=match($name){
                'titleHi'=>'स्क्रीन पर हिन्दी शीर्षक। 40 अक्षरों के अंदर रखें।',
                'titleEn'=>'अंग्रेज़ी शीर्षक। छोटे फोन पर लाइन ब्रेक जाँचें।',
                'subtitleHi','subtitleEn'=>'स्क्रीन का परिचय; बहुत लंबा विवरण न लिखें।',
                'layoutPreset'=>'Compact में कम Spacing, Spacious में अधिक Spacing दिखाई जाएगी।',
                'accent'=>'सुरक्षित Approved Theme Token चुनें; मनमाना CSS नहीं।',
                default=>'यह विकल्प केवल Design Draft और Browser Preview को प्रभावित करता है; Native Functionality नहीं।',
            };
            $opt['recommended']=($opt['default']===true)?'On':(is_string($opt['default'])&&$opt['default']!==''?$opt['default']:'Short, descriptive text');
        }
        unset($opt);
        return $options;
    }

    public static function defaultDocument(string $screen): ?array
    {
        $spec=self::find($screen);
        if (!$spec) return null;
        $settings=[];
        foreach ($spec['options'] as $ctrl) $settings[$ctrl['key']]=$ctrl['default'];
        if ($screen==='HOME') return ['schemaVersion'=>1,'screenId'=>$screen,'settings'=>$settings,
            'widgets'=>array_map(static fn($w)=>['id'=>$w['id'],'visible'=>true],$spec['widgets'])];
        return ['schemaVersion'=>2,'screenId'=>$screen,'settings'=>$settings,
            'widgets'=>array_map(static fn($w)=>BuilderPresentation::widget($w),$spec['widgets'])];
    }

    /** Reject executable data, unknown settings, unknown components and missing protected slots. */
    public static function validateStage(string $screen, array $doc): array
    {
        $spec=self::find($screen);
        if (!$spec || $screen==='HOME') throw new \InvalidArgumentException('This screen does not support staged settings.');
        $keys=array_keys($doc);sort($keys);
        if ($keys!==['schemaVersion','screenId','settings','widgets'] || !in_array($doc['schemaVersion']??null,[1,2],true)
            || ($doc['screenId']??null)!==$screen) throw new \InvalidArgumentException('Invalid staged document structure.');
        $settings=$doc['settings']??null;
        if (!is_array($settings)||array_is_list($settings)) throw new \InvalidArgumentException('Settings object required.');
        $expected=array_column($spec['options'],'key');$received=array_keys($settings);sort($expected);sort($received);
        if ($expected!==$received) throw new \InvalidArgumentException('Unknown or missing screen setting.');
        foreach ($spec['options'] as $ctrl) {
            $value=$settings[$ctrl['key']];
            switch ($ctrl['type']) {
                case 'boolean': if (!is_bool($value)) throw new \InvalidArgumentException('Boolean setting expected.'); break;
                case 'enum': if (!is_string($value)||!in_array($value,$ctrl['values'],true)) throw new \InvalidArgumentException('Unsupported preset.'); break;
                case 'text':
                    // Laravel's ConvertEmptyStringsToNull middleware normalizes
                    // optional JSON form fields before this schema is invoked.
                    // Keep the persisted VDAE contract string-only by restoring
                    // optional blank localized values to their canonical form.
                    if ($value === null) {
                        $value = '';
                        $doc['settings'][$ctrl['key']] = $value;
                    }
                    if (!is_string($value)||preg_match('//u',$value)!==1
                        || preg_match('/[\x00-\x1F\x7F-\x9F]/u',$value)===1
                        || preg_match_all('/./us',$value)>$ctrl['limit']) throw new \InvalidArgumentException('Invalid localized text.');
                    break;
                default: throw new \InvalidArgumentException('Unsupported setting type.');
            }
        }
        $widgets=$doc['widgets']??null;
        if (!is_array($widgets)||!array_is_list($widgets)||count($widgets)!==count($spec['widgets'])) {
            throw new \InvalidArgumentException('Screen widget list must contain all registered slots.');
        }
        $seen=[];$allow=array_column($spec['widgets'],null,'id');
        foreach ($widgets as $widgetIndex => $widget) {
            if (!is_array($widget)||array_is_list($widget)||!isset($widget['id'])
                ||!is_string($widget['id'])||!isset($allow[$widget['id']])||isset($seen[$widget['id']])) {
                throw new \InvalidArgumentException('Unregistered/duplicate widget.');
            }
            $registered=$allow[$widget['id']];
            if ($doc['schemaVersion']===2) {
                $doc['widgets'][$widgetIndex]=BuilderPresentation::validate($widget,$registered);
            } else {
                $keys=array_keys($widget);sort($keys);
                if($keys!==['id','visible']||!is_bool($widget['visible'])
                    ||($registered['required']&&!$widget['visible'])) {
                    throw new \InvalidArgumentException('Unsafe legacy widget.');
                }
            }
            $seen[$widget['id']]=true;
        }
        return $doc;
    }
}
