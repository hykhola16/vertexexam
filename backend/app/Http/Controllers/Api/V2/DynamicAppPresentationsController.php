<?php

namespace App\Http\Controllers\Api\V2;

use App\Services\DynamicApp\PresentationBundleReleases;
use App\Services\DynamicApp\PresentationBundleSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Anonymous, published-only presentation metadata. No draft, private media or entitlements. */
final class DynamicAppPresentationsController
{
    private function compatible(Request $request): bool
    {
        $data=$request->validate(['app_version_code'=>'required|integer|min:1|max:1000000',
            'capabilities'=>'required|string|max:100']);
        return (int)$data['app_version_code'] >= PresentationBundleSchema::MIN_NATIVE_VERSION
            && $data['capabilities'] === PresentationBundleSchema::CAPABILITY;
    }

    public function manifest(Request $request, PresentationBundleReleases $releases): HttpResponse
    {
        $compatible=$this->compatible($request);
        $r=$compatible ? $releases->active() : null;
        // A persisted V3 release is intentionally unavailable to V4 clients until next Publish.
        if($r) {
            $historic=json_decode($r->document_json,true,512,JSON_THROW_ON_ERROR);
            if(($historic['schemaVersion']??null)!==PresentationBundleSchema::SCHEMA ||
               ($historic['minAppVersionCode']??null)!==PresentationBundleSchema::MIN_NATIVE_VERSION)$r=null;
        }
        $data=$r ? [
            'available'=>true, 'schemaVersion'=>PresentationBundleSchema::SCHEMA,
            'releaseVersion'=>(int)$r->version,
            'path'=>'/api/v2/app/presentations/bundle?release='.$r->version,
            'sha256'=>$r->sha256,'bytes'=>(int)$r->bytes,
            'minAppVersionCode'=>PresentationBundleSchema::MIN_NATIVE_VERSION,
            'requiredCapabilities'=>[PresentationBundleSchema::CAPABILITY],
        ] : ['available'=>false,'fallback'=>'native'];
        $result=response()->json(['ok'=>true,'data'=>$data]);
        $etag='"'.hash('sha256',$result->getContent()).'"';
        if ($request->header('If-None-Match')===$etag) return response('',304,['ETag'=>$etag,
            'Cache-Control'=>'public, max-age=30, must-revalidate']);
        return $result->header('ETag',$etag)->header('Cache-Control','public, max-age=30, must-revalidate')
            ->header('X-Content-Type-Options','nosniff');
    }

    public function bundle(Request $request, PresentationBundleReleases $releases): HttpResponse
    {
        if (!$this->compatible($request)) return response()->json(['ok'=>false,'error'=>'incompatible'],409)
            ->header('Cache-Control','no-store');
        $request->validate(['release'=>'required|integer|min:1']);
        $r=$releases->active();
        if (!$r || (int)$r->version !== (int)$request->query('release'))
            return response()->json(['ok'=>false,'error'=>'release_changed','refresh_manifest'=>true],409)
                ->header('Cache-Control','no-store');
        // Same V4 gate as manifest: a historical V3 bundle must never bypass compatibility.
        $document=json_decode($r->document_json,true,512,JSON_THROW_ON_ERROR);
        if (($document['schemaVersion']??null)!==PresentationBundleSchema::SCHEMA ||
            ($document['minAppVersionCode']??null)!==PresentationBundleSchema::MIN_NATIVE_VERSION)
            return response()->json(['ok'=>false,'error'=>'release_incompatible','refresh_manifest'=>true],409)
                ->header('Cache-Control','no-store');
        return response($r->document_json,200,['Content-Type'=>'application/json; charset=utf-8',
            'X-VDAE-SHA256'=>$r->sha256,'ETag'=>'"'.$r->sha256.'"',
            'Cache-Control'=>'public, max-age=30, must-revalidate','X-Content-Type-Options'=>'nosniff']);
    }
    /** Public only when the EXACT image digest is referenced by the CURRENT published bundle.
     * Upload paths remain private; no arbitrary asset IDs, redirects, SVG or CDN proxying.
     */
    public function asset(int $asset, string $sha, PresentationBundleReleases $releases): HttpResponse
    {
        if (!preg_match('/^[a-f0-9]{64}$/D',$sha)) abort(404);
        $active=$releases->active();
        if(!$active)abort(404);
        $bundle=json_decode($active->document_json,true,512,JSON_THROW_ON_ERROR);
        $referenced=false;
        foreach(($bundle['screens']??[]) as $screen) {
            foreach(($screen['widgets']??[]) as $widget) {
                $media=$widget['media']??null;
                if(is_array($media) && ($media['id']??null)===$asset && ($media['sha256']??null)===$sha) {
                    $referenced=true;break 2;
                }
            }
        }
        if(!$referenced)abort(404);
        $row=DB::table('app_builder_media')->where('id',$asset)->where('sha256',$sha)->first();
        if(!$row || !in_array($row->mime_type,['image/jpeg','image/png','image/webp'],true)
            || $row->byte_count>2097152)abort(404);
        $disk=Storage::disk('local');
        if(!$disk->exists($row->private_path))abort(404);
        $path=$disk->path($row->private_path);
        if(!is_file($path) || hash_file('sha256',$path)!==$sha)abort(404);
        return response()->file($path,[
            'Content-Type'=>$row->mime_type,
            'X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>'public, max-age=120, must-revalidate',
            'ETag'=>'"'.$sha.'"',
            'Content-Security-Policy'=>"default-src 'none'; sandbox",
        ]);
    }
}
