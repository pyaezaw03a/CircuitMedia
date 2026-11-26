<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Proxy + trim manufacturer finish stills (Apple / Samsung) so the device
 * fills the frame instead of sitting in huge studio letterboxing.
 */
final class FinishMedia
{
    private const VERSION = 'v5-reject-swatches';

    private const ALLOWED_HOSTS = [
        'store.storeimages.cdn-apple.com',
        'images.samsung.com',
        'image-us.samsung.com',
        'i01.appmifile.com',
        'i02.appmifile.com',
        'lh3.googleusercontent.com',
        'cdn.shopify.com',
    ];

    public static function isFinishPhoto(string $url): bool
    {
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        return in_array($host, self::ALLOWED_HOSTS, true);
    }

    public static function publicUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !self::isFinishPhoto($url)) {
            return $url;
        }
        self::remember($url);
        return \url('/media/finish/' . self::hash($url));
    }

    public static function remember(string $url): void
    {
        if (!self::isFinishPhoto($url)) {
            return;
        }
        $root = self::root();
        if (!is_dir($root)) {
            @mkdir($root, 0775, true);
        }
        $map = $root . '/' . self::hash($url) . '.url';
        if (!is_file($map)) {
            @file_put_contents($map, $url);
        }
    }

    public static function ensureCached(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || !self::isFinishPhoto($url)) {
            return null;
        }
        $path = self::cachePath($url);
        if (is_file($path) && filesize($path) > 512) {
            return $path;
        }
        $raw = self::fetch($url);
        if ($raw === null) {
            return null;
        }
        if (!self::sourceLooksLikeProductStill($raw)) {
            // Tiny color chips / icons must never be upscaled into the hero.
            return null;
        }
        $trimmed = self::trimToDevice($raw);
        if ($trimmed === null) {
            // Fall back to re-encoding the original if trim fails.
            $trimmed = self::passthroughJpeg($raw);
        }
        if ($trimmed === null) {
            return null;
        }
        $formatted = PhotoFormat::toWideCanvas($trimmed) ?? $trimmed;
        $root = self::root();
        if (!is_dir($root) && !@mkdir($root, 0775, true) && !is_dir($root)) {
            return null;
        }
        if (@file_put_contents($path, $formatted) === false) {
            return null;
        }
        self::remember($url);
        return $path;
    }

    /**
     * Quick reject for tiny remote stills (avoids upscaling color chips into the hero).
     */
    public static function isUsableRemote(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || !self::isFinishPhoto($url)) {
            return false;
        }
        if (!\finish_still_looks_usable($url)) {
            return false;
        }
        $path = self::cachePath($url);
        if (is_file($path) && filesize($path) > 512) {
            return true;
        }
        $info = @getimagesize($url);
        if (!is_array($info)) {
            // Can't probe - allow; ensureCached still rejects tiny bytes at serve time.
            return true;
        }
        $w = (int) ($info[0] ?? 0);
        $h = (int) ($info[1] ?? 0);
        if ($w < 280 || $h < 280) {
            return false;
        }
        $ratio = $w / max(1, $h);
        if ($w < 420 && $h < 420 && $ratio > 0.85 && $ratio < 1.15) {
            return false;
        }
        return true;
    }

    /**
     * Reject swatches and icons that would become a huge pixelated circle in the hero.
     */
    public static function sourceLooksLikeProductStill(string $binary): bool
    {
        if (!function_exists('imagecreatefromstring')) {
            return strlen($binary) >= 12_000;
        }
        $src = @imagecreatefromstring($binary);
        if ($src === false) {
            return false;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        imagedestroy($src);
        if ($w < 280 || $h < 280) {
            return false;
        }
        // Near-square chips under ~400px are almost always color dots, not devices.
        $ratio = $w / max(1, $h);
        if ($w < 420 && $h < 420 && $ratio > 0.85 && $ratio < 1.15) {
            return false;
        }
        return true;
    }

    public static function serve(string $hash): void
    {
        $hash = strtolower(trim($hash));
        if (!preg_match('/^[a-f0-9]{40}$/', $hash)) {
            http_response_code(404);
            return;
        }
        $root = self::root();
        $path = $root . '/' . $hash . '.jpg';
        $map = $root . '/' . $hash . '.url';
        if ((!is_file($path) || filesize($path) < 512) && is_file($map)) {
            $src = trim((string) file_get_contents($map));
            if ($src !== '') {
                self::ensureCached($src);
            }
        }
        if (!is_file($path) || filesize($path) < 512) {
            http_response_code(404);
            return;
        }
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=2592000, immutable');
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
    }

    /**
     * Re-encode source bytes as JPEG without trimming (fallback).
     */
    private static function passthroughJpeg(string $binary): ?string
    {
        $src = @imagecreatefromstring($binary);
        if ($src === false) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $out = self::compositeOnWhite($src, 0, 0, $w, $h);
        imagedestroy($src);
        return $out;
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/finish-renders';
    }

    private static function cachePath(string $url): string
    {
        return self::root() . '/' . self::hash($url) . '.jpg';
    }

    private static function hash(string $url): string
    {
        return sha1(self::VERSION . '|' . $url);
    }

    private static function fetch(string $url): ?string
    {
        $curl = curl_init($url);
        if ($curl === false) {
            return null;
        }
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => [
                // Prefer JPEG/PNG - avoid WebP/AVIF which GD often cannot decode.
                'Accept: image/jpeg,image/png,image/*;q=0.8,*/*;q=0.5',
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            ],
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if (!is_string($body) || $body === '' || $status < 200 || $status >= 300) {
            return null;
        }
        return $body;
    }

    /**
     * Crop away studio letterboxing (white Apple / black Samsung) so the device fills the frame.
     */
    private static function trimToDevice(string $binary): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $src = @imagecreatefromstring($binary);
        if ($src === false) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 8 || $h < 8) {
            imagedestroy($src);
            return null;
        }

        [$br, $bg, $bb] = self::backdropRgb($src, $w, $h);
        // Distance threshold - white/black studios are uniform; stay strict so dark
        // phone bodies aren't treated as empty.
        $tol = 38;

        $minX = $w;
        $minY = $h;
        $maxX = 0;
        $maxY = 0;
        $step = max(1, (int) floor(min($w, $h) / 220));
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $rgba = imagecolorat($src, $x, $y);
                $a = ($rgba & 0x7F000000) >> 24;
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;
                if ($a > 110) {
                    continue;
                }
                $dr = $r - $br;
                $dg = $g - $bg;
                $db = $b - $bb;
                if (($dr * $dr + $dg * $dg + $db * $db) <= ($tol * $tol)) {
                    continue;
                }
                if ($x < $minX) {
                    $minX = $x;
                }
                if ($y < $minY) {
                    $minY = $y;
                }
                if ($x > $maxX) {
                    $maxX = $x;
                }
                if ($y > $maxY) {
                    $maxY = $y;
                }
            }
        }

        if ($maxX <= $minX || $maxY <= $minY) {
            $out = self::compositeOnWhite($src, 0, 0, $w, $h);
            imagedestroy($src);
            return $out;
        }

        // Only trim when letterboxing is meaningful (phones are small on the canvas).
        $cw = $maxX - $minX + 1;
        $ch = $maxY - $minY + 1;
        $fill = ($cw * $ch) / (float) ($w * $h);
        if ($fill > 0.82) {
            $out = self::compositeOnWhite($src, 0, 0, $w, $h);
            imagedestroy($src);
            return $out;
        }

        $padX = (int) max(10, round($cw * 0.045));
        $padY = (int) max(10, round($ch * 0.045));
        $minX = max(0, $minX - $padX);
        $minY = max(0, $minY - $padY);
        $maxX = min($w - 1, $maxX + $padX);
        $maxY = min($h - 1, $maxY + $padY);
        $cw = $maxX - $minX + 1;
        $ch = $maxY - $minY + 1;

        $out = self::compositeOnWhite($src, $minX, $minY, $cw, $ch);
        imagedestroy($src);
        return $out;
    }

    /**
     * Average RGB of the four corners - Apple white / Samsung black studio.
     *
     * @param \GdImage $src
     * @return array{0:int,1:int,2:int}
     */
    private static function backdropRgb($src, int $w, int $h): array
    {
        $points = [
            [2, 2],
            [$w - 3, 2],
            [2, $h - 3],
            [$w - 3, $h - 3],
            [(int) ($w / 2), 2],
            [(int) ($w / 2), $h - 3],
        ];
        $sr = 0;
        $sg = 0;
        $sb = 0;
        $n = 0;
        foreach ($points as [$x, $y]) {
            $rgba = imagecolorat($src, max(0, min($w - 1, $x)), max(0, min($h - 1, $y)));
            $sr += ($rgba >> 16) & 0xFF;
            $sg += ($rgba >> 8) & 0xFF;
            $sb += $rgba & 0xFF;
            $n++;
        }
        return [(int) round($sr / $n), (int) round($sg / $n), (int) round($sb / $n)];
    }

    /**
     * @param \GdImage $src
     */
    private static function compositeOnWhite($src, int $sx, int $sy, int $cw, int $ch): ?string
    {
        $out = imagecreatetruecolor($cw, $ch);
        if ($out === false) {
            return null;
        }
        $white = imagecolorallocate($out, 255, 255, 255);
        imagefilledrectangle($out, 0, 0, $cw, $ch, $white);
        imagecopy($out, $src, 0, 0, $sx, $sy, $cw, $ch);
        return self::jpeg($out);
    }

    /**
     * @param \GdImage $img
     */
    private static function jpeg($img): ?string
    {
        ob_start();
        $ok = imagejpeg($img, null, 90);
        imagedestroy($img);
        $data = ob_get_clean();
        if (!$ok || !is_string($data) || $data === '') {
            return null;
        }
        return $data;
    }
}
