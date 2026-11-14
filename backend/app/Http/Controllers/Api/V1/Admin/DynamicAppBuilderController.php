<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\DynamicApp\BuilderDrafts;
use App\Services\DynamicApp\BuilderStyleTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Read/edit staged designs for 27 future screens; no publish route exists. */
final class DynamicAppBuilderController
{
    private static function ok(array $data):JsonResponse
    {
        return response()->json(['ok'=>true,'data'=>$data])->header('Cache-Control','private, no-store');
    }

    public function catalog(BuilderDrafts $drafts):JsonResponse {return self::ok(['screens'=>$drafts->index()]);}
    public function show(string $screen,BuilderDrafts $drafts):JsonResponse {return self::ok($drafts->screen($screen));}
    public function revision(string $screen,int $revision,BuilderDrafts $drafts):JsonResponse {return self::ok($drafts->revision($screen,$revision));}
    public function global(string $kind,BuilderDrafts $drafts):JsonResponse
    {
        return self::ok($drafts->global($kind));
    }

    public function saveGlobal(string $kind,Request $request,BuilderDrafts $drafts):JsonResponse
    {
        $data=$request->validate(['expected_revision'=>'required|integer|min:0',
            'document'=>'required|array','note'=>'sometimes|nullable|string|max:250']);
        return self::ok($drafts->saveGlobal($kind,$data['document'],(int)$data['expected_revision'],
            (int)$request->user()->id,$data['note']??null,$request->attributes->get('request_id')));
    }

    public function templates(BuilderStyleTemplates $templates):JsonResponse
    {
        return self::ok($templates->all());
    }

    public function createTemplate(Request $request,BuilderStyleTemplates $templates):JsonResponse
    {
        $data=$request->validate(['name'=>'required|string|max:60','style'=>'required|array']);
        return self::ok($templates->create($data['name'],$data['style'],
            (int)$request->user()->id,$request->attributes->get('request_id')));
    }

    public function archiveTemplate(int $template,Request $request,BuilderStyleTemplates $templates):JsonResponse
    {
        return self::ok($templates->archive($template,(int)$request->user()->id,
            $request->attributes->get('request_id')));
    }

    public function save(string $screen,Request $request,BuilderDrafts $drafts):JsonResponse
    {
        $data=$request->validate([
            'expected_revision'=>'required|integer|min:0',
            'document'=>'required|array',
            'note'=>'sometimes|nullable|string|max:250',
        ]);
        return self::ok($drafts->save($screen,$data['document'],(int)$data['expected_revision'],
            (int)$request->user()->id,$data['note']??null,$request->attributes->get('request_id')));
    }
}
