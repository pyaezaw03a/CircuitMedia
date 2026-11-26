<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Normalize product stills onto one shared wide canvas (3:2 white frame)
 * so every brand/source looks consistent in cards, heroes, and compare.
 */
final class PhotoFormat
{
    public const WIDTH = 1200;
    public const HEIGHT = 800;
    public const INNER_PAD = 0.07;

    public static function toWideCanvas(string $binary): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $src = @imagecreatefromstring($binary);
        if ($src === false) {
            return null;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        if ($sw < 8 || $sh < 8) {
            imagedestroy($src);
            return null;
        }

        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        if ($canvas === false) {
            imagedestroy($src);
            return null;
        }
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, self::WIDTH, self::HEIGHT, $white);

        $innerW = (int) round(self::WIDTH * (1 - (2 * self::INNER_PAD)));
        $innerH = (int) round(self::HEIGHT * (1 - (2 * self::INNER_PAD)));
        $scale = min($innerW / $sw, $innerH / $sh);
        $dw = max(1, (int) round($sw * $scale));
        $dh = max(1, (int) round($sh * $scale));
        $dx = (int) round((self::WIDTH - $dw) / 2);
        $dy = (int) round((self::HEIGHT - $dh) / 2);
        imagecopyresampled($canvas, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);
        imagedestroy($src);

        ob_start();
        $ok = imagejpeg($canvas, null, 90);
        imagedestroy($canvas);
        $out = ob_get_clean();
        if (!$ok || !is_string($out) || $out === '') {
            return null;
        }
        return $out;
    }
}
