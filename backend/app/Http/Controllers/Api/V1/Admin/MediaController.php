<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\MediaAsset;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MediaController
{
    public function store(Request $request, AuditWriter $audit): JsonResponse
    {
        $request->validate(['file'=>['required','file','mimetypes:image/jpeg,image/png,image/webp','max:'.config('foundation.max_media_size_kb',5120)]]);
        $file = $request->file('file');
        $sha256 = hash_file('sha256',$file->getRealPath());
        $path = $file->store('uploads/'.date('Y/m'), 'local');
        if (!$path) return response()->json(['message'=>'Unable to store media.'],503);
        try {
            $row = MediaAsset::query()->create([
                'uploaded_by'=>$request->user()->id,
                'disk'=>'local','path'=>$path,
                'original_name'=>Str::limit(basename(str_replace('\\','/',$file->getClientOriginalName())),200),
                'mime_type'=>$file->getMimeType(),
                'size_bytes'=>$file->getSize(),
                'sha256'=>$sha256,'visibility'=>'private',
            ]);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
        $audit->record($request->user()->id,'media.uploaded','media_asset',(string)$row->id,['mime_type'=>$row->mime_type,'size_bytes'=>$row->size_bytes],$request->attributes->get('request_id'));
        return response()->json(['data'=>['id'=>$row->id,'mime_type'=>$row->mime_type,'size_bytes'=>$row->size_bytes,'sha256'=>$row->sha256]],201);
    }

    public function download(MediaAsset $media): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($media->visibility === 'private' && $media->disk === 'local',403);
        abort_unless(Storage::disk('local')->exists($media->path),404);
        return Storage::disk('local')->download($media->path, 'vertexexam-media-'.$media->id.'.'.(['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$media->mime_type] ?? 'bin'), [
            'Content-Type'=>$media->mime_type,'X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>'private, no-store',
        ]);
    }
}
