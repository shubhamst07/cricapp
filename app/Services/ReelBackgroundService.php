<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReelBackgroundService
{
    private const STRICT_PROMPT_RULES = 'vertical 9:16 portrait composition, dark clean center space for typography overlay, cinematic sports photography, ultra detailed, no text, no letters, no numbers, no logos, no watermarks';

    private const CAMERA_ANGLES = [
        'extreme low-angle worm-eye perspective',
        'dramatic ultra-wide vertical aerial shot',
        'cinematic telephoto shallow depth-of-field close-up',
        'dynamic dutch-angle action framing',
        'over-the-shoulder stadium silhouette view',
        'ground-level pitch-side macro perspective',
        'high-stand panoramic vertical framing',
        'symmetrical tunnel-to-pitch leading-line shot',
        'slow-motion mid-air freeze-frame perspective',
        'sweeping crane-shot vertical angle',
        'dramatic backlit silhouette wide angle',
        'intimate dugout-level telephoto framing',
    ];

    private const LIGHTING_MOODS = [
        'electric emerald and cool indigo stadium floodlights',
        'fiery crimson and warm amber twilight rim lighting',
        'golden hour haze with deep midnight shadows',
        'moody rain-mist cyan and silver moonlight',
        'high-contrast noir spotlighting with volumetric fog',
        'deep navy nocturnal glow with vibrant neon turf highlights',
        'stormy cobalt dusk with dramatic backlight flare',
        'rich emerald and burnished gold championship glow',
        'vivid sunset magenta and deep slate stadium shadows',
        'icy blue stadium beam spotlights through crisp night air',
        'warm bronze floodlight glow with dark atmospheric vignette',
        'intense sapphire and amber matchday night contrast',
    ];

    private const ATMOSPHERIC_DETAILS = [
        'floating stadium mist and soft bokeh flares',
        'flying grass and chalk dust particles in spotlight beams',
        'subtle evening drizzle catching bright arena floodlights',
        'volumetric light rays cutting across emerald outfield turf',
        'crisp night sky rim light and distant crowd bokeh',
        'golden stadium sparks and deep atmospheric vignette',
        'dramatic lens flare over dark foreground silhouettes',
        'swirling stadium haze over manicured cricket turf',
    ];

    /**
     * Cricket keyword-to-visual scene buckets. Each bucket provides multiple distinct
     * visual descriptions so repeated or similar slides never get identical imagery.
     */
    private const KEYWORD_SCENES = [
        [
            'keywords' => ['six', 'sixer', 'lofted', 'powerplay', 'assault', 'boundary', 'smash', 'hitter', 'bat', 'batting', 'batter', 'century', 'fifty', 'run chase', 'chase', 'finisher', 'explosive', 'strike'],
            'scenes' => [
                'cricket batter silhouette swinging through a powerful lofted six under blazing night floodlights as the ball arcs into dark sky',
                'dramatic close-up of a wooden cricket bat meeting a glowing red leather ball with flying chalk dust in dark stadium air',
                'aerial view of a glowing cricket ball soaring high over an illuminated boundary rope into packed night stands',
            ],
        ],
        [
            'keywords' => ['yorker', 'death over', 'bouncer', 'seam', 'fast bowl', 'pacer', 'pace', 'hard length', 'stump', 'bowled', 'wicket', 'hat-trick', 'spell', 'speed', 'bowling', 'bowler'],
            'scenes' => [
                'glowing red cricket ball streaking at high speed toward illuminated LED stumps in misty night air',
                'fast bowler silhouette charging through dramatic stadium floodlight haze on a dark cricket pitch',
                'shattering wooden cricket stumps and flying bails frozen in dramatic night spotlight with dark clean center sky',
            ],
        ],
        [
            'keywords' => ['spin', 'spinner', 'googly', 'turn', 'pitch', 'turf', 'cracks', 'dry', 'surface', 'wicketkeeper', 'lbw', 'edge'],
            'scenes' => [
                'macro shot of a spinning seam cricket ball kicking up fine dry pitch dust under dramatic night spotlights',
                'moody close-up of a manicured green-and-dry cricket pitch strip stretching toward distant glowing floodlights',
                'gloved wicketkeeper crouching low behind illuminated stumps in misty twilight stadium light',
            ],
        ],
        [
            'keywords' => ['captain', 'captaincy', 'tactic', 'tactical', 'strategy', 'field', 'trap', 'matchup', 'coach', 'selection', 'dropped', 'squad', 'lineup', 'verdict', 'debate'],
            'scenes' => [
                'moody tactical overhead view of a glowing emerald cricket oval at night with dramatic floodlight shadows',
                'silhouette of a cricket captain standing alone at center pitch looking up at towering stadium floodlights',
                'dramatic evening view of an empty cricket dressing room tunnel opening onto bright green floodlit turf',
            ],
        ],
        [
            'keywords' => ['auction', 'purse', 'crore', 'bid', 'trade', 'retained', 'signing', 'franchise', 'ipl', 'pbks', 'csk', 'mi', 'rcb', 'lsg', 'gt', 'kkr', 'srh', 'rr', 'dc'],
            'scenes' => [
                'glamorous T20 night cricket stadium illuminated by towering golden floodlights and deep midnight sky',
                'luxury championship cricket trophy silhouette gleaming under dramatic dark emerald and gold spotlights',
                'electric franchise cricket arena with glowing boundary ring and misty dark center sky',
            ],
        ],
        [
            'keywords' => ['crowd', 'fans', 'atmosphere', 'roar', 'stadium', 'venue', 'final', 'trophy', 'championship', 'world cup', 'thriller', 'victory', 'win', 'celebration'],
            'scenes' => [
                'massive packed cricket stadium at night with roaring crowd silhouettes and dramatic volumetric light beams',
                'glittering championship confetti drifting across dark stadium floodlights above a glowing cricket ground',
                'panoramic night cricket arena glowing under twin banks of floodlights with dark clean center atmosphere',
            ],
        ],
        [
            'keywords' => ['pressure', 'mindset', 'calm', 'psychology', 'comeback', 'injury', 'fitness', 'secret', 'mistake'],
            'scenes' => [
                'lone cricketer silhouette walking out of a dark stadium tunnel toward intense bright pitch floodlights',
                'cinematic silhouette of a batter adjusting gloves under moody twilight stadium haze',
                'dramatic close-up of a weathered leather cricket ball resting on dark dewy turf under a single spotlight',
            ],
        ],
        [
            'keywords' => ['live', 'score', 'scorecard', 'commentary', 'cricapp', 'story', 'guide', 'follow', 'update', 'news', 'report'],
            'scenes' => [
                'iconic international cricket stadium under starry deep night sky with glowing floodlight towers and dark center horizon',
                'sleek twilight silhouette of cricket stumps and pitch crease against glowing emerald outfield',
                'cinematic vertical view of an illuminated night cricket stadium framed by moody atmospheric clouds',
            ],
        ],
    ];

    /**
     * Generate unique, non-repeating 9:16 Pollinations background URLs for a list of slides.
     *
     * @param  array<int, array<string, mixed>>  $slides
     * @param  array<int, int>  $excludeSeeds
     * @param  array<int, string>  $excludeMoods
     * @param  array<int, string>  $excludeAngles
     * @return array<int, array<string, mixed>>
     */
    public function generateForSlides(
        array $slides,
        array $excludeSeeds = [],
        array $excludeMoods = [],
        array $excludeAngles = [],
        string $aspectRatio = '9:16'
    ): array {
        $aspect = $aspectRatio === '16:9' ? '16:9' : '9:16';
        $normalizedSlides = array_values($slides);
        $usedSeeds = [];
        foreach ($excludeSeeds as $seed) {
            $intSeed = (int) $seed;
            if ($intSeed > 0) {
                $usedSeeds[$intSeed] = true;
            }
        }

        $usedMoods = array_values(array_unique(array_filter(array_map(
            static fn ($m) => strtolower(trim((string) $m)),
            $excludeMoods
        ))));
        $usedAngles = array_values(array_unique(array_filter(array_map(
            static fn ($a) => strtolower(trim((string) $a)),
            $excludeAngles
        ))));

        // Reset exclusion pools if prior clicks already exhausted every mood/angle
        if (count($usedMoods) >= count(self::LIGHTING_MOODS)) {
            $usedMoods = array_slice($usedMoods, -3);
        }
        if (count($usedAngles) >= count(self::CAMERA_ANGLES)) {
            $usedAngles = array_slice($usedAngles, -3);
        }

        $geminiResults = [];
        $apiKey = $this->resolveGeminiApiKey();
        if ($apiKey !== '' && !empty($normalizedSlides)) {
            $geminiResults = $this->requestGeminiPrompts($normalizedSlides, $apiKey, $usedMoods, $usedAngles, $aspect);
        }

        $output = [];
        $usedScenes = [];

        foreach ($normalizedSlides as $index => $slide) {
            $geminiItem = $geminiResults[$index] ?? null;

            if (is_array($geminiItem) && !empty($geminiItem['prompt'])) {
                $mood = trim((string) ($geminiItem['mood'] ?? ''));
                $angle = trim((string) ($geminiItem['angle'] ?? ''));
                $moodKey = strtolower($mood);
                $angleKey = strtolower($angle);

                // Enforce non-repeating mood/angle within batch
                if ($mood === '' || in_array($moodKey, $usedMoods, true)) {
                    $mood = $this->pickUniqueFromPool(self::LIGHTING_MOODS, $usedMoods);
                    $moodKey = strtolower($mood);
                }
                if ($angle === '' || in_array($angleKey, $usedAngles, true)) {
                    $angle = $this->pickUniqueFromPool(self::CAMERA_ANGLES, $usedAngles);
                    $angleKey = strtolower($angle);
                }

                $usedMoods[] = $moodKey;
                $usedAngles[] = $angleKey;

                $prompt = $this->enforceStrictPromptRules((string) $geminiItem['prompt'], $aspect);
                $seed = $this->nextUniqueSeed($usedSeeds);

                $output[] = [
                    'index' => $index,
                    'prompt' => $prompt,
                    'seed' => $seed,
                    'image_url' => $this->buildPollinationsUrl($prompt, $seed, $aspect),
                    'used_gemini' => true,
                    'mood' => $mood,
                    'angle' => $angle,
                ];
                continue;
            }

            $fallback = $this->buildFallbackSlide($slide, $index, $usedSeeds, $usedMoods, $usedAngles, $usedScenes, $aspect);
            $output[] = $fallback;
        }

        return $output;
    }

    private function resolveGeminiApiKey(): string
    {
        $envKey = env('GEMINI_API_KEY');
        if (is_string($envKey) && trim($envKey) !== '') {
            return trim($envKey);
        }

        return trim((string) config('services.gemini.api_key', ''));
    }

    /**
     * Call Gemini REST API once for the slide batch and return indexed visual prompts.
     *
     * @param  array<int, array<string, mixed>>  $slides
     * @param  array<int, string>  $excludeMoods
     * @param  array<int, string>  $excludeAngles
     * @return array<int, array<string, string>>
     */
    private function requestGeminiPrompts(
        array $slides,
        string $apiKey,
        array $excludeMoods = [],
        array $excludeAngles = [],
        string $aspectRatio = '9:16'
    ): array {
        $model = trim((string) config('services.gemini.model', 'gemini-2.0-flash')) ?: 'gemini-2.0-flash';
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);

        $slidePayload = [];
        foreach ($slides as $idx => $s) {
            $slidePayload[] = [
                'index' => $idx,
                'headline' => trim((string) ($s['headline'] ?? '')),
                'subtext' => trim((string) ($s['subtext'] ?? '')),
                'voiceover' => trim((string) ($s['voiceover'] ?? $s['narration'] ?? '')),
            ];
        }

        $avoidNote = '';
        if (!empty($excludeMoods) || !empty($excludeAngles)) {
            $avoidNote = ' Avoid repeating these recent moods/angles: ' . implode(', ', array_slice(array_merge($excludeMoods, $excludeAngles), 0, 8)) . '.';
        }

        $formatDesc = $aspectRatio === '16:9' ? '16:9 widescreen landscape' : '9:16 vertical portrait';
        $instruction = "You are a cricket broadcast art director creating {$formatDesc} background image prompts for cricket videos.\n"
            . "Given the JSON list of slides below, generate ONE concise, vivid, unique visual prompt (18-32 words) for EACH slide.\n"
            . "Rules:\n"
            . "1. Tailor each scene visually to that slide's headline, subtext, and voiceover (e.g., dramatic stadium floodlights, batter hitting a six, glowing cricket ball in night sky, stumps in mist, bowler steaming in, stadium crowd, pitch turf).\n"
            . "2. Every slide in the batch MUST have a completely distinct subject, camera angle, and lighting mood — never repeat scenes, angles, or moods across slides.{$avoidNote}\n"
            . "3. Every prompt MUST strictly enforce: {$formatDesc} composition, dark clean center space for typography overlay, no text, no letters, no logos, no watermarks.\n"
            . "4. Return ONLY a JSON array of objects, one per slide in order, with exact keys: index (integer), angle (short string), mood (short string), prompt (string).\n\n"
            . 'Slides JSON: ' . json_encode($slidePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $response = Http::connectTimeout(4)
                ->timeout(12)
                ->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $instruction],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.9,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if (!$response->ok()) {
                return [];
            }

            $rawText = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            $rawText = trim($rawText);
            if ($rawText === '') {
                return [];
            }

            // Strip optional markdown code fences if Gemini wraps JSON
            $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/is', '', $rawText) ?? $rawText;
            $decoded = json_decode(trim($rawText), true);
            if (!is_array($decoded)) {
                return [];
            }

            $mapped = [];
            foreach ($decoded as $pos => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $idx = isset($item['index']) && is_numeric($item['index']) ? (int) $item['index'] : (int) $pos;
                $prompt = trim((string) ($item['prompt'] ?? ''));
                if ($prompt !== '') {
                    $mapped[$idx] = [
                        'prompt' => $prompt,
                        'angle' => trim((string) ($item['angle'] ?? '')),
                        'mood' => trim((string) ($item['mood'] ?? '')),
                    ];
                }
            }

            return $mapped;
        } catch (\Throwable $e) {
            Log::warning('ReelBackgroundService Gemini call failed, falling back to keyword generator: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Build a smart keyword-based fallback prompt with guaranteed unique angle, mood, and seed.
     *
     * @param  array<string, mixed>  $slide
     * @param  array<int, bool>  $usedSeeds
     * @param  array<int, string>  $usedMoods
     * @param  array<int, string>  $usedAngles
     * @param  array<int, string>  $usedScenes
     * @return array<string, mixed>
     */
    private function buildFallbackSlide(
        array $slide,
        int $index,
        array &$usedSeeds,
        array &$usedMoods,
        array &$usedAngles,
        array &$usedScenes,
        string $aspectRatio = '9:16'
    ): array {
        $headline = trim((string) ($slide['headline'] ?? ''));
        $subtext = trim((string) ($slide['subtext'] ?? ''));
        $voiceover = trim((string) ($slide['voiceover'] ?? $slide['narration'] ?? ''));

        $combined = mb_strtolower(trim($headline . ' ' . $subtext . ' ' . $voiceover), 'UTF-8');

        $scene = $this->pickSceneFromKeywords($combined, $usedScenes, $index);
        $usedScenes[] = $scene;

        $angle = $this->pickUniqueFromPool(self::CAMERA_ANGLES, $usedAngles);
        $usedAngles[] = strtolower($angle);

        $mood = $this->pickUniqueFromPool(self::LIGHTING_MOODS, $usedMoods);
        $usedMoods[] = strtolower($mood);

        $atmosphere = self::ATMOSPHERIC_DETAILS[random_int(0, count(self::ATMOSPHERIC_DETAILS) - 1)];

        $visualKeywords = $this->extractSafeVisualModifiers($combined);
        $modifierChunk = !empty($visualKeywords) ? ', ' . implode(', ', $visualKeywords) : '';

        $rawPrompt = "{$scene}{$modifierChunk}, {$angle}, {$mood}, {$atmosphere}";
        $prompt = $this->enforceStrictPromptRules($rawPrompt, $aspectRatio);
        $seed = $this->nextUniqueSeed($usedSeeds);

        return [
            'index' => $index,
            'prompt' => $prompt,
            'seed' => $seed,
            'image_url' => $this->buildPollinationsUrl($prompt, $seed, $aspectRatio),
            'used_gemini' => false,
            'mood' => $mood,
            'angle' => $angle,
        ];
    }

    /**
     * Score cricket visual scene buckets against slide keywords and pick an unused scene.
     *
     * @param  array<int, string>  $usedScenes
     */
    private function pickSceneFromKeywords(string $text, array $usedScenes, int $slideIndex): string
    {
        $scored = [];
        foreach (self::KEYWORD_SCENES as $bucketIdx => $bucket) {
            $score = 0;
            foreach ($bucket['keywords'] as $kw) {
                if ($kw !== '' && str_contains($text, $kw)) {
                    $score += mb_strlen($kw, 'UTF-8') >= 6 ? 3 : 2;
                }
            }
            $scored[] = [
                'score' => $score,
                'bucketIdx' => $bucketIdx,
                'scenes' => $bucket['scenes'],
            ];
        }

        // Sort highest keyword match first; break ties randomly for freshness across refreshes
        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] === $b['score']) {
                return random_int(-1, 1);
            }
            return $b['score'] <=> $a['score'];
        });

        // Pick from top-matching buckets first while avoiding duplicate scenes within the batch
        foreach ($scored as $entry) {
            $candidates = $entry['scenes'];
            shuffle($candidates);
            foreach ($candidates as $candidate) {
                if (!in_array($candidate, $usedScenes, true)) {
                    return $candidate;
                }
            }
        }

        $fallbackBucket = self::KEYWORD_SCENES[$slideIndex % count(self::KEYWORD_SCENES)];
        $scenes = $fallbackBucket['scenes'];
        return $scenes[random_int(0, count($scenes) - 1)];
    }

    /**
     * Map meaningful domain terms in slide text into safe, non-textual visual descriptors
     * so prompts stay tailored without triggering rendered words in the image.
     *
     * @return array<int, string>
     */
    private function extractSafeVisualModifiers(string $text): array
    {
        $motifMap = [
            'india' => 'vibrant blue cricket jersey energy',
            'mumbai' => 'electric coastal night stadium atmosphere',
            'chennai' => 'golden yellow stadium crowd glow',
            'bengaluru' => 'fiery crimson and black night arena',
            'kolkata' => 'royal purple and gold stadium lighting',
            'goa' => 'coastal twilight stadium skyline',
            'night' => 'deep midnight stadium sky',
            'rain' => 'glistening wet outfield turf reflections',
            'heat' => 'shimmering warm floodlight haze',
            'powerplay' => 'aggressive forward-leaning batting energy',
            'death' => 'intense final-over stadium tension',
            'trophy' => 'gleaming championship silver and gold accents',
            'record' => 'historic iconic floodlit pavilion backdrop',
            'captain' => 'commanding silhouette at pitch center',
        ];

        $picked = [];
        foreach ($motifMap as $token => $visual) {
            if (str_contains($text, $token)) {
                $picked[] = $visual;
            }
            if (count($picked) >= 2) {
                break;
            }
        }

        return $picked;
    }

    /**
     * Pick a random item from $pool that has not been used yet; resets only if entire pool exhausted.
     *
     * @param  array<int, string>  $pool
     * @param  array<int, string>  $usedLower
     */
    private function pickUniqueFromPool(array $pool, array $usedLower): string
    {
        $available = array_values(array_filter(
            $pool,
            static fn (string $item) => !in_array(strtolower($item), $usedLower, true)
        ));

        if (empty($available)) {
            $available = $pool;
        }

        return $available[random_int(0, count($available) - 1)];
    }

    /**
     * @param  array<int, bool>  $usedSeeds
     */
    private function nextUniqueSeed(array &$usedSeeds): int
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $candidate = random_int(100000, 999999999);
            if (!isset($usedSeeds[$candidate])) {
                $usedSeeds[$candidate] = true;
                return $candidate;
            }
        }

        $fallback = (int) (hrtime(true) % 900000000) + 100000;
        while (isset($usedSeeds[$fallback])) {
            $fallback++;
        }
        $usedSeeds[$fallback] = true;
        return $fallback;
    }

    private function enforceStrictPromptRules(string $prompt, string $aspectRatio = '9:16'): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', str_replace(['"', "'", "\n", "\r"], ' ', $prompt)) ?? $prompt, " \t\n\r\0\x0B.,;");
        $lower = strtolower($clean);
        $isWide = $aspectRatio === '16:9';

        $checks = [
            $isWide ? '16:9' : '9:16' => $isWide ? 'horizontal 16:9 widescreen composition' : 'vertical 9:16 portrait composition',
            'typography' => 'dark clean center space for typography overlay',
            'no text' => 'no text',
            'no letter' => 'no letters',
            'no logo' => 'no logos',
            'no watermark' => 'no watermarks',
        ];

        $missing = [];
        foreach ($checks as $needle => $addition) {
            if (!str_contains($lower, $needle)) {
                $missing[] = $addition;
            }
        }

        if (empty($missing)) {
            return $clean;
        }

        return $clean . ', ' . implode(', ', $missing);
    }

    private function buildPollinationsUrl(string $prompt, int $seed, string $aspectRatio = '9:16'): string
    {
        $dims = $aspectRatio === '16:9' ? 'width=1920&height=1080' : 'width=1080&height=1920';
        return 'https://image.pollinations.ai/prompt/'
            . rawurlencode($prompt)
            . '?' . $dims . '&nologo=true&seed='
            . $seed;
    }

    /**
     * Render a unique 9:16 (720x1280) cricket JPEG when Pollinations is rate-limited (HTTP 402) or unreachable.
     * Uses keyword-matched real Wikimedia cricket photography + seed-varied portrait crop + mood color-grading,
     * falling back to procedural GD stadium broadcast art if offline.
     */
    public function renderDynamicCricketFallbackImage(string $targetUrl): ?string
    {
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }

        $parsed = parse_url($targetUrl);
        $path = (string) ($parsed['path'] ?? '');
        $prompt = '';
        if (str_contains($path, '/prompt/')) {
            $prompt = rawurldecode((string) substr($path, strpos($path, '/prompt/') + 8));
        }
        parse_str((string) ($parsed['query'] ?? ''), $query);
        $seed = isset($query['seed']) && is_numeric($query['seed'])
            ? abs((int) $query['seed'])
            : abs(crc32($targetUrl));

        $lower = strtolower($prompt);
        $sourceUrls = $this->pickCategorizedWikimediaSources($lower);
        $chosenIndex = ($seed + abs(crc32($prompt))) % count($sourceUrls);

        $srcImage = null;
        $attempts = min(3, count($sourceUrls));
        for ($a = 0; $a < $attempts; $a++) {
            $candidateUrl = $sourceUrls[($chosenIndex + $a) % count($sourceUrls)];
            $srcImage = $this->loadCachedCricketSourceImage($candidateUrl);
            if ($srcImage !== null) {
                break;
            }
        }

        $reqW = isset($query['width']) && is_numeric($query['width']) ? (int) $query['width'] : 1080;
        $reqH = isset($query['height']) && is_numeric($query['height']) ? (int) $query['height'] : 1920;
        $isWide = $reqW > $reqH || str_contains($lower, '16:9');
        $targetW = $isWide ? 1280 : 720;
        $targetH = $isWide ? 720 : 1280;
        $canvas = imagecreatetruecolor($targetW, $targetH);
        if (!$canvas) {
            return null;
        }

        $palette = $this->pickMoodPalette($lower, $seed);

        if ($srcImage !== null) {
            $srcW = imagesx($srcImage);
            $srcH = imagesy($srcImage);
            $targetRatio = $targetW / $targetH; // 0.5625
            $cropH = $srcH;
            $cropW = max(1, (int) round($cropH * $targetRatio));
            if ($cropW > $srcW) {
                $cropW = $srcW;
                $cropH = max(1, (int) round($cropW / $targetRatio));
            }

            // Vary horizontal/vertical framing based on seed so every slide looks distinct
            $maxOffsetX = max(0, $srcW - $cropW);
            $maxOffsetY = max(0, $srcH - $cropH);
            $cropX = $maxOffsetX > 0 ? (($seed % 5) * (int) floor($maxOffsetX / 4)) : 0;
            $cropY = $maxOffsetY > 0 ? (($seed % 3) * (int) floor($maxOffsetY / 2)) : 0;

            imagecopyresampled($canvas, $srcImage, 0, 0, $cropX, $cropY, $targetW, $targetH, $cropW, $cropH);
            imagedestroy($srcImage);

            // Subtle mood tint & slight dark grading so white typography stays legible
            if (function_exists('imagefilter')) {
                @imagefilter($canvas, IMG_FILTER_BRIGHTNESS, -18);
                @imagefilter($canvas, IMG_FILTER_CONTRAST, -6);
                @imagefilter($canvas, IMG_FILTER_COLORIZE, $palette['tint'][0], $palette['tint'][1], $palette['tint'][2], 108);
            }
        } else {
            // Pure GD procedural cricket night stadium fallback (offline-safe)
            $this->drawProceduralCricketStadium($canvas, $targetW, $targetH, $palette, $seed);
        }

        // Smooth 1px-per-row vertical vignette (no stepped bands or horizontal stripes)
        imagealphablending($canvas, true);
        for ($y = 0; $y < $targetH; $y++) {
            $ratio = $y / $targetH;
            if ($ratio < 0.22) {
                // Soft top darken for status bar & CRICAPP.IN pill
                $t = 1.0 - ($ratio / 0.22);
                $alpha = (int) round(127 - $t * 42); // 85 at top -> 127 at 22%
                $col = imagecolorallocatealpha($canvas, 4, 9, 20, max(0, min(127, $alpha)));
                imageline($canvas, 0, $y, $targetW - 1, $y, $col);
            } elseif ($ratio > 0.38) {
                // Smooth dark gradient from 38% to bottom for clean center/bottom typography
                $t = ($ratio - 0.38) / 0.62;
                $alpha = (int) round(127 - pow($t, 1.15) * 108); // 127 -> 19
                $col = imagecolorallocatealpha($canvas, 4, 9, 20, max(0, min(127, $alpha)));
                imageline($canvas, 0, $y, $targetW - 1, $y, $col);
            }
        }

        ob_start();
        imagejpeg($canvas, null, 90);
        $jpegBytes = ob_get_clean();
        imagedestroy($canvas);

        return is_string($jpegBytes) && $jpegBytes !== '' ? $jpegBytes : null;
    }

    /**
     * Curated atmospheric cricket stadium, pitch, ball & wide match photography (no portrait headshots).
     *
     * @return array<int, string>
     */
    private function pickCategorizedWikimediaSources(string $lowerPrompt): array
    {
        $batting = [
            'https://upload.wikimedia.org/wikipedia/commons/8/82/Cricket_6.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/9/92/LightsMohali.png',
            'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1624526267942-ab0ff8a3e972?auto=format&fit=crop&w=1200&q=80',
        ];
        $bowling = [
            'https://upload.wikimedia.org/wikipedia/commons/6/62/Cricket-ball-red-madeinaustralia.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/b/bb/Cricket_stumps_without_bails.jpg/1280px-Cricket_stumps_without_bails.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/6/69/Muralitharan_bowling_to_Adam_Gilchrist.jpg/1280px-Muralitharan_bowling_to_Adam_Gilchrist.jpg',
        ];
        $stadiums = [
            'https://upload.wikimedia.org/wikipedia/commons/9/92/LightsMohali.png',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/6/6e/Wankhede_ICC_WCF.jpg/1280px-Wankhede_ICC_WCF.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/c/cb/Narendra_Modi_Stadium_view_from_the_gallery.jpg/1280px-Narendra_Modi_Stadium_view_from_the_gallery.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/d/d7/M.A.Chidambaram_Stadium_before_IND_vs_AUS_3rd_ODI_2023.jpg/1280px-M.A.Chidambaram_Stadium_before_IND_vs_AUS_3rd_ODI_2023.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/5/52/Chinnaswamy_Stadium.jpg/1280px-Chinnaswamy_Stadium.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/7/77/Lords-Cricket-Ground-Pavilion-06-08-2017.jpg/1280px-Lords-Cricket-Ground-Pavilion-06-08-2017.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/4/49/Multan_Cricket_Stadium_in_2020.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/9/98/The_Gabba_Panorama.jpg/1280px-The_Gabba_Panorama.jpg',
            'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1512719994953-eabf50895df7?auto=format&fit=crop&w=1200&q=80',
            'https://images.unsplash.com/photo-1587280501635-68a0e82cd5ff?auto=format&fit=crop&w=1200&q=80',
        ];

        if (preg_match('/stump|ball|bowl|yorker|seam|spin|pitch|dust|wicket/', $lowerPrompt)) {
            return array_merge($bowling, $stadiums, $batting);
        }
        if (preg_match('/bat|six|swing|lofted|powerplay|boundary/', $lowerPrompt)) {
            return array_merge($batting, $stadiums, $bowling);
        }
        return array_merge($stadiums, $batting, $bowling);
    }

    private function loadCachedCricketSourceImage(string $url)
    {
        $cacheDir = storage_path('app/reel_bg_cache');
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }

        $cacheFile = $cacheDir . '/' . md5($url) . '.bin';
        if (is_file($cacheFile) && filesize($cacheFile) > 4096) {
            $bytes = @file_get_contents($cacheFile);
            if ($bytes !== false) {
                $im = @imagecreatefromstring($bytes);
                if ($im !== false) {
                    return $im;
                }
            }
        }

        try {
            $resp = Http::connectTimeout(3)
                ->timeout(8)
                ->withHeaders([
                    'User-Agent' => 'CricApp-ReelStudio/1.0 (https://cricapp.in)',
                    'Accept' => 'image/*',
                ])
                ->get($url);

            if ($resp->ok()) {
                $bytes = $resp->body();
                if (strlen($bytes) > 4096) {
                    $im = @imagecreatefromstring($bytes);
                    if ($im !== false) {
                        @file_put_contents($cacheFile, $bytes);
                        return $im;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fall through to next candidate or procedural GD
        }

        return null;
    }

    /**
     * @return array<string, array<int, int>>
     */
    private function pickMoodPalette(string $lowerPrompt, int $seed): array
    {
        $palettes = [
            ['tint' => [-10, 32, 18], 'accent' => [16, 185, 129], 'deep' => [4, 24, 20], 'glow' => [110, 231, 183]],
            ['tint' => [38, -12, 10], 'accent' => [244, 63, 94], 'deep' => [28, 8, 16], 'glow' => [251, 146, 60]],
            ['tint' => [30, 18, -20], 'accent' => [245, 158, 11], 'deep' => [24, 16, 6], 'glow' => [253, 224, 71]],
            ['tint' => [-18, 10, 40], 'accent' => [56, 189, 248], 'deep' => [8, 18, 38], 'glow' => [165, 243, 252]],
            ['tint' => [18, -10, 34], 'accent' => [139, 92, 246], 'deep' => [18, 10, 34], 'glow' => [216, 180, 254]],
        ];

        if (str_contains($lowerPrompt, 'crimson') || str_contains($lowerPrompt, 'fiery') || str_contains($lowerPrompt, 'amber')) {
            return $palettes[1];
        }
        if (str_contains($lowerPrompt, 'gold') || str_contains($lowerPrompt, 'bronze')) {
            return $palettes[2];
        }
        if (str_contains($lowerPrompt, 'cyan') || str_contains($lowerPrompt, 'cobalt') || str_contains($lowerPrompt, 'icy')) {
            return $palettes[3];
        }
        if (str_contains($lowerPrompt, 'magenta') || str_contains($lowerPrompt, 'indigo')) {
            return $palettes[4];
        }

        return $palettes[$seed % count($palettes)];
    }

    private function drawProceduralCricketStadium($canvas, int $w, int $h, array $palette, int $seed): void
    {
        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $r = (int) round($palette['deep'][0] * (1 - $t * 0.5));
            $g = (int) round($palette['deep'][1] * (1 - $t * 0.5));
            $b = (int) round($palette['deep'][2] * (1 - $t * 0.5));
            $col = imagecolorallocate($canvas, max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
            imageline($canvas, 0, $y, $w, $y, $col);
        }

        // Stadium turf horizon arc
        $turf = imagecolorallocatealpha($canvas, $palette['accent'][0], $palette['accent'][1], $palette['accent'][2], 95);
        imagefilledellipse($canvas, (int) ($w / 2), (int) ($h * 0.78), $w + 260, 420, $turf);

        // Floodlight towers
        $towerColor = imagecolorallocatealpha($canvas, 255, 255, 255, 108);
        $leftX = 110 + ($seed % 90);
        $rightX = $w - 110 - ($seed % 90);
        imagefilledpolygon($canvas, [$leftX, 180, $leftX + 180, 740, $leftX - 80, 740], $towerColor);
        imagefilledpolygon($canvas, [$rightX, 180, $rightX + 80, 740, $rightX - 180, 740], $towerColor);
    }
}
