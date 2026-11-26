<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Build clean Apple-style per-color stills by cropping GSMArena color lineups
 * (and dual front/back composites) onto a white studio canvas.
 */
final class ColorStills
{
    private const VERSION = 'v1-lineup-split';
    private const CANVAS_W = 1200;
    private const CANVAS_H = 800;

    /**
     * @param list<string> $listedColors
     * @param list<array<string, mixed>|string> $photos
     * @return array<string, string> lowercased label => public /media/still/… URL
     */
    public static function fromDevicePhotos(array $listedColors, array $photos): array
    {
        $labels = [];
        foreach ($listedColors as $color) {
            $label = strtolower(trim((string) $color));
            if ($label !== '') {
                $labels[] = $label;
            }
        }
        $labels = array_values(array_unique($labels));
        if (count($labels) < 2) {
            return [];
        }

        $urls = [];
        foreach ($photos as $photo) {
            if (is_string($photo) && $photo !== '') {
                $urls[] = $photo;
                continue;
            }
            if (!is_array($photo)) {
                continue;
            }
            $url = trim((string) ($photo['url'] ?? ''));
            if ($url !== '') {
                $urls[] = $url;
            }
        }
        $urls = array_values(array_unique($urls));
        if ($urls === []) {
            return [];
        }

        // Prefer wide GSMArena /vv/pics/ frames (often the multi-color lineup).
        usort($urls, static function (string $a, string $b): int {
            return self::lineupCandidateScore($b) <=> self::lineupCandidateScore($a);
        });

        foreach (array_slice($urls, 0, 6) as $url) {
            if (self::lineupCandidateScore($url) < 20) {
                continue;
            }
            $binary = self::fetch($url);
            if ($binary === null) {
                continue;
            }
            $map = self::splitLineupToColors($binary, $labels);
            if (count($map) >= 2) {
                return $map;
            }
        }
        return [];
    }

    /**
     * Crop a dual front/back composite to the primary (usually rear) device and
     * return a public still URL. Used sparingly — never for multi-phone lineups.
     */
    public static function isolateHeroStill(string $sourceUrl): string
    {
        $sourceUrl = trim($sourceUrl);
        if ($sourceUrl === '' || self::isStillUrl($sourceUrl)) {
            return $sourceUrl;
        }
        // Never "clean" an obvious multi-phone lineup into a canvas — it looks worse.
        if (self::lineupCandidateScore($sourceUrl) >= 40) {
            return '';
        }
        $key = sha1(self::VERSION . '|hero-v2|' . $sourceUrl);
        $path = self::path($key);
        if (is_file($path) && filesize($path) > 512) {
            return self::publicUrl($key);
        }
        $binary = self::fetch($sourceUrl);
        if ($binary === null) {
            return '';
        }
        $isolated = self::isolatePrimaryDevice($binary);
        // Only accept a successful single-device crop — never paste the whole frame.
        if ($isolated === null) {
            return '';
        }
        $canvas = self::toStudioCanvas($isolated);
        if ($canvas === null) {
            return '';
        }
        if (!self::write($key, $canvas)) {
            return '';
        }
        return self::publicUrl($key);
    }

    public static function isStillUrl(string $url): bool
    {
        return (bool) preg_match('#/media/still/[a-f0-9]{40}$#', $url);
    }

    public static function publicUrl(string $key): string
    {
        return \url('/media/still/' . $key);
    }

    public static function serve(string $key): void
    {
        $key = strtolower(trim($key));
        if (!preg_match('/^[a-f0-9]{40}$/', $key)) {
            http_response_code(404);
            return;
        }
        $path = self::path($key);
        if (!is_file($path) || filesize($path) < 512) {
            http_response_code(404);
            return;
        }
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=2592000, immutable');
        header('Content-Length: ' . (string) filesize($path));
        readfile($path);
    }

    private static function lineupCandidateScore(string $url): int
    {
        $u = strtolower($url);
        $score = 0;
        if (str_contains($u, '/vv/pics/')) {
            $score += 40;
        }
        if (str_contains($u, '/vv/bigpic/')) {
            $score -= 30;
        }
        if (preg_match('/-([0-9]+)\.(jpe?g|png|webp)(\?|$)/', $u, $m)) {
            $n = (int) $m[1];
            // Higher indices are often color lineups / official multi-shots.
            if ($n >= 2) {
                $score += 25;
            } elseif ($n === 1) {
                $score += 10;
            }
        }
        if (preg_match('/(color|colours|lineup|family)/i', $u)) {
            $score += 30;
        }
        return $score;
    }

