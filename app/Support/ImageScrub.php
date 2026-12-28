<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Rasmni qayta kodlaydi: EXIF (GPS, qurilma, vaqt) va boshqa metama’lumotlar tushib qoladi, yo‘nalish saqlanadi. */
class ImageScrub
{
    /** GD har pikselga 4 bayt oladi (burishda ikki marta): undan kattasi PHP xotirasini tugatib 500 beradi. */
    private const MAX_PIXELS = 40_000_000;

    /** @return array{0: string, 1: string} [vaqtinchalik fayl yo‘li, kengaytma] */
    public static function clean(UploadedFile $file, string $field = 'photos'): array
    {
        [$w, $h] = @getimagesize($file->getRealPath()) ?: [0, 0];
        $img = $w * $h <= self::MAX_PIXELS ? @imagecreatefromstring((string) file_get_contents($file->getRealPath())) : false;
        if ($img === false) {
            throw ValidationException::withMessages([$field => __('validation.image', ['attribute' => 'photo'])]);
        }

        if (str_starts_with((string) $file->getMimeType(), 'image/jpeg')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1)] ?? 0;
            if ($turn !== 0 && ($rotated = imagerotate($img, $turn, 0)) !== false) {
                $img = $rotated;
            }
        }

        $png = str_starts_with((string) $file->getMimeType(), 'image/png');
        $ext = $png ? 'png' : 'jpg';
        $path = sys_get_temp_dir().'/scrub'.Str::random(20).'.'.$ext;
        if ($png) {
            imagesavealpha($img, true);
            imagepng($img, $path);
        } else {
            imagejpeg($img, $path, 90);
        }

        return [$path, $ext];
    }
}
