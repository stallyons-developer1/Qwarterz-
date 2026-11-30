<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Saves an ad banner on the public disk, scaled down to fit 1200×600 (never cropped, never enlarged).
 * Re-encoding with GD also strips anything hidden in the uploaded file.
 */
final class AdImage
{
    public const MAX_WIDTH = 1200;

    public const MAX_HEIGHT = 600;

    public static function store(UploadedFile $file): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw new RuntimeException('Could not read the image.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_WIDTH / $width, self::MAX_HEIGHT / $height);
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        $webp = function_exists('imagewebp');
        $webp ? imagewebp($canvas, null, 85) : imagepng($canvas);
        $bytes = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($source);

        $path = 'ads/'.Str::random(24).($webp ? '.webp' : '.png');
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }
}
