<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Space backgrounds: the built-in NASA/ESA images (public/images/backgrounds) plus images the admin
 * uploads. The admin can hide built-in ones and delete uploaded ones; at least one always stays.
 */
final class Backgrounds
{
    public const MAX_WIDTH = 2560;

    public const THUMB = [320, 200];

    /**
     * @return array<string, array{name: string, url: string, thumb: string, builtIn: bool, hidden: bool}>
     */
    public static function all(bool $withHidden = false): array
    {
        $hidden = Content::get('hidden_backgrounds');
        $list = [];

        foreach (config('qwarterz.backgrounds') as $key => $name) {
            $list[$key] = [
                'name' => $name,
                'url' => asset("images/backgrounds/{$key}.jpg"),
                'thumb' => asset("images/backgrounds/{$key}-thumb.jpg"),
                'builtIn' => true,
                'hidden' => in_array($key, $hidden, true),
            ];
        }
        foreach (Content::get('uploaded_backgrounds') as $item) {
            $list[$item['key']] = [
                'name' => $item['name'],
                'url' => Storage::disk('public')->url($item['path']),
                'thumb' => Storage::disk('public')->url($item['thumb']),
                'builtIn' => false,
                'hidden' => in_array($item['key'], $hidden, true),
            ];
        }

        return $withHidden ? $list : array_filter($list, fn ($b) => ! $b['hidden']);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** Saves an uploaded image (scaled to 2560 wide at most) and a small preview; returns its key. */
    public static function store(UploadedFile $file, string $name): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw new RuntimeException('Could not read the image.');
        }

        $key = 'custom-'.Str::lower(Str::random(8));
        $width = imagesx($source);
        $height = imagesy($source);

        $scale = min(1, self::MAX_WIDTH / $width);
        $full = self::resample($source, 0, 0, $width, $height, (int) round($width * $scale), (int) round($height * $scale));

        // preview: center crop to 320×200
        [$tw, $th] = self::THUMB;
        $cropW = min($width, (int) round($height * $tw / $th));
        $cropH = (int) round($cropW * $th / $tw);
        $thumb = self::resample($source, intdiv($width - $cropW, 2), intdiv($height - $cropH, 2), $cropW, $cropH, $tw, $th);
        imagedestroy($source);

        $path = "backgrounds/{$key}.jpg";
        $thumbPath = "backgrounds/{$key}-thumb.jpg";
        Storage::disk('public')->put($path, self::jpeg($full, 84));
        Storage::disk('public')->put($thumbPath, self::jpeg($thumb, 80));

        $uploaded = Content::get('uploaded_backgrounds');
        $uploaded[] = ['key' => $key, 'name' => $name, 'path' => $path, 'thumb' => $thumbPath];
        Content::put('uploaded_backgrounds', $uploaded);

        return $key;
    }

    public static function delete(string $key): void
    {
        $uploaded = Content::get('uploaded_backgrounds');
        foreach ($uploaded as $i => $item) {
            if ($item['key'] === $key) {
                Storage::disk('public')->delete([$item['path'], $item['thumb']]);
                unset($uploaded[$i]);
            }
        }
        Content::put('uploaded_backgrounds', array_values($uploaded));
        Content::put('hidden_backgrounds', array_values(array_diff(Content::get('hidden_backgrounds'), [$key])));
    }

    public static function setHidden(string $key, bool $hidden): void
    {
        $list = array_values(array_diff(Content::get('hidden_backgrounds'), [$key]));
        if ($hidden) {
            $list[] = $key;
        }
        Content::put('hidden_backgrounds', $list);
    }

    private static function resample(\GdImage $source, int $sx, int $sy, int $sw, int $sh, int $w, int $h): \GdImage
    {
        $canvas = imagecreatetruecolor(max(1, $w), max(1, $h));
        imagecopyresampled($canvas, $source, 0, 0, $sx, $sy, max(1, $w), max(1, $h), $sw, $sh);

        return $canvas;
    }

    private static function jpeg(\GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);
        imagedestroy($image);

        return (string) ob_get_clean();
    }
}