    /**
     * @param list<string> $labels lowercased
     * @return array<string, string>
     */
    private static function splitLineupToColors(string $binary, array $labels): array
    {
        if (!function_exists('imagecreatefromstring')) {
            return [];
        }
        $src = @imagecreatefromstring($binary);
        if ($src === false) {
            return [];
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $n = count($labels);
        if ($w < 280 || $h < 180 || $n < 2) {
            imagedestroy($src);
            return [];
        }

        // Lineups pack N phones across. Allow near-square frames when N phones still fit.
        $aspect = $w / max(1, $h);
        $stripW = $w / $n;
        if ($stripW < 90) {
            imagedestroy($src);
            return [];
        }
        // Reject tall single-phone portraits mistaken for lineups.
        if ($aspect < 0.75) {
            imagedestroy($src);
            return [];
        }
        // Spec-sheet composites (front+back+edges) are near-square with only 1–2 phones.
        if ($n >= 3 && $aspect < 0.95) {
            imagedestroy($src);
            return [];
        }

        /** @var list<array{family:string,bytes:string}> $slots */
        $slots = [];
        for ($i = 0; $i < $n; $i++) {
            $pad = (int) max(4, round(($w / $n) * 0.06));
            $x0 = (int) round($i * $w / $n) + $pad;
            $x1 = (int) round(($i + 1) * $w / $n) - $pad;
            $y0 = (int) round($h * 0.05);
            $y1 = (int) round($h * 0.95);
            if ($x1 <= $x0 + 20 || $y1 <= $y0 + 20) {
                continue;
            }
            $cw = $x1 - $x0;
            $ch = $y1 - $y0;
            $crop = imagecrop($src, ['x' => $x0, 'y' => $y0, 'width' => $cw, 'height' => $ch]);
            if ($crop === false) {
                continue;
            }
            $family = self::dominantFamilyFromImage($crop);
            $jpeg = self::jpeg($crop);
            if ($jpeg === null || $family === '') {
                continue;
            }
            $canvas = self::toStudioCanvas($jpeg);
            if ($canvas === null) {
                continue;
            }
            $slots[] = ['family' => $family, 'bytes' => $canvas];
        }
        imagedestroy($src);
        if (count($slots) < 2) {
            return [];
        }

        return self::assignSlotsToLabels($slots, $labels);
    }

    /**
     * @param list<array{family:string,bytes:string}> $slots
     * @param list<string> $labels
     * @return array<string, string>
     */
    private static function assignSlotsToLabels(array $slots, array $labels): array
    {
        $map = [];
        $usedSlots = [];
        $usedLabels = [];
        $assign = static function (string $label, int $slotIndex, array $slots) use (&$map, &$usedSlots, &$usedLabels): void {
            $key = sha1(self::VERSION . '|c|' . $label . '|' . sha1($slots[$slotIndex]['bytes']));
            if (!self::write($key, $slots[$slotIndex]['bytes'])) {
                return;
            }
            $map[$label] = self::publicUrl($key);
            $usedSlots[$slotIndex] = true;
            $usedLabels[$label] = true;
        };

        // Pass 1: strong family match.
        foreach ($labels as $label) {
            $want = \color_label_family($label);
            $best = null;
            $bestScore = -1;
            foreach ($slots as $i => $slot) {
                if (isset($usedSlots[$i])) {
                    continue;
                }
                $score = self::familyMatchScore($want, $slot['family']);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $i;
                }
            }
            if ($best === null || $bestScore < 50) {
                continue;
            }
            $assign($label, $best, $slots);
        }

        // Pass 2: weaker aliases (marble purples often read as pink/silver).
        foreach ($labels as $label) {
            if (isset($usedLabels[$label])) {
                continue;
            }
            $want = \color_label_family($label);
            $best = null;
            $bestScore = -1;
            foreach ($slots as $i => $slot) {
                if (isset($usedSlots[$i])) {
                    continue;
                }
                $score = self::familyMatchScore($want, $slot['family']);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $i;
                }
            }
            if ($best === null || $bestScore < 40) {
                continue;
            }
            $assign($label, $best, $slots);
        }

        // Pass 3: leftover labels ← leftover strips (GSMArena left-to-right order).
        $freeSlots = [];
        foreach ($slots as $i => $_) {
            if (!isset($usedSlots[$i])) {
                $freeSlots[] = $i;
            }
        }
        foreach ($labels as $label) {
            if (isset($usedLabels[$label]) || $freeSlots === []) {
                continue;
            }
            $assign($label, array_shift($freeSlots), $slots);
        }

