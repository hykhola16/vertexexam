<?php

namespace App\Services\DynamicApp;

use App\Services\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Versioned full admin drafts: a strictly projected subset is published in SDUI-06B. */
final class BuilderDrafts
{
    public function __construct(private readonly AuditWriter $audit) {}

    public function index(): array { return BuilderCatalog::screens(); }

    public function global(string $kind):array
    {
        try{$key=BuilderGlobalSpecs::key($kind);}catch(\InvalidArgumentException $e){abort(404);}
        $row=DB::table('app_builder_drafts')->where('screen_key',$key)->first();
        return ['kind'=>$kind,'revision'=>(int)($row?->revision??0),
            'document'=>$row?->document_json?json_decode($row->document_json,true,512,JSON_THROW_ON_ERROR):BuilderGlobalSpecs::defaults($kind),
            'publishable'=>false,'warning'=>'Stage-only design reference. Does not affect installed Android apps.'];
    }

    public function saveGlobal(string $kind,array $doc,int $expected,int $actor,?string $note,?string $requestId):array
    {
        try { BuilderGlobalSpecs::validate($kind,$doc);$key=BuilderGlobalSpecs::key($kind); }
        catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['document'=>$e->getMessage()]);}
        $raw=json_encode($doc,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        return DB::transaction(function()use($key,$raw,$expected,$actor,$note,$requestId):array{
            $now=now();
            DB::table('app_builder_drafts')->insertOrIgnore(['screen_key'=>$key,'revision'=>0,'created_at'=>$now,'updated_at'=>$now]);
            $row=DB::table('app_builder_drafts')->where('screen_key',$key)->lockForUpdate()->first();
            if(!$row||(int)$row->revision!==$expected)throw ValidationException::withMessages(['expected_revision'=>'Global design changed; reload.']);
            $version=$expected+1;
            DB::table('app_builder_drafts')->where('screen_key',$key)->update(['document_json'=>$raw,'revision'=>$version,'updated_by'=>$actor,'updated_at'=>$now]);
            DB::table('app_builder_draft_revisions')->insert(['screen_key'=>$key,'revision'=>$version,'document_json'=>$raw,
                'sha256'=>hash('sha256',$raw),'edited_by'=>$actor,'note'=>$note,'created_at'=>$now]);
            $this->audit->record($actor,'dynamic_app.builder_global_staged','app_builder_drafts',$key,
                ['revision'=>$version,'stage_only'=>true],$requestId);
            return ['kind'=>$key,'revision'=>$version,'status'=>'staged_only'];
        },3);
    }


    public function screen(string $id): array
    {
        if ($id==='HOME') abort(404, 'Use the native HOME schema editor.');
        $default=BuilderCatalog::defaultDocument($id);
        if ($default===null) abort(404);
        $row=DB::table('app_builder_drafts')->where('screen_key',$id)->first();
        $doc=$row?->document_json ? json_decode($row->document_json,true,512,JSON_THROW_ON_ERROR) : $default;
        // Older V1 saved drafts are shown as V2 presentation drafts in the editor;
        // database history remains untouched until the admin explicitly saves.
        if(($doc['schemaVersion']??null)===1){
            $doc=BuilderPresentation::convertV1($doc,BuilderCatalog::find($id));
        }
        $history=$row ? DB::table('app_builder_draft_revisions')->where('screen_key',$id)
            ->orderByDesc('revision')->limit(20)->get(['revision','sha256','edited_by','note','created_at'])->all() : [];
        $shellEligible=PresentationBundleSchema::publishable($id);
        return ['screenId'=>$id,'revision'=>(int)($row?->revision??0),
            'document'=>$doc,'history'=>$history,'publishable'=>false,
            'presentationPublishable'=>$shellEligible,
            'warning'=>$shellEligible
                ? (PresentationBundleSchema::protected($id) ? 'Protected Native Core: only an approved theme token can be published; exam/login flows remain compiled.' : 'Native V4 widgets: appearance, order, approved counts and media can be published; functional native widgets stay compiled.')
                : 'Protected native screen. Design draft only; server publishing remains disabled.'];
    }

    public function revision(string $id,int $revision): array
    {
        if ($id==='HOME'||!BuilderCatalog::find($id)) abort(404);
        $row=DB::table('app_builder_draft_revisions')->where('screen_key',$id)
            ->where('revision',$revision)->first();
        if (!$row) abort(404);
        return ['screenId'=>$id,'revision'=>$revision,'document'=>json_decode($row->document_json,true,512,JSON_THROW_ON_ERROR)];
    }

    public function save(string $id,array $document,int $expected,int $actor,?string $note,?string $requestId): array
    {
        try { $document=BuilderCatalog::validateStage($id,$document); }
        catch (\InvalidArgumentException $e) {throw ValidationException::withMessages(['document'=>$e->getMessage()]);}
        // Every staged media reference must exist in the private, non-archived asset library.
        foreach(($document['widgets']??[]) as $w){
            if(!empty($w['mediaId'])&&!DB::table('app_builder_media')->where('id',$w['mediaId'])->whereNull('archived_at')->exists()){
                throw ValidationException::withMessages(['document'=>'A selected private media asset no longer exists.']);
            }
        }
        $raw=json_encode($document,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        if (strlen($raw)>65536) throw ValidationException::withMessages(['document'=>'Draft exceeds 64 KiB.']);
        return DB::transaction(function()use($id,$raw,$expected,$actor,$note,$requestId):array {
            $now=now();
            DB::table('app_builder_drafts')->insertOrIgnore([
                'screen_key'=>$id,'revision'=>0,'created_at'=>$now,'updated_at'=>$now,
            ]);
            $row=DB::table('app_builder_drafts')->where('screen_key',$id)->lockForUpdate()->first();
            if (!$row||$row->revision!=$expected) throw ValidationException::withMessages([
                'expected_revision'=>'Draft changed in another session. Reload before saving.']);
            $next=$expected+1;
            DB::table('app_builder_drafts')->where('screen_key',$id)->update([
                'revision'=>$next,'document_json'=>$raw,'updated_by'=>$actor,'updated_at'=>$now,
            ]);
            DB::table('app_builder_draft_revisions')->insert([
                'screen_key'=>$id,'revision'=>$next,'sha256'=>hash('sha256',$raw),
                'document_json'=>$raw,'edited_by'=>$actor,'note'=>$note,'created_at'=>$now,
            ]);
            $this->audit->record($actor,'dynamic_app.builder_draft_saved','app_builder_drafts',$id,
                ['screen'=>$id,'revision'=>$next,'staged_only'=>true],$requestId);
            return ['screenId'=>$id,'revision'=>$next,'sha256'=>hash('sha256',$raw),'status'=>'staged_design_only'];
        },3);
    }
}
