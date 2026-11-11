<?php

namespace App\Services\Gsm;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class GsmSupporterPhoto
{
    private const TARGET_BYTES = 3 * 1024 * 1024;
    private const MAX_DIMENSION = 2560;
    private const MAX_PIXELS = 50_000_000;

    /** @return array{path:string,mime:string,size:int} */
    public function store(UploadedFile $file, string $contributionId): array
    {
        if (!function_exists('imagewebp')) {
            throw new \DomainException('PHOTO_PROCESSING_UNAVAILABLE');
        }

        $sourcePath=$file->getRealPath();
        $info=@getimagesize($sourcePath);
        if (!$info || empty($info[0]) || empty($info[1]) || ($info[0] * $info[1]) > self::MAX_PIXELS) {
            throw new \DomainException('PHOTO_DIMENSIONS_UNSUPPORTED');
        }

        $source=match($info['mime']??'') {
            'image/jpeg'=>@imagecreatefromjpeg($sourcePath),
            'image/png'=>@imagecreatefrompng($sourcePath),
            'image/webp'=>@imagecreatefromwebp($sourcePath),
            default=>false,
        };
        if (!$source) throw new \DomainException('PHOTO_PROCESSING_FAILED');

        try {
            $source=$this->orientJpeg($source,$sourcePath,$info['mime']??'');
            $width=imagesx($source);$height=imagesy($source);
            $scale=min(1,self::MAX_DIMENSION/max($width,$height));
            $canvas=$this->resize($source,max(1,(int)round($width*$scale)),max(1,(int)round($height*$scale)));
            if ($canvas !== $source) imagedestroy($source);

            $bytes=$this->encodeWithinLimit($canvas);
            imagedestroy($canvas);
        } catch (\Throwable $e) {
            if (isset($canvas) && $canvas instanceof \GdImage) imagedestroy($canvas);
            elseif ($source instanceof \GdImage) imagedestroy($source);
            if ($e instanceof \DomainException) throw $e;
            throw new \DomainException('PHOTO_PROCESSING_FAILED',0,$e);
        }

        $path='gsm/supporters/'.now()->format('Y/m').'/'.$contributionId.'.webp';
        Storage::disk('local')->put($path,$bytes);

        return ['path'=>$path,'mime'=>'image/webp','size'=>strlen($bytes)];
    }

    private function orientJpeg(\GdImage $image, string $path, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) return $image;
        $orientation=(int)(@exif_read_data($path)['Orientation']??1);
        $angle=match($orientation){3=>180,6=>-90,8=>90,default=>0};
        if (!$angle) return $image;
        $rotated=imagerotate($image,$angle,0);
        if (!$rotated) throw new \DomainException('PHOTO_PROCESSING_FAILED');
        imagedestroy($image);
        return $rotated;
    }

    private function resize(\GdImage $source, int $width, int $height): \GdImage
    {
        if (imagesx($source)===$width && imagesy($source)===$height) return $source;
        $target=imagecreatetruecolor($width,$height);
        imagealphablending($target,false);imagesavealpha($target,true);
        $transparent=imagecolorallocatealpha($target,0,0,0,127);imagefill($target,0,0,$transparent);
        if (!imagecopyresampled($target,$source,0,0,0,0,$width,$height,imagesx($source),imagesy($source))) {
            imagedestroy($target);
            throw new \DomainException('PHOTO_PROCESSING_FAILED');
        }
        return $target;
    }

    private function encodeWithinLimit(\GdImage $image): string
    {
        $current=$image;
        try {
            foreach ([90,86,82,78,74,70] as $quality) {
                $bytes=$this->webp($current,$quality);
                if (strlen($bytes)<=self::TARGET_BYTES) return $bytes;
            }
            for ($attempt=0;$attempt<5;$attempt++) {
                $next=$this->resize($current,max(1,(int)(imagesx($current)*.84)),max(1,(int)(imagesy($current)*.84)));
                if ($current !== $image) imagedestroy($current);
                $current=$next;
                foreach ([82,76,70,64] as $quality) {
                    $bytes=$this->webp($current,$quality);
                    if (strlen($bytes)<=self::TARGET_BYTES) return $bytes;
                }
            }
        } finally {
            if ($current !== $image) imagedestroy($current);
        }
        throw new \DomainException('PHOTO_COMPRESSION_FAILED');
    }

    private function webp(\GdImage $image, int $quality): string
    {
        ob_start();
        try {
            if (!imagewebp($image,null,$quality)) throw new \DomainException('PHOTO_PROCESSING_FAILED');
            $bytes=ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!is_string($bytes) || $bytes==='') throw new \DomainException('PHOTO_PROCESSING_FAILED');
        return $bytes;
    }
}
