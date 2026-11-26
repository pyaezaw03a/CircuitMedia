<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Serve GSMArena device photos with www.GSMArena.com watermarks scrubbed out
 * while keeping the full original frame (no edge crop).
 */
final class PhotoClean
{
    private const VERSION = 'v9-no-scrub';

    private const ALLOWED_HOSTS = [
        'fdn2.gsmarena.com',
        'fdn.gsmarena.com',
        'fdn1.gsmarena.com',
    ];

    public static function isGsmArenaPhoto(string $url): bool
    {
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        return in_array($host, self::ALLOWED_HOSTS, true);
    }

    public static function publicUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !self::isGsmArenaPhoto($url)) {
            return $url;
        }
        self::remember($url);
        // Embed a recoverable source token so serve() works even when the
        // hash→url map cannot be written (common on root-owned XAMPP caches).
        return \url('/media/photo/' . self::hash($url)) . '?s=' . rawurlencode(self::packSource($url));
    }

    /**
     * Recolor a GSMArena still into a catalog finish (black / white / blue)
     * when the source photo is a different official color.
     */
    public static function recolorPublicUrl(string $url, string $finish): string
    {
        $url = trim($url);
        $finish = strtolower(trim($finish));
        if ($url === '' || !self::isGsmArenaPhoto($url) || !in_array($finish, ['black', 'white', 'blue'], true)) {
            return '';
        }
        self::remember($url);
        if (self::ensureRecolorCached($url, $finish) === null) {
            return '';
        }
        return \url('/media/photo/' . self::hash($url) . '/' . $finish)
            . '?s=' . rawurlencode(self::packSource($url));
    }

    public static function cachePath(string $url): string
    {
        return self::cacheRoot() . '/' . self::hash($url) . '.jpg';
    }

    public static function recolorCachePath(string $url, string $finish): string
    {
        return self::cacheRoot() . '/' . self::hash($url) . '.' . $finish . '.jpg';
    }

    /**
     * Prefer the legacy cache dir when writable; otherwise use storage/runtime/photos.
     */
    private static function cacheRoot(): string
    {
        static $root = null;
        if (is_string($root)) {
            return $root;
        }
        $candidates = [
            dirname(__DIR__, 2) . '/storage/runtime/photos',
            dirname(__DIR__, 2) . '/storage/cache/photos',
            rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . '/circuit-media-photos',
        ];
        foreach ($candidates as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            if (is_dir($dir) && is_writable($dir)) {
                $root = $dir;
                return $root;
            }
        }
        $root = $candidates[0];
        return $root;
    }

    private static function packSource(string $url): string
    {
        return rtrim(strtr(base64_encode($url), '+/', '-_'), '=');
    }

    private static function unpackSource(string $token): string
    {
        $token = trim($token);
        if ($token === '') {
            return '';
        }
        $b64 = strtr($token, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode($b64, true);
        if (!is_string($decoded) || $decoded === '') {
            return '';
        }
        return self::isGsmArenaPhoto($decoded) ? $decoded : '';
    }

    public static function ensureCached(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || !self::isGsmArenaPhoto($url)) {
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
        $cleaned = self::cleanJpeg($raw);
        if ($cleaned === null) {
            return null;
        }
        if (@file_put_contents($path, $cleaned) === false) {
            return null;
        }
        return $path;
    }

    public static function ensureRecolorCached(string $url, string $finish): ?string
    {
        $finish = strtolower(trim($finish));
        if (!in_array($finish, ['black', 'white', 'blue'], true)) {
            return null;
        }
        $path = self::recolorCachePath($url, $finish);
        if (is_file($path) && filesize($path) > 512) {
            return $path;
        }
        $srcPath = self::ensureCached($url);
        if ($srcPath === null || !is_file($srcPath)) {
            return null;
        }
        $binary = @file_get_contents($srcPath);
        if (!is_string($binary) || $binary === '') {
            return null;
        }
        $recolored = self::recolorJpeg($binary, $finish);
        if ($recolored === null) {
            return null;
        }
        if (@file_put_contents($path, $recolored) === false) {
            return null;
        }
        return $path;
    }

    public static function serve(string $hash, ?string $finish = null): void
    {
        $hash = strtolower(trim($hash));
        if (!preg_match('/^[a-f0-9]{40}$/', $hash)) {
            http_response_code(404);
            return;
        }
        $finish = $finish !== null ? strtolower(trim($finish)) : '';
        $root = self::cacheRoot();
        $map = $root . '/' . $hash . '.url';
        $srcUrl = is_file($map) ? trim((string) file_get_contents($map)) : '';
        if ($srcUrl === '' || !self::isGsmArenaPhoto($srcUrl)) {
            $srcUrl = self::unpackSource((string) ($_GET['s'] ?? ''));
        }
        if ($srcUrl !== '' && self::hash($srcUrl) !== $hash) {
            // Reject tampered tokens that don't match the path hash.
            $srcUrl = '';
        }
        if ($srcUrl !== '') {
            self::remember($srcUrl);
        }

        if ($finish !== '' && in_array($finish, ['black', 'white', 'blue'], true)) {
            $path = $srcUrl !== ''
                ? self::recolorCachePath($srcUrl, $finish)
                : ($root . '/' . $hash . '.' . $finish . '.jpg');
            if ((!is_file($path) || filesize($path) < 512) && $srcUrl !== '') {
                self::ensureRecolorCached($srcUrl, $finish);
            }
            if (!is_file($path) || filesize($path) < 512) {
                if ($srcUrl !== '') {
                    self::redirectSource($srcUrl);
                    return;
                }
                http_response_code(404);
                return;
            }
            header('Content-Type: image/jpeg');
            header('Cache-Control: public, max-age=2592000, immutable');
            header('Content-Length: ' . (string) filesize($path));
            readfile($path);
            return;
        }

        $path = $srcUrl !== ''
            ? self::cachePath($srcUrl)
            : ($root . '/' . $hash . '.jpg');
        if ((!is_file($path) || filesize($path) < 512) && $srcUrl !== '') {
            self::ensureCached($srcUrl);
        }

        if (!is_file($path) || filesize($path) < 512) {
            if ($srcUrl !== '') {
                self::redirectSource($srcUrl);
                return;
            }
            http_response_code(404);
            return;
        }

        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=2592000, immutable');
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
    }

    public static function remember(string $url): void
    {
        if (!self::isGsmArenaPhoto($url)) {
            return;
        }
        $root = self::cacheRoot();
        if (!is_dir($root)) {
            @mkdir($root, 0777, true);
        }
        $map = $root . '/' . self::hash($url) . '.url';
        if (!is_file($map)) {
            @file_put_contents($map, $url);
        }
    }

    private static function redirectSource(string $url): void
    {
        header('Cache-Control: public, max-age=600');
        header('Location: ' . $url, true, 302);
    }

    /**
     * Coarse finish family for the hero still: orange, blue, green, red, purple,
     * pink, yellow, silver, black, white - used to align color swatches with the photo.
     */
    public static function dominantFamily(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || !self::isGsmArenaPhoto($url)) {
            return null;
        }
        $path = self::ensureCached($url);
        if ($path === null || !is_file($path)) {
            return null;
        }
        $toneFile = preg_replace('/\.jpg$/', '.tone', $path) ?: ($path . '.tone');
        if (is_file($toneFile)) {
            $cached = trim((string) file_get_contents($toneFile));
            if ($cached !== '') {
                return $cached;
            }
        }
        if (!function_exists('imagecreatefromjpeg')) {
            return null;
        }
        $img = @imagecreatefromjpeg($path);
        if ($img === false) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w < 8 || $h < 8) {
            imagedestroy($img);
            return null;
        }
        $sumR = 0;
        $sumG = 0;
        $sumB = 0;
        $count = 0;
        $stepX = max(1, (int) floor($w / 36));
        $stepY = max(1, (int) floor($h / 36));
        $x0 = (int) floor($w * 0.22);
        $x1 = (int) floor($w * 0.78);
        $y0 = (int) floor($h * 0.18);
        $y1 = (int) floor($h * 0.82);
        for ($y = $y0; $y < $y1; $y += $stepY) {
            for ($x = $x0; $x < $x1; $x += $stepX) {
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $sum = $r + $g + $b;
                // Skip near-white studio backdrop and near-black voids.
                if ($sum > 730 || $sum < 45) {
                    continue;
                }
                $sumR += $r;
                $sumG += $g;
                $sumB += $b;
                $count++;
            }
        }
        imagedestroy($img);
        if ($count < 12) {
            return null;
        }
        $r = $sumR / $count;
        $g = $sumG / $count;
        $b = $sumB / $count;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;
        $light = ($max + $min) / 2.0;
        $sat = $max < 1 ? 0.0 : $delta / $max;

        if ($sat < 0.12) {
            $family = $light > 200 ? 'white' : ($light < 78 ? 'black' : 'silver');
        } else {
            // Hue in degrees from RGB.
            if ($delta < 1) {
                $hue = 0.0;
            } elseif ($max === $r) {
                $hue = 60 * fmod((($g - $b) / $delta), 6);
            } elseif ($max === $g) {
                $hue = 60 * ((($b - $r) / $delta) + 2);
            } else {
                $hue = 60 * ((($r - $g) / $delta) + 4);
            }
            if ($hue < 0) {
                $hue += 360;
            }
            if ($hue < 18 || $hue >= 345) {
                $family = 'red';
            } elseif ($hue < 45) {
                $family = 'orange';
            } elseif ($hue < 70) {
                $family = 'yellow';
            } elseif ($hue < 160) {
                $family = 'green';
            } elseif ($hue < 200) {
                $family = 'cyan';
            } elseif ($hue < 255) {
                $family = 'blue';
            } elseif ($hue < 295) {
                $family = 'purple';
            } else {
                $family = 'pink';
            }
        }
        @file_put_contents($toneFile, $family);
        return $family;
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
            CURLOPT_TIMEOUT => 18,
            CURLOPT_HTTPHEADER => [
                'Accept: image/jpeg,image/png,image/*;q=0.8,*/*;q=0.5',
                'User-Agent: CircuitMedia/2.0 (+https://circuit-media.com)',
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
     * Serve the photo untouched (no clone-stamp scrubbing).
     *
     * Scrub passes were removed: they produced glitches - black blocks over
     * SAMSUNG logos on flip-phone hinges and dark blotches near camera modules.
     * A faint source watermark beats a corrupted photo.
     */
    private static function cleanJpeg(string $binary): ?string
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
        imagedestroy($src);
        if ($w < 40 || $h < 40) {
            return null;
        }
        return PhotoFormat::toWideCanvas($binary) ?? $binary;
    }

    /**
     * Retone phone pixels toward a catalog finish while keeping the studio backdrop.
     */
    private static function recolorJpeg(string $binary, string $finish): ?string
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

        // Soft targets for common finishes.
        $targets = [
            'black' => [18, 18, 20],
            'white' => [242, 240, 234],
            'blue' => [45, 90, 150],
        ];
        [$tr, $tg, $tb] = $targets[$finish] ?? [128, 128, 128];

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($src, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $sum = $r + $g + $b;
                // Preserve near-white studio backdrop.
                if ($sum > 720) {
                    continue;
                }
                // Preserve deep voids / hard shadows.
                if ($sum < 28) {
                    continue;
                }
                $max = max($r, $g, $b);
                $min = min($r, $g, $b);
                $delta = $max - $min;
                $lum = (int) round(0.299 * $r + 0.587 * $g + 0.114 * $b);
                $sat = $max < 1 ? 0.0 : $delta / $max;

                // Keep bright specular highlights mostly intact (slightly neutralized).
                if ($lum > 210 && $sat < 0.18) {
                    $nr = (int) round(($r * 0.35) + (245 * 0.65));
                    $ng = (int) round(($g * 0.35) + (245 * 0.65));
                    $nb = (int) round(($b * 0.35) + (245 * 0.65));
                    imagesetpixel($src, $x, $y, ($nr << 16) | ($ng << 8) | $nb);
                    continue;
                }

                // Shade factor from original luminance so curves stay 3D.
                $shade = max(0.12, min(1.0, $lum / 210.0));
                if ($finish === 'black') {
                    // Dark graphite body; keep a little highlight room.
                    $v = (int) round(12 + ($lum * 0.22));
                    $nr = $v;
                    $ng = $v;
                    $nb = min(255, $v + 1);
                } elseif ($finish === 'white') {
                    // Preserve only near-black optics (lens glass), not soft body shadows.
                    if ($lum < 32 && $sat < 0.22) {
                        $v = (int) round($lum * 0.92);
                        $nr = $v;
                        $ng = $v;
                        $nb = $v;
                    } else {
                        // Soft pearl: map full luminance into a light off-white band.
                        $v = (int) round(168 + ($lum / 255.0) * 80);
                        $nr = min(255, $v + 4);
                        $ng = min(255, $v + 1);
                        $nb = min(255, max(0, $v - 2));
                    }
                } else {
                    // Keep dark optics mostly dark on blue finishes too.
                    if ($lum < 50) {
                        $nr = (int) round($lum * 0.7);
                        $ng = (int) round($lum * 0.75);
                        $nb = (int) round(min(255, $lum * 1.1));
                    } else {
                        $nr = (int) round($tr * $shade);
                        $ng = (int) round($tg * $shade);
                        $nb = (int) round($tb * $shade);
                    }
                }
                imagesetpixel(
                    $src,
                    $x,
                    $y,
                    (max(0, min(255, $nr)) << 16) | (max(0, min(255, $ng)) << 8) | max(0, min(255, $nb))
                );
            }
        }

        ob_start();
        imagejpeg($src, null, 90);
        $out = ob_get_clean();
        imagedestroy($src);
        return is_string($out) && $out !== '' ? $out : null;
    }

}