        return $map;
    }

    private static function familyMatchScore(string $want, string $got): int
    {
        if ($want === $got) {
            return 100;
        }
        $aliases = [
            'purple' => ['pink', 'silver'],
            'pink' => ['purple'],
            'blue' => ['cyan', 'silver'],
            'cyan' => ['blue'],
            'orange' => ['yellow', 'red'],
            'yellow' => ['orange'],
            'red' => ['orange'],
            'silver' => ['white', 'black', 'purple', 'blue'],
            'white' => ['silver'],
            'black' => ['silver'],
        ];
        if (in_array($got, $aliases[$want] ?? [], true)) {
            return 70;
        }
        return 0;
    }

    /**
     * @param \GdImage $img
     */
    private static function dominantFamilyFromImage($img): string
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $rs = 0;
        $gs = 0;
        $bs = 0;
        $n = 0;
        $step = max(1, (int) floor(min($w, $h) / 40));
        for ($y = (int) ($h / 3); $y < (int) (2 * $h / 3); $y += $step) {
            for ($x = (int) ($w / 3); $x < (int) (2 * $w / 3); $x += $step) {
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $sum = $r + $g + $b;
                if ($sum > 730 || $sum < 40) {
                    continue;
                }
                $rs += $r;
                $gs += $g;
                $bs += $b;
                $n++;
            }
        }
        if ($n < 8) {
            return '';
        }
        $r = (int) round($rs / $n);
        $g = (int) round($gs / $n);
        $b = (int) round($bs / $n);
        return self::rgbFamily($r, $g, $b);
    }

    private static function rgbFamily(int $r, int $g, int $b): string
    {
        $mx = max($r, $g, $b);
        $mn = min($r, $g, $b);
        $light = ($mx + $mn) / 2;
        $sat = $mx > 0 ? (($mx - $mn) / $mx) : 0.0;
        if ($sat < 0.12) {
            if ($light > 200) {
                return 'white';
            }
            if ($light < 90) {
                return 'black';
            }
            return 'silver';
        }
        $rf = $r / 255;
        $gf = $g / 255;
        $bf = $b / 255;
        $delta = $mx / 255 - $mn / 255;
        if ($mx === $r) {
            $hue = 60 * fmod((($gf - $bf) / max(0.0001, $delta)), 6);
        } elseif ($mx === $g) {
            $hue = 60 * ((($bf - $rf) / max(0.0001, $delta)) + 2);
        } else {
            $hue = 60 * ((($rf - $gf) / max(0.0001, $delta)) + 4);
        }
        if ($hue < 0) {
            $hue += 360;
        }
        if ($hue < 18 || $hue >= 345) {
            return 'red';
        }
        if ($hue < 45) {
            return 'orange';
        }
        if ($hue < 70) {
            return 'yellow';
        }
        if ($hue < 160) {
            return 'green';
        }
        if ($hue < 200) {
            return 'cyan';
        }
        if ($hue < 255) {
            return 'blue';
        }
        if ($hue < 295) {
            return 'purple';
        }
        return 'pink';
    }

    private static function isolatePrimaryDevice(string $binary): ?string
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
        $aspect = $w / max(1, $h);
        // Near-square dual front/back composites → keep left (rear) phone.
        if ($w >= 400 && $aspect >= 0.85 && $aspect <= 1.2) {
            $crop = imagecrop($src, [
                'x' => 0,
                'y' => 0,
                'width' => (int) max(40, round($w * 0.48)),
                'height' => $h,
            ]);
            imagedestroy($src);
            if ($crop === false) {
                return null;
            }
            return self::jpeg($crop);
        }
        imagedestroy($src);
        return null;
    }

    private static function toStudioCanvas(string $jpegBytes): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $src = @imagecreatefromstring($jpegBytes);
        if ($src === false) {
            return null;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        if ($sw < 40 || $sh < 40) {
            imagedestroy($src);
            return null;
        }
        $canvas = imagecreatetruecolor(self::CANVAS_W, self::CANVAS_H);
        if ($canvas === false) {
            imagedestroy($src);
            return null;
        }
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, self::CANVAS_W, self::CANVAS_H, $white);

        $pad = 0.12;
        $maxW = (int) round(self::CANVAS_W * (1 - 2 * $pad));
        $maxH = (int) round(self::CANVAS_H * (1 - 2 * $pad));
        $scale = min($maxW / $sw, $maxH / $sh);
        $dw = (int) max(1, round($sw * $scale));
        $dh = (int) max(1, round($sh * $scale));
        $dx = (int) round((self::CANVAS_W - $dw) / 2);
        $dy = (int) round((self::CANVAS_H - $dh) / 2);
        imagecopyresampled($canvas, $src, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);
        imagedestroy($src);
        return self::jpeg($canvas);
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
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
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

    private static function write(string $key, string $bytes): bool
    {
        $root = self::root();
        if (!is_dir($root) && !@mkdir($root, 0775, true) && !is_dir($root)) {
            return false;
        }
        return @file_put_contents(self::path($key), $bytes) !== false;
    }

    private static function path(string $key): string
    {
        return self::root() . '/' . $key . '.jpg';
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/color-stills';
    }
}
