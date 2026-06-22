<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ImageModerationService
{
    public function __construct(
        protected OcrModerationService $ocrModerationService
    ) {
    }

    public function inspectUploadedImage(UploadedFile $file, User $user): array
    {
        if (! config('moderation.enabled', true)) {
            return $this->skippedResult('Image moderation is disabled.');
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            return $this->holdFailure('Uploaded image could not be read.');
        }

        $binary = @file_get_contents($realPath);
        if ($binary === false || $binary === '') {
            return $this->holdFailure('Uploaded image bytes could not be read.');
        }

        return $this->inspectBinary($binary, $user);
    }

    public function inspectStoredPublicImage(?string $storedPath, User $user): array
    {
        if (! config('moderation.enabled', true)) {
            return $this->skippedResult('Image moderation is disabled.');
        }

        $relativePath = $this->normalizeStoredPath($storedPath);
        if (! $relativePath || ! Storage::disk('public')->exists($relativePath)) {
            return $this->holdFailure('Stored image could not be found.');
        }

        $binary = Storage::disk('public')->get($relativePath);

        return $this->inspectBinary($binary, $user);
    }

    protected function inspectBinary(string $binary, User $user): array
    {
        $md5 = md5($binary);
        $phash = $this->perceptualHash($binary);
        $cacheKey = "image_moderation:{$md5}:{$phash}";
        $config = config('moderation.vision');

        return Cache::remember($cacheKey, now()->addSeconds((int) ($config['cache_ttl_seconds'] ?? 86400)), function () use ($binary, $user, $md5, $phash) {
            $vision = $this->callVisionApi($binary);
            if (($vision['failed'] ?? false) === true) {
                return $this->holdFailure($vision['reason'], [
                    'md5' => $md5,
                    'phash' => $phash,
                    'provider' => 'vision',
                ]);
            }

            $safeSearch = $vision['safe_search'] ?? [];
            $ocrText = (string) ($vision['ocr_text'] ?? '');
            $ocr = $this->ocrModerationService->moderateExtractedText($ocrText, $user);
            $safeAction = $this->safeSearchDecision($safeSearch);
            $action = $this->strictestAction($safeAction['action'], $ocr['action']);

            return [
                'source' => 'image',
                'action' => $action,
                'risk_score' => max((int) $safeAction['risk_score'], (int) $ocr['risk_score']),
                'reason' => $safeAction['action'] !== 'approve' ? $safeAction['reason'] : $ocr['reason'],
                'categories' => array_values(array_unique(array_merge($safeAction['categories'], $ocr['categories'] ?? []))),
                'matched_terms' => $ocr['matched_terms'] ?? [],
                'meta' => [
                    'md5' => $md5,
                    'phash' => $phash,
                    'safe_search' => $safeSearch,
                    'ocr_excerpt' => Str::limit($ocrText, 200),
                ],
                'ocr' => $ocr,
            ];
        });
    }

    protected function callVisionApi(string $binary): array
    {
        $config = config('moderation.vision');
        $apiKey = (string) ($config['api_key'] ?? '');
        $bearerToken = (string) ($config['bearer_token'] ?? '');
        if ($apiKey === '' && $bearerToken === '') {
            return $this->holdFailure('Vision moderation is not configured.');
        }

        try {
            $request = Http::timeout((int) ($config['timeout_seconds'] ?? 10))
                ->retry(1, 300)
                ->acceptJson();

            if ($bearerToken !== '') {
                $request = $request->withToken($bearerToken);
            }

            $url = rtrim((string) $config['base_url'], '/').'/images:annotate';
            if ($apiKey !== '') {
                $url .= '?key='.$apiKey;
            }

            $response = $request->post($url, [
                'requests' => [[
                    'image' => ['content' => base64_encode($binary)],
                    'features' => [
                        ['type' => 'SAFE_SEARCH_DETECTION', 'maxResults' => 1],
                        ['type' => 'TEXT_DETECTION', 'maxResults' => 20],
                    ],
                ]],
            ]);

            if (! $response->successful()) {
                return $this->holdFailure('Vision moderation request failed.', [
                    'http_status' => $response->status(),
                    'body' => Str::limit($response->body(), 300),
                ]);
            }

            $annotation = data_get($response->json(), 'responses.0', []);
            $safeSearch = (array) ($annotation['safeSearchAnnotation'] ?? []);
            $ocrText = (string) data_get($annotation, 'fullTextAnnotation.text', data_get($annotation, 'textAnnotations.0.description', ''));

            return [
                'safe_search' => $safeSearch,
                'ocr_text' => $ocrText,
            ];
        } catch (Throwable $throwable) {
            return $this->holdFailure('Vision moderation failed.', [
                'exception' => $throwable->getMessage(),
            ]);
        }
    }

    protected function safeSearchDecision(array $safeSearch): array
    {
        $adult = (string) ($safeSearch['adult'] ?? 'UNKNOWN');
        $violence = (string) ($safeSearch['violence'] ?? 'UNKNOWN');
        $racy = (string) ($safeSearch['racy'] ?? 'UNKNOWN');
        $levels = [$adult, $violence, $racy];

        if ($this->containsLikelihood($levels, ['VERY_LIKELY', 'LIKELY'])) {
            return [
                'action' => 'block',
                'risk_score' => 98,
                'reason' => 'Unsafe image signals detected.',
                'categories' => ['image_safety'],
            ];
        }

        if ($this->containsLikelihood($levels, ['POSSIBLE'])) {
            return [
                'action' => 'hold',
                'risk_score' => 72,
                'reason' => 'Image requires manual review.',
                'categories' => ['image_review'],
            ];
        }

        return [
            'action' => 'approve',
            'risk_score' => 5,
            'reason' => 'Image passed SafeSearch.',
            'categories' => [],
        ];
    }

    protected function containsLikelihood(array $levels, array $needles): bool
    {
        foreach ($levels as $level) {
            if (in_array(Str::upper((string) $level), $needles, true)) {
                return true;
            }
        }

        return false;
    }

    protected function perceptualHash(string $binary): string
    {
        $image = @imagecreatefromstring($binary);
        if (! $image) {
            return hash('sha256', $binary);
        }

        $canvas = imagecreatetruecolor(8, 8);
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, 8, 8, imagesx($image), imagesy($image));

        $pixels = [];
        $sum = 0;
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $rgb = imagecolorat($canvas, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $gray = (int) round(($r + $g + $b) / 3);
                $pixels[] = $gray;
                $sum += $gray;
            }
        }

        imagedestroy($canvas);
        imagedestroy($image);

        $avg = $sum / 64;
        $bits = '';
        foreach ($pixels as $pixel) {
            $bits .= $pixel >= $avg ? '1' : '0';
        }

        return base_convert($bits, 2, 16);
    }

    protected function strictestAction(string $left, string $right): string
    {
        $rank = ['approve' => 0, 'hold' => 1, 'block' => 2];

        return ($rank[$right] ?? 0) > ($rank[$left] ?? 0) ? $right : $left;
    }

    protected function holdFailure(string $reason, array $meta = []): array
    {
        return [
            'source' => 'image',
            'action' => 'hold',
            'risk_score' => 65,
            'reason' => $reason,
            'categories' => ['image_system_failure'],
            'matched_terms' => [],
            'meta' => $meta,
            'failed' => true,
        ];
    }

    protected function skippedResult(string $reason): array
    {
        return [
            'source' => 'image',
            'action' => 'approve',
            'risk_score' => 0,
            'reason' => $reason,
            'categories' => ['provider_skipped'],
            'matched_terms' => [],
            'meta' => [],
            'skipped' => true,
        ];
    }

    protected function normalizeStoredPath(?string $storedPath): ?string
    {
        $value = trim((string) $storedPath);
        if ($value === '') {
            return null;
        }

        if (Str::startsWith($value, ['http://', 'https://'])) {
            $path = (string) parse_url($value, PHP_URL_PATH);
            if ($path !== '') {
                $value = $path;
            }
        }

        if (Str::startsWith($value, '/storage/')) {
            return ltrim(Str::after($value, '/storage/'), '/');
        }

        return ltrim($value, '/');
    }
}
