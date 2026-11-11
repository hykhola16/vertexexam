<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\WebsiteBranding;
use App\Services\AuditWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class WebsiteBrandingController
{
    public function index(WebsiteBranding $branding): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $branding->overview()]);
    }

    public function publicBranding(WebsiteBranding $branding): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $branding->live()])
            ->header('Cache-Control', 'public, max-age=60');
    }

    public function draft(Request $request, WebsiteBranding $branding): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => 'required|integer|min:0',
            'website_name' => 'required|string|min:2|max:80',
            'website_title' => 'required|string|min:3|max:120',
            'website_tagline' => 'required|string|min:2|max:80',
            'website_description' => 'required|string|min:10|max:255',
            'primary_color' => ['required', Rule::in(['#075bbd', '#0b4fa8', '#164e63'])],
            'accent_color' => ['required', Rule::in(['#ff7511', '#e66a00', '#e8590c'])],
            'seo_title' => 'required|string|min:5|max:120',
            'seo_description' => 'required|string|min:30|max:255',
            'og_title' => 'required|string|min:5|max:120',
            'og_description' => 'required|string|min:20|max:255',
            'logo_url' => 'required|string|max:250',
            'favicon_url' => 'required|string|max:250',
            'social_image_url' => 'required|string|max:250',
        ]);
        $version = (int) $data['expected_revision'];
        unset($data['expected_revision']);
        return response()->json(['ok' => true, 'data' => $branding->saveDraft(
            $data, $version, (int) $request->user()->id, $request->attributes->get('request_id')
        )]);
    }

    public function publish(Request $request, WebsiteBranding $branding): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => 'required|integer|min:0',
            'reason' => 'required|string|min:8|max:250',
        ]);
        return response()->json(['ok' => true, 'data' => $branding->publish(
            (int) $data['expected_revision'], (int) $request->user()->id,
            $data['reason'], $request->attributes->get('request_id')
        )]);
    }

    public function restore(Request $request, WebsiteBranding $branding): JsonResponse
    {
        $data = $request->validate([
            'version' => 'required|integer|min:1',
            'expected_revision' => 'required|integer|min:0',
            'reason' => 'required|string|min:8|max:250',
        ]);
        return response()->json(['ok' => true, 'data' => $branding->restore(
            (int) $data['version'], (int) $data['expected_revision'],
            (int) $request->user()->id, $data['reason'],
            $request->attributes->get('request_id')
        )]);
    }

    public function upload(Request $request, AuditWriter $audit): JsonResponse
    {
        $data = $request->validate([
            'slot' => ['required', Rule::in(['logo', 'favicon', 'social'])],
            'file' => 'required|file|mimes:png,jpg,jpeg,webp|max:4096',
        ]);
        $file = $data['file'];
        $image = @getimagesize($file->getRealPath());
        if (!$image) throw ValidationException::withMessages(['file' => 'Image could not be decoded.']);
        [$width, $height] = $image;
        $mime = $image['mime'] ?? '';
        $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        if (!isset($extensions[$mime])) throw ValidationException::withMessages(['file' => 'PNG, JPG or WebP required.']);
        if ($data['slot'] === 'social') {
            $ratio = $width / max(1, $height);
            if ($width < 600 || $height < 300 || $width > 3000 || $height > 3000 || $ratio < 1.5 || $ratio > 2.2) {
                throw ValidationException::withMessages(['file' => 'Use a landscape social image, ideally 1200 × 630.']);
            }
        } elseif ($width !== $height || $width < 64 || $width > 2048) {
            throw ValidationException::withMessages(['file' => 'Logo and favicon images must be square (64–2048 px).']);
        }
        $filename = Str::random(40) . '.' . $extensions[$mime];
        $path = $file->storeAs('website-branding', $filename, 'public');
        if (!$path) throw ValidationException::withMessages(['file' => 'Upload failed. Check storage permissions.']);
        $audit->record((int) $request->user()->id, 'website.branding.media_uploaded', 'website_branding', '1',
            ['slot' => $data['slot'], 'path' => $path, 'width' => $width, 'height' => $height],
            $request->attributes->get('request_id'));

        return response()->json(['ok' => true, 'data' => [
            'url' => '/storage/' . $path,
            'width' => $width, 'height' => $height,
            'note' => 'Uploaded only. Save Draft and Publish before it appears on the website.',
        ]], 201)->header('Cache-Control', 'no-store');
    }
}
