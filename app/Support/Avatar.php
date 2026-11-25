<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Saves a profile picture as a 256×256 center-cropped image on the public disk (GD, no extra package).
 */
final class Avatar
{
    public const SIZE = 256;

    public static function store(User $user, UploadedFile $file): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw new RuntimeException('Could not read the image.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $canvas = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagecopyresampled(
            $canvas, $source, 0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            self::SIZE, self::SIZE, $side, $side
        );

        ob_start();
        $webp = function_exists('imagewebp');
        $webp ? imagewebp($canvas, null, 82) : imagejpeg($canvas, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($source);

        $path = 'avatars/'.$user->id.'-'.Str::random(8).($webp ? '.webp' : '.jpg');
        Storage::disk('public')->put($path, $bytes);

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        return $path;
    }
}
