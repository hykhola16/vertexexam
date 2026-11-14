<?php

namespace App\Services\DynamicApp;

use App\Services\AuditWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Allowlisted, private, audit-logged design templates; no executable CSS or dynamic code. */
final class BuilderStyleTemplates
{
    public function __construct(private readonly AuditWriter $audit) {}

    public function all():array
    {
        $rows=DB::table('app_builder_style_templates')->whereNull('archived_at')
            ->orderBy('name')->limit(100)->get(['id','name','style_json','created_by','updated_at']);
        return ['templates'=>$rows->map(static fn($r)=>[
            'id'=>(int)$r->id,'name'=>$r->name,
            'style'=>json_decode($r->style_json,true,512,JSON_THROW_ON_ERROR),
            'createdBy'=>$r->created_by,'updatedAt'=>$r->updated_at,
        ])->all(),'publishable'=>false];
    }

    public static function validateStyle($style):array
    {
        if(!is_array($style))throw ValidationException::withMessages(['style'=>'Style object required.']);
        $node=BuilderPresentation::widget(['id'=>'template','label'=>'Template']);
        $node['style']=$style;
        try {BuilderPresentation::validate($node,['id'=>'template','required'=>false]);}
        catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['style'=>$e->getMessage()]);}
        return $style;
    }

    public function create(string $name,array $style,int $actor,?string $requestId):array
    {
        $name=trim($name);
        if($name===''||preg_match_all('/./us',$name)>60||preg_match('/[\x00-\x1F\x7F-\x9F]/u',$name))
            throw ValidationException::withMessages(['name'=>'Template name must be 1–60 printable characters.']);
        self::validateStyle($style);
        $raw=json_encode($style,JSON_THROW_ON_ERROR);
        if(DB::table('app_builder_style_templates')->where('name',$name)->exists())
            throw ValidationException::withMessages(['name'=>'A template with this name already exists.']);
        try {
            $id=DB::table('app_builder_style_templates')->insertGetId([
                'name'=>$name,'style_json'=>$raw,'created_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
            ]);
        } catch(\Illuminate\Database\QueryException $e){
            throw ValidationException::withMessages(['name'=>'Template could not be created (possibly duplicate name).']);
        }
        $this->audit->record($actor,'dynamic_app.style_template_created','app_builder_style_templates',(string)$id,
            ['name'=>$name,'design_only'=>true],$requestId);
        return ['id'=>(int)$id,'name'=>$name,'style'=>$style,'publishable'=>false];
    }

    public function archive(int $id,int $actor,?string $requestId):array
    {
        $row=DB::table('app_builder_style_templates')->where('id',$id)->whereNull('archived_at')->first();
        if(!$row)abort(404);
        DB::table('app_builder_style_templates')->where('id',$id)->whereNull('archived_at')->update([
            'archived_at'=>now(),'archived_by'=>$actor,'updated_at'=>now(),
        ]);
        $this->audit->record($actor,'dynamic_app.style_template_archived','app_builder_style_templates',(string)$id,
            ['name'=>$row->name,'design_only'=>true],$requestId);
        return ['id'=>$id,'archived'=>true];
    }
}
