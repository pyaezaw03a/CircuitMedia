<?php

declare(strict_types=1);

namespace App\Services;

/**
 * First-person reviewer copy for device pages.
 * Prefers Gemini when configured; otherwise writes an editorial take from specs.
 */
final class DeviceReviewCopy
{
    /**
     * @param array<string, mixed> $device
     * @return array{whoFor:string,strengths:list<string>,tradeoffs:list<string>,bestFor:list<string>,source:string}
     */
    public static function forDevice(array $device): array
    {
        $editorial = self::fromDevice($device);
        $cached = self::readCache($device);
        if ($cached !== null) {
            return $cached;
        }

        $ai = self::fromGemini($device, $editorial);
        if ($ai !== null) {
            self::writeCache($device, $ai);
            return $ai;
        }

        return $editorial;
    }

    /**
     * Attach first-person review fields used on device and compare pages.
     * Compare must pass $liveAi = false so table renders never call Gemini.
     *
     * @param array<string, mixed> $device
     * @return array<string, mixed>
     */
    public static function applyTo(array $device, bool $liveAi = true): array
    {
        $copy = $liveAi
            ? self::forDevice($device)
            : (self::readCache($device) ?? self::fromDevice($device));
        $device['summary'] = $copy['whoFor'];
        $device['bestFor'] = $copy['bestFor'] !== [] ? $copy['bestFor'] : ($device['bestFor'] ?? []);
        $device['pros'] = $copy['strengths'];
        $device['cons'] = $copy['tradeoffs'];
        $device['reviewVoice'] = $copy['source'];
        $device['reviewTake'] = $copy;
        $device['sourceAttr'] = \device_source_attribution($device);
        return $device;
    }

    /**
     * @param array<string, mixed> $device
     * @return array{whoFor:string,strengths:list<string>,tradeoffs:list<string>,bestFor:list<string>,source:string}
     */
    public static function fromDevice(array $device): array
    {
        $features = Catalog::featuresOf($device) ?? [];
        $brand = trim((string) ($device['brand'] ?? ''));
        $model = trim((string) ($device['model'] ?? ''));
        $name = trim($brand . ' ' . $model);
        if ($name === '' || GsmArena::looksLikeDeviceSlug($name)) {
            $name = 'This device';
        }
        $category = (string) ($device['category'] ?? 'phone');
        if (!in_array($category, ['phone', 'tablet', 'watch'], true)) {
            $category = 'phone';
        }
        return self::editorial($name, $category, $features);
    }

    /**
     * @param array<string, mixed> $features
     * @return array{whoFor:string,strengths:list<string>,tradeoffs:list<string>,bestFor:list<string>,source:string}
     */
    public static function editorial(string $name, string $category, array $features): array
    {
        $tier = self::tier($features, $name);
        $seed = strtolower($name . '|' . $category);
        $whoFor = self::whoFor($name, $category, $tier, $features, $seed);
        $strengths = self::strengths($category, $tier, $features, $seed);
        $tradeoffs = self::tradeoffs($category, $tier, $features, $seed);
        $bestFor = self::bestFor($category, $features);

        return [
            'whoFor' => $whoFor,
            'strengths' => array_values(array_slice($strengths, 0, 5)),
            'tradeoffs' => array_values(array_slice($tradeoffs, 0, 4)),
            'bestFor' => $bestFor,
            'source' => 'editorial',
        ];
    }

