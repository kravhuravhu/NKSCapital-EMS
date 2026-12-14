<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class TimesheetLogo
{
    public const MAX_BYTES = 1048576;
    public const MAX_SIDE = 2048;

    // Store only re-encoded pixels, never the original file or an external path.
    public static function normalize(string $encoded, string $field = 'logo_upload'): string
    {
        $reject = static function (string $message) use ($field): never {
            throw ValidationException::withMessages([$field => $message]);
        };
        $raw = base64_decode($encoded, true);
        if (! $raw || strlen($raw) > self::MAX_BYTES) {
            $reject('Choose a PNG or JPEG up to 1 MiB.');
        }
        $info = @getimagesizefromstring($raw);
        if (! $info || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)
            || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > self::MAX_SIDE) {
            $reject('Use a PNG or JPEG no larger than 2048 × 2048 pixels.');
        }
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagepng') || ! function_exists('imagejpeg')) {
            $reject('Image processing requires PHP GD with PNG and JPEG support.');
        }
        $image = @imagecreatefromstring($raw);
        if (! $image) {
            $reject('The image cannot be decoded. Export a new PNG or JPEG.');
        }

        $scale = min(1, 1024 / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $clean = imagecreatetruecolor($width, $height);
        imagealphablending($clean, false);
        imagesavealpha($clean, true);
        imagecopyresampled($clean, $image, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);

        ob_start();
        try {
            $ok = $info[2] === IMAGETYPE_JPEG
                ? imagejpeg($clean, null, 90)
                : imagepng($clean, null, 6);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (! $ok || ! $bytes || strlen($bytes) > self::MAX_BYTES) {
            $reject('The processed image is too large. Try a smaller image.');
        }

        return 'data:'.$info['mime'].';base64,'.base64_encode($bytes);
    }
}