    /**
     * @param array<string, mixed> $device
     * @param array{whoFor:string,strengths:list<string>,tradeoffs:list<string>,bestFor:list<string>,source:string} $fallback
     * @return array{whoFor:string,strengths:list<string>,tradeoffs:list<string>,bestFor:list<string>,source:string}|null
     */
    private static function fromGemini(array $device, array $fallback): ?array
    {
        $key = self::geminiKey();
        if ($key === '') {
            return null;
        }

        $features = Catalog::featuresOf($device) ?? [];
        $name = trim((string) ($device['brand'] ?? '') . ' ' . (string) ($device['model'] ?? ''));
        $category = (string) ($device['category'] ?? 'phone');
        $facts = [
            'name' => $name,
            'category' => $category,
            'year' => $features['releaseYear'] ?? null,
            'displayInches' => $features['displayInches'] ?? null,
            'panel' => $features['displayPanel'] ?? null,
            'oled' => !empty($features['isOled']),
            'refreshHz' => $features['refreshHz'] ?? null,
            'chipset' => $features['chipset'] ?? null,
            'batteryMah' => $features['batteryMah'] ?? null,
            'chargeWatts' => $features['chargeWatts'] ?? null,
            'mainCameraMp' => $features['mainCameraMp'] ?? null,
            'lenses' => $features['lensCount'] ?? null,
            'periscope' => !empty($features['hasPeriscope']),
            'telephoto' => !empty($features['hasTelephoto']),
            'weightGrams' => $features['weightGrams'] ?? null,
            'ipRating' => $features['ipRating'] ?? null,
            'stylus' => !empty($features['stylusSupport']),
            'priceUsd' => $features['priceUsd'] ?? null,
            'os' => $features['os'] ?? null,
        ];

        $prompt = <<<PROMPT
You are a senior gadget reviewer writing for Circuit Media. Write like a person who lived with this device for a week — opinionated, specific, a little conversational. Never dump specs.

Return JSON only:
{
  "whoFor": "2-4 sentences. Who should buy it, how it feels day to day, and who should skip it. Do not list chipset names, megapixels, or Hz as a shopping list.",
  "strengths": ["4-5 short first-person observations about living with it"],
  "tradeoffs": ["3-4 honest caveats a friend would mention"],
  "bestFor": ["2-3 short tags such as Gaming, Photography, Everyday use"]
}

Device facts (use as background, not as the prose):
PROMPT;
        $prompt .= "\n" . json_encode($facts, JSON_UNESCAPED_SLASHES);

        $models = array_values(array_unique(array_filter([
            trim((string) \app_config('env.ai_model', '')),
            'gemini-2.0-flash',
            'gemini-1.5-flash',
        ])));

        foreach ($models as $model) {
            if ($model === '' || str_starts_with(strtolower($model), 'gpt-')) {
                continue;
            }
            $parsed = self::askGemini($key, $model, $prompt);
            if ($parsed !== null) {
                return $parsed;
            }
        }
        return null;
    }

    /**
     * @return array{whoFor:string,strengths:list<string>,tradeoffs:list<string>,bestFor:list<string>,source:string}|null
     */
    private static function askGemini(string $key, string $model, string $prompt): ?array
    {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($model)
            . ':generateContent?key=' . rawurlencode($key);
        $body = json_encode([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.75,
                'maxOutputTokens' => 700,
                'responseMimeType' => 'application/json',
            ],
        ], JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            return null;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => $body,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $raw === '' || $status >= 400) {
            return null;
        }
        $payload = json_decode($raw, true);
        $text = (string) ($payload['candidates'][0]['content']['parts'][0]['text'] ?? '');
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $text, $m)) {
            $text = $m[1];
        }
        $decoded = json_decode($text, true);
        if (!is_array($decoded)) {
            return null;
        }
        $who = trim((string) ($decoded['whoFor'] ?? $decoded['who_for'] ?? $decoded['summary'] ?? ''));
        $strengths = self::stringList($decoded['strengths'] ?? $decoded['pros'] ?? []);
        $tradeoffs = self::stringList($decoded['tradeoffs'] ?? $decoded['cons'] ?? []);
        $bestFor = self::stringList($decoded['bestFor'] ?? $decoded['best_for'] ?? []);
        if ($who === '' || $strengths === [] || $tradeoffs === []) {
            return null;
        }
        return [
            'whoFor' => $who,
            'strengths' => array_slice($strengths, 0, 5),
            'tradeoffs' => array_slice($tradeoffs, 0, 4),
            'bestFor' => array_slice($bestFor, 0, 3),
            'source' => 'gemini',
        ];
    }

    private static function geminiKey(): string
    {
        $direct = trim((string) \app_config('env.gemini_api_key', ''));
        if ($direct !== '') {
            return $direct;
        }
        $url = strtolower(trim((string) \app_config('env.ai_api_url', '')));
        $key = trim((string) \app_config('env.ai_api_key', ''));
        if ($key !== '' && ($url === '' || str_contains($url, 'generativelanguage.googleapis.com') || str_contains($url, 'gemini'))) {
            return $key;
        }
        return '';
    }

    /** @param mixed $value */
    private static function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            $text = trim((string) $item);
            if ($text !== '') {
                $out[] = $text;
            }
        }
        return array_values(array_unique($out));
    }

    /** @param array<string, mixed> $features */
    private static function whoFor(string $name, string $category, string $tier, array $features, string $seed): string
    {
        $short = self::shortName($name);
        $noun = $category === 'watch' ? 'watch' : ($category === 'tablet' ? 'tablet' : 'phone');
        $open = self::pick(self::openers($tier, $noun, $short), $seed . '|open');
        $live = self::pick(self::livedWith($category, $tier, $features), $seed . '|live');
        $skip = self::pick(self::skipLines($category, $tier, $features), $seed . '|skip');
        return trim($open . ' ' . $live . ' ' . $skip);
    }

    /** @param array<string, mixed> $features */
    private static function openers(string $tier, string $noun, string $short): array
    {
        $the = $short !== '' ? $short : 'this ' . $noun;
        return match ($tier) {
            'flagship' => [
                "I'd buy {$the} if I wanted one {$noun} that doesn't make me compromise, and I was ready to pay for that privilege.",
                "{$the} is the 'just get the good one' pick — the {$noun} I'd hand someone who hates shopping and wants the top of the range.",
                "If you want the no-apology {$noun} this year, {$the} is the one I'd actually keep after the honeymoon week.",
            ],
            'upper' => [
                "{$the} is the {$noun} I'd recommend when you want flagship habits without writing a flagship cheque.",
                "I'd look at {$the} if I wanted something fast, current, and a little extra — without going full Ultra.",
                "This is the sweet-spot {$noun}: enough power that you stop thinking about it, priced like you still might.",
            ],
            'mid' => [
                "I'd buy {$the} for everyday life — messages, maps, photos, a bit of video — without pretending it's a flagship.",
                "{$the} is the honest mid-ranger: good enough that most people will never miss the expensive stuff.",
                "If you want a {$noun} that just works and doesn't demand attention, this is the lane I'd shop in.",
            ],
            default => [
                "I'd buy {$the} if I needed a {$noun} that does the basics well and I wanted to keep the budget sane.",
                "This is the {$noun} I'd give someone who mostly chats, scrolls, and takes the odd photo — no theatre required.",
                "{$the} isn't trying to impress a spec sheet. It's trying to be the {$noun} you forget is a compromise.",
            ],
        };
    }

    /**
     * @param array<string, mixed> $features
     * @return list<string>
     */
    private static function livedWith(string $category, string $tier, array $features): array
    {
        $lines = [];
        $hz = (float) ($features['refreshHz'] ?? 0);
        $oled = !empty($features['isOled']);
        $mah = (float) ($features['batteryMah'] ?? 0);
        $grams = (float) ($features['weightGrams'] ?? 0);
        $inches = (float) ($features['displayInches'] ?? 0);
        $charge = (float) ($features['chargeWatts'] ?? 0);

        if ($category === 'watch') {
            $lines[] = 'On the wrist it should feel like a quiet assistant, not a second phone you have to manage.';
            if ($mah >= 400) {
                $lines[] = 'Battery anxiety is the enemy of a watch; this one looks like it can disappear for a couple of days.';
            }
            $lines[] = 'I care more about whether I notice it at 4pm than about what the chipset is called.';
            return $lines;
        }

        if ($category === 'tablet') {
            $lines[] = 'The test for a tablet is simple: would I actually take it to the sofa instead of a laptop?';
            if (!empty($features['stylusSupport'])) {
                $lines[] = 'The stylus is the difference between a big phone and something I would sketch or mark up on.';
            }
            if ($oled && $hz >= 120) {
                $lines[] = 'That screen is the whole argument — once you scroll on it, going back to a dull panel feels cheap.';
            }
            return $lines !== [] ? $lines : ['Day to day it should feel like a canvas, not a spec list with a battery.'];
        }

        if ($oled && $hz >= 120) {
            $lines[] = 'After a day with a 120Hz OLED, a 60Hz LCD feels like someone poured sand in the scrolling.';
        } elseif ($oled) {
            $lines[] = 'The OLED is the bit you notice at night: blacks that actually go black, not grey rectangles.';
        }
        if ($mah >= 5500) {
            $lines[] = "I'd expect to make it to bed without hunting for a charger — that's the real luxury, not a benchmark screenshot.";
        } elseif ($charge >= 80) {
            $lines[] = 'Even if the battery is merely fine, fast charging forgives a lot of sins at lunchtime.';
        }
        if (!empty($features['hasPeriscope']) || (($features['mainCameraMp'] ?? 0) >= 50 && !empty($features['hasOis']))) {
            $lines[] = "I'd take this out when the photo actually matters — not just for the 'good enough' group chat snap.";
        }
        if ($grams >= 225 || $inches >= 6.7) {
            $lines[] = "It's a two-hand phone. Pockets and one-thumb typing are the tax you pay for that screen.";
        } elseif ($inches > 0 && $inches <= 6.2) {
            $lines[] = "I'd actually use this one-handed on a commute, which is rarer than brands admit.";
        }
        if ($lines === []) {
            $lines[] = "Living with it, I care about whether it stays out of the way — battery, heat, and a screen that doesn't fight you.";
        }
        return $lines;
    }

    /**
     * @param array<string, mixed> $features
     * @return list<string>
     */
    private static function skipLines(string $category, string $tier, array $features): array
    {
        $grams = (float) ($features['weightGrams'] ?? 0);
        $inches = (float) ($features['displayInches'] ?? 0);
        if ($category === 'watch') {
            return [
                "Skip it if you want a fashion object more than a tool — or if you refuse to charge anything overnight.",
                "I'd skip this if I only wanted notifications and a cheap band would do.",
            ];
        }
        if ($tier === 'flagship') {
            $size = ($grams >= 220 || $inches >= 6.7)
                ? "I'd skip it if I wanted something light, small, or 'just a phone'."
                : "I'd skip it if a mid-ranger already does your day — this is for people who will use the extra.";
            return [
                $size,
                "Don't buy this to win an argument about specs. Buy it if you'll actually use the camera, the screen, and the speed.",
            ];
        }
        if ($tier === 'budget') {
            return [
                "Skip it if you game hard or shoot in low light for a living — you'll feel the ceiling.",
                "I'd look elsewhere if you need this to feel expensive in the hand; the money went into the useful bits.",
            ];
        }
        return [
            "I'd skip it if you need the last word in cameras or gaming — that's still the flagship's job.",
            "If you already love your current phone, this is an upgrade for comfort, not a personality transplant.",
        ];
    }

    /**
     * @param array<string, mixed> $features
     * @return list<string>
     */
    private static function strengths(string $category, string $tier, array $features, string $seed): array
    {
        $out = [];
        $chip = (int) ($features['chipsetScore'] ?? 0);
        $hz = (float) ($features['refreshHz'] ?? 0);
        $mah = (float) ($features['batteryMah'] ?? 0);
        $charge = (float) ($features['chargeWatts'] ?? 0);
        $mp = (float) ($features['mainCameraMp'] ?? 0);

        if ($chip >= 88) {
            $out[] = self::pick([
                "It doesn't flinch when I jump between camera, maps, and a game — that's the flagship tell.",
                'Apps stay in memory. I stop reopening things, which is how a phone should feel.',
                'Heavy days — camera roll, Chrome tabs, a game — still feel composed rather than sweaty.',
            ], $seed . '|perf');
        } elseif ($chip >= 70) {
            $out[] = 'Day-to-day speed is sorted. I would not think about the processor unless I went looking for it.';
        } elseif ($chip >= 50) {
            $out[] = 'For mail, maps, and social it stays civil. I would not buy it to flex in a benchmark screenshot.';
        }

        if (!empty($features['isOled']) && $hz >= 120) {
            $out[] = self::pick([
                'Scrolling and games feel expensive in a way you notice after you go back to 60Hz.',
                'The screen is the first thing I would miss on a cheaper phone — motion and contrast, not a spec row.',
            ], $seed . '|scr');
        } elseif (!empty($features['isOled'])) {
            $out[] = 'OLED contrast makes night scrolling kinder. Once you have it, IPS looks washed.';
        }

        if (!empty($features['hasPeriscope'])) {
            $out[] = 'Real optical reach, not a digital crop pretending to be a zoom lens. That changes what I bother photographing.';
        } elseif (!empty($features['hasTelephoto'])) {
            $out[] = 'A proper telephoto means portraits and distant details without walking into traffic.';
        } elseif ($mp >= 50 && !empty($features['hasOis'])) {
            $out[] = 'The main camera is the one I would trust in mixed light — stabilized, not just megapixel theatre.';
        } elseif ($mp >= 48) {
            $out[] = 'Photos for the group chat are easy. I would not pretend it replaces a flagship in a dark restaurant.';
        }

        if ($mah >= 5500 && $category === 'phone') {
            $out[] = 'I would unplug it in the morning and stop thinking about percent until evening. That is the whole review for battery.';
        } elseif ($mah >= 8000 && $category === 'tablet') {
            $out[] = 'A tablet that lasts a long flight is one I would actually pack. This looks like that kind.';
        } elseif ($charge >= 80) {
            $out[] = 'A short plug-in at lunch resets the day. Fast charging is the habit that saves a merely okay battery.';
        }

        if (!empty($features['waterResistant'])) {
            $out[] = 'Rain, a wet counter, a clumsy sink — I would not panic. That peace of mind is worth more than the IP badge.';
        }
        if (!empty($features['stylusSupport']) && $category !== 'watch') {
            $out[] = 'The stylus is why I would pick this over a sibling: notes, markup, the odd sketch, without a separate gadget.';
        }
        if (!empty($features['premiumBuild'])) {
            $out[] = 'It feels like money in the hand. Cheap plastic disappears after a week; this would not.';
        }
        if (!empty($features['hasJack'])) {
            $out[] = 'A headphone jack in this decade is a small kindness. Wired ears still work on a plane.';
        }
        if (!empty($features['cardSlot'])) {
            $out[] = 'Expandable storage means I stop rationing photos. That is a real lifestyle feature, not a footnote.';
        }
        if ($category === 'watch' && !empty($features['hasGps'])) {
            $out[] = 'Leaving the phone behind on a run is the test. GPS on the watch is what makes that honest.';
        }

        if ($out === []) {
            $out[] = 'It does the unglamorous stuff — calls, maps, battery — without making a speech about it.';
        }
        return array_values(array_unique($out));
    }

    /**
     * @param array<string, mixed> $features
     * @return list<string>
     */
    private static function tradeoffs(string $category, string $tier, array $features, string $seed): array
    {
        $out = [];
        $hz = (float) ($features['refreshHz'] ?? 0);
        $mah = (float) ($features['batteryMah'] ?? 0);
        $charge = (float) ($features['chargeWatts'] ?? 0);
        $grams = (float) ($features['weightGrams'] ?? 0);
        $inches = (float) ($features['displayInches'] ?? 0);
        $chip = (int) ($features['chipsetScore'] ?? 0);

        if ($category === 'phone' && ($grams >= 225 || $inches >= 6.7)) {
            $out[] = self::pick([
                'It is a lot of phone. My jeans and my left thumb both notice by afternoon.',
                'I would not call this pocket-friendly. It is a two-hand tool that happens to make calls.',
            ], $seed . '|size');
        } elseif ($category === 'phone' && $inches > 0 && $inches <= 6.1) {
            $out[] = 'The smaller screen is nicer to hold and worse for movies. That is the deal.';
        }

        if ($tier === 'flagship') {
            $out[] = self::pick([
                'You are paying for the badge as much as the silicon. A mid-ranger will feel fast enough for most weeks.',
                'Flagship money only makes sense if you will use the camera, the screen, and the extra years of software.',
            ], $seed . '|price');
        }
        if ($category !== 'watch' && empty($features['isOled']) && ($features['displayPanel'] ?? '') === 'LCD') {
            $out[] = 'The LCD is fine in daylight and a bit lifeless at night. I would miss OLED more than I expected.';
        }
        if ($hz === 60.0 && $category === 'phone') {
            $out[] = '60Hz is the tell. After a smoother phone, this scrolling feels like it is thinking about it.';
        }
        if ($charge > 0 && $charge <= 25 && $category === 'phone') {
            $out[] = 'Charging is the chore. I would plan around a plug instead of grabbing ten minutes and leaving.';
        }
        if ($category === 'phone' && $mah > 0 && $mah < 4200) {
            $out[] = 'Battery is the compromise. Heavy camera or maps days would send me hunting for a brick.';
        }
        if ($category === 'phone' && empty($features['waterResistant']) && empty($features['ipRating'])) {
            $out[] = 'I would keep it away from the sink. No official water rating means I treat rain as a maybe.';
        }
        if ($category === 'phone' && empty($features['hasNfc'])) {
            $out[] = 'No tap-to-pay is the modern deal-breaker. I would miss it the first time I leave my wallet.';
        }
        if ($chip > 0 && $chip < 50) {
            $out[] = 'It will get through WhatsApp and YouTube. It will not enjoy a busy game or a dozen camera filters.';
        }
        if ($category === 'watch' && $mah > 0 && $mah < 300) {
            $out[] = 'I would charge this like a phone, which is the opposite of why I wear a watch.';
        }
        if ($features['priceUsd'] === null && $out === []) {
            $out[] = 'Street price is the wildcard. I would check a local quote before calling it a bargain or a splurge.';
        }

        if ($out === []) {
            $out[] = self::pick([
                'Nothing here is a scandal. The question is whether you already own something close enough.',
                'The honest tradeoff is boredom: it will not reinvent your habits, it will just do them quietly.',
                'I would not expect magic. I would expect a competent week, which is rarer than launches admit.',
            ], $seed . '|soft');
        }
        return array_values(array_unique($out));
    }

    /**
     * @param array<string, mixed> $features
     * @return list<string>
     */
    private static function bestFor(string $category, array $features): array
    {
        $tags = [];
        if ($category === 'watch') {
            if (!empty($features['hasGps'])) {
                $tags[] = 'Fitness tracking';
            }
            if (($features['batteryMah'] ?? 0) >= 450) {
                $tags[] = 'Battery life';
            }
            $tags[] = 'Health sensors';
        } else {
            if (($features['chipsetScore'] ?? 0) >= 85 && ($features['refreshHz'] ?? 0) >= 120) {
                $tags[] = 'Gaming';
            }
            if (($features['mainCameraMp'] ?? 0) >= 50 && (!empty($features['hasTelephoto']) || !empty($features['hasOis']))) {
                $tags[] = 'Photography';
            }
            if (($features['batteryMah'] ?? 0) >= ($category === 'tablet' ? 8000 : 5500)) {
                $tags[] = 'Battery life';
            }
            if (($features['priceUsd'] ?? 9999) < 400) {
                $tags[] = 'Value';
            }
            if ($category === 'phone' && ($features['displayInches'] ?? 7) <= 6.2) {
                $tags[] = 'One-hand use';
            }
            if ($category === 'tablet' && !empty($features['stylusSupport'])) {
                $tags[] = 'Creative work';
            }
            if (($features['maxVideo'] ?? '') === '8K' || (($features['maxVideo'] ?? '') === '4K' && !empty($features['hasOis']))) {
                $tags[] = 'Video';
            }
        }
        if ($tags === []) {
            $tags[] = 'Everyday use';
        }
        return array_slice($tags, 0, 3);
    }

    /** @param array<string, mixed> $features */
    private static function tier(array $features, string $name): string
    {
        $score = (int) ($features['chipsetScore'] ?? 0);
        $hay = strtolower($name . ' ' . (string) ($features['chipset'] ?? ''));
        if ($score >= 88 || preg_match('/\b(ultra|pro max|fold|find x|xperia 1)\b/', $hay)) {
            return 'flagship';
        }
        if ($score >= 72) {
            return 'upper';
        }
        if ($score >= 50) {
            return 'mid';
        }
        return 'budget';
    }

    private static function shortName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || strcasecmp($name, 'This device') === 0) {
            return 'this one';
        }
        return $name;
    }

    /** @param list<string> $options */
    private static function pick(array $options, string $seed): string
    {
        if ($options === []) {
            return '';
        }
        return $options[abs(crc32($seed)) % count($options)];
    }

    /** @param array<string, mixed> $device */
    private static function cachePath(array $device): string
    {
        $id = strtolower(trim((string) ($device['id'] ?? $device['slug'] ?? $device['sourceSlug'] ?? 'unknown')));
        $id = preg_replace('/[^a-z0-9_-]+/', '-', $id) ?: 'unknown';
        return dirname(__DIR__, 2) . '/data/cache/device-reviews/' . $id . '.json';
    }

    /**
     * @param array<string, mixed> $device
     * @return array{whoFor:string,strengths:list<string>,tradeoffs:list<string>,bestFor:list<string>,source:string}|null
     */
    private static function readCache(array $device): ?array
    {
        $path = self::cachePath($device);
        if (!is_file($path)) {
            return null;
        }
        $ttl = (int) \app_config('env.review_cache_ttl', 2592000);
        if ($ttl < 3600) {
            $ttl = 2592000;
        }
        if (filemtime($path) !== false && (time() - (int) filemtime($path)) > $ttl) {
            return null;
        }
        $decoded = json_decode((string) @file_get_contents($path), true);
        if (!is_array($decoded) || trim((string) ($decoded['whoFor'] ?? '')) === '') {
            return null;
        }
        $strengths = self::stringList($decoded['strengths'] ?? []);
        $tradeoffs = self::stringList($decoded['tradeoffs'] ?? []);
        if ($strengths === [] || $tradeoffs === []) {
            return null;
        }
        return [
            'whoFor' => trim((string) $decoded['whoFor']),
            'strengths' => $strengths,
            'tradeoffs' => $tradeoffs,
            'bestFor' => self::stringList($decoded['bestFor'] ?? []),
            'source' => (string) ($decoded['source'] ?? 'gemini'),
        ];
    }

    /**
     * @param array<string, mixed> $device
     * @param array{whoFor:string,strengths:list<string>,tradeoffs:list<string>,bestFor:list<string>,source:string} $copy
     */
    private static function writeCache(array $device, array $copy): void
    {
        $path = self::cachePath($device);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($path, json_encode($copy, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}
