<?php

namespace App\Services;

use App\Models\Article;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ReelScriptService
{
    private bool $externalTranslateDown = false;
    /**
     * Curated high-contrast cricket photos safe for 9:16 vertical crop.
     */
    public function curatedImages(): array
    {
        return [
            [
                'label' => 'Stadium Floodlights',
                'url' => 'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'label' => 'Pitch & Bat Action',
                'url' => 'https://images.unsplash.com/photo-1531415074968-036ba1b575da?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'label' => 'Batting Crease Focus',
                'url' => 'https://images.unsplash.com/photo-1624526267942-ab0ff8a3e972?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'label' => 'Green Outfield',
                'url' => 'https://images.unsplash.com/photo-1512719994953-eabf50895df7?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'label' => 'Arena Atmosphere',
                'url' => 'https://images.unsplash.com/photo-1587280501635-68a0e82cd5ff?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'label' => 'Championship Arena',
                'url' => 'https://images.unsplash.com/photo-1461896836934-ffe607ba8211?auto=format&fit=crop&w=1200&q=80',
            ],
        ];
    }

    /**
     * Resolve a live, loadable cover URL without falling back to stale local files or dead stock URLs.
     */
    private function resolveSafeCoverUrl(Article $article, array $curated): string
    {
        $coverUrl = trim((string) $article->cover_image_url);
        $deadStockUrls = [
            'photo-1531415074868-036b1c57e3ce',
            'photo-1562077772-3b12ab86a810',
        ];
        foreach ($deadStockUrls as $dead) {
            if ($coverUrl !== '' && str_contains($coverUrl, $dead)) {
                return $curated[1] ?? $curated[0] ?? $coverUrl;
            }
        }
        if (Str::startsWith($coverUrl, '/') && !is_file(public_path(ltrim($coverUrl, '/')))) {
            return $curated[0] ?? $coverUrl;
        }
        return $coverUrl !== '' ? $coverUrl : ($curated[0] ?? '');
    }

    /**
     * Build non-repeating background URLs across slides that rotate cleanly on every refresh.
     */
    private function pickRotatedBackgrounds(int $count, int $variant, string $primaryImage, array $excludeImages = []): array
    {
        $curated = array_column($this->curatedImages(), 'url');
        $pool = array_values(array_unique(array_filter(array_merge([$primaryImage], $curated))));
        if (empty($pool)) {
            return array_fill(0, $count, '');
        }

        if ($variant === 0) {
            $chosen = [];
            for ($i = 0; $i < $count; $i++) {
                if ($i === 0) {
                    $chosen[] = $primaryImage ?: $pool[0];
                } elseif ($i === $count - 1) {
                    $chosen[] = ($curated[0] ?? $pool[0]) !== ($primaryImage ?: '')
                        ? ($curated[0] ?? $pool[0])
                        : ($curated[1] ?? $pool[0]);
                } else {
                    $chosen[] = $curated[($i + 1) % max(1, count($curated))] ?? $pool[0];
                }
            }
            return $chosen;
        }

        $poolCount = count($pool);
        $offset = ($variant * 2 + 1) % $poolCount;
        $rotated = array_merge(array_slice($pool, $offset), array_slice($pool, 0, $offset));

        $chosen = [];
        $prevUsed = '';
        for ($i = 0; $i < $count; $i++) {
            $excluded = trim((string) ($excludeImages[$i] ?? ''));
            $pick = '';
            foreach ($rotated as $candidate) {
                if ($candidate !== $excluded && $candidate !== $prevUsed && !in_array($candidate, $chosen, true)) {
                    $pick = $candidate;
                    break;
                }
            }
            if ($pick === '') {
                foreach ($rotated as $candidate) {
                    if ($candidate !== $excluded && $candidate !== $prevUsed) {
                        $pick = $candidate;
                        break;
                    }
                }
            }
            if ($pick === '') {
                $pick = $rotated[$i % $poolCount];
            }
            $chosen[] = $pick;
            $prevUsed = $pick;
        }

        return $chosen;
    }

    /**
     * Build aligned English / Hindi / Hinglish narration fields for a single slide.
     */
    private function buildSlideNarrationPair(
        string $enRaw,
        string $hiHint = '',
        bool $wantsEnglish = false,
        string $hinglishHint = ''
    ): array {
        $enSpeech = $this->toSpeechSentence($enRaw);
        $hiSpeech = ($hiHint !== '' && $this->isMostlyHindi($hiHint))
            ? $this->toSpeechSentence($hiHint)
            : $this->translateToHindiFast($enSpeech);
        $hasHi = $this->isMostlyHindi($hiSpeech);

        $cleanHinglishHint = $hinglishHint !== '' ? $this->toSpeechSentence($hinglishHint) : '';
        if ($cleanHinglishHint !== '' && !$this->isDevanagari($cleanHinglishHint)) {
            $hinglish = $cleanHinglishHint;
        } else {
            $hinglish = $hasHi ? $this->hindiToHinglish($hiSpeech, $enSpeech) : '';
        }

        return [
            'narration' => $wantsEnglish
                ? $enSpeech
                : ($hinglish !== '' ? $hinglish : $enSpeech),
            'narration_hinglish' => $hinglish,
            'narration_hi' => $hasHi ? $hiSpeech : '',
            'narration_en' => $enSpeech,
        ];
    }

    /**
     * Free Microsoft Neural voices available via Edge TTS.
     */
    public function voiceOptions(): array
    {
        return [
            ['id' => 'hi-IN-MadhurNeural', 'label' => 'Madhur — Hindi (Male, Commentary) [Default]'],
            ['id' => 'hi-IN-SwaraNeural', 'label' => 'Swara — Hindi (Female, Clear)'],
            ['id' => 'en-IN-PrabhatNeural', 'label' => 'Prabhat — Indian English (Male, Energetic)'],
            ['id' => 'en-IN-NeerjaNeural', 'label' => 'Neerja — Indian English (Female, Crisp)'],
            ['id' => 'en-GB-RyanNeural', 'label' => 'Ryan — UK Commentary (Male)'],
        ];
    }

    /**
     * Build a structured 5-slide 9:16 Reel storyboard & spoken narration from an Article.
     * Passing $variant > 0 generates fresh narrative hooks, rotated points & new backgrounds.
     */
    public function buildFromArticle(
        Article $article,
        int $variant = 0,
        string $voice = 'hi-IN-MadhurNeural',
        array $excludeImages = []
    ): array {
        return $this->generateHighRetentionScript(
            $article,
            [],
            $variant,
            $voice,
            $excludeImages,
            allowGemini: false
        );
    }

    /**
     * Generate a punchy, high-retention 5-slide Reel script (Hindi & English voiceovers + pacing).
     * Uses Gemini REST API when GEMINI_API_KEY is configured, otherwise smart template/keyword fallback.
     */
    public function generateHighRetentionScript(
        ?Article $article = null,
        array $rawInput = [],
        int $variant = 0,
        string $voice = 'hi-IN-MadhurNeural',
        array $excludeImages = [],
        bool $allowGemini = true
    ): array {
        $variant = max(0, $variant);
        $wantsEnglish = Str::startsWith($voice, 'en-');

        $title = $this->cleanText((string) ($rawInput['title'] ?? $article?->title ?? ''));
        $excerpt = $this->cleanText((string) ($rawInput['excerpt'] ?? $article?->excerpt ?? ''));
        $content = (string) ($rawInput['content'] ?? $article?->content ?? '');
        $category = strtoupper($this->cleanText((string) ($rawInput['category'] ?? $article?->category ?? 'CRICKET UPDATE')));

        if ($title === '' && trim(strip_tags($content)) === '' && $excerpt === '') {
            $blank = $this->buildDefaultBlank($variant, $voice, $excludeImages);
            $blank['used_gemini'] = false;
            return $blank;
        }

        if ($title === '') {
            $title = $this->smartTrimText($excerpt !== '' ? $excerpt : $this->cleanText($content), 72, '');
        }

        $curated = array_column($this->curatedImages(), 'url');
        $coverUrl = $article ? $this->resolveSafeCoverUrl($article, $curated) : ($curated[0] ?? '');

        $usedGemini = false;
        $slides = [];

        if ($allowGemini) {
            $apiKey = $this->resolveGeminiApiKey();
            if ($apiKey !== '') {
                $geminiSlides = $this->requestGeminiReelScript(
                    $title,
                    $excerpt,
                    $this->cleanText($content),
                    $category,
                    $variant,
                    $apiKey
                );
                if (!empty($geminiSlides)) {
                    $usedGemini = true;
                    foreach ($geminiSlides as $idx => $gSlide) {
                        $slides[] = $this->normalizeScriptSlide(
                            badge: (string) ($gSlide['badge'] ?? 'CRICKET UPDATE'),
                            headline: (string) ($gSlide['headline'] ?? $title),
                            subtext: (string) ($gSlide['subtext'] ?? ''),
                            hindiVo: (string) ($gSlide['hindi_vo'] ?? ''),
                            englishVo: (string) ($gSlide['english_vo'] ?? ''),
                            sec: (float) ($gSlide['sec'] ?? ($idx === 0 || $idx === count($geminiSlides) - 1 ? 5.0 : 6.0)),
                            wantsEnglish: $wantsEnglish,
                            image: $coverUrl,
                            slideRole: $idx === 0 ? 'hook' : ($idx === count($geminiSlides) - 1 ? 'outro' : 'middle')
                        );
                    }
                }
            }
        }

        if (empty($slides)) {
            $slides = $this->buildHighRetentionFallbackSlides(
                $article,
                $title,
                $excerpt,
                $content,
                $category,
                $variant,
                $wantsEnglish,
                $coverUrl
            );
        }

        $bgUrls = $this->pickRotatedBackgrounds(count($slides), $variant, $coverUrl, $excludeImages);
        foreach ($slides as $sIdx => &$sItem) {
            $sItem['image'] = $bgUrls[$sIdx] ?? $coverUrl;
        }
        unset($sItem);

        $themes = ['stadium', 'crimson', 'pitch'];

        return [
            'source_article_id' => $article?->id,
            'variant' => $variant,
            'used_gemini' => $usedGemini,
            'title' => $title,
            'theme' => $themes[$variant % count($themes)],
            'voice' => $voice,
            'slides' => $slides,
            'social_caption' => $article
                ? $this->buildSocialCaption($article, $title, $excerpt)
                : "{$title}\n\n" . ($excerpt !== '' ? $this->smartTrimText($excerpt, 140) : 'Full cricket breakdown on cricapp.in.') . "\n\n#Cricket #CricApp #CricketReels #CricketNews",
            'article_url' => $article ? route('articles.show', $article->slug) : url('/articles'),
        ];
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
     * Request a high-retention 5-slide Reel script (Hindi + English VO) from Gemini REST API.
     *
     * @return array<int, array<string, mixed>>
     */
    private function requestGeminiReelScript(
        string $title,
        string $excerpt,
        string $cleanContent,
        string $category,
        int $variant,
        string $apiKey
    ): array {
        $model = trim((string) config('services.gemini.model', 'gemini-2.0-flash')) ?: 'gemini-2.0-flash';
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . urlencode($apiKey);

        $angles = [
            0 => 'Lead with the biggest stat or shocking headline twist.',
            1 => 'Lead with a hidden tactical insight or surprising turn fans missed.',
            2 => 'Lead with a bold controversial claim that sparks fan debate.',
            3 => 'Lead with rapid-fire numbers, key matchups, and real match impact.',
        ];
        $angleInstruction = $angles[$variant % count($angles)];
        $contentSnippet = mb_substr($cleanContent, 0, 3600, 'UTF-8');

        $prompt = "You are a viral Indian cricket short-form scriptwriter creating a 5-slide Instagram Reel / YouTube Short.\n"
            . "Angle for this version (variant {$variant}): {$angleInstruction}\n\n"
            . "Strict Pacing & Copy Rules:\n"
            . "1. Output exactly 5 slides in JSON: {\"slides\": [ ... ]}.\n"
            . "2. Voiceovers MUST sound crisp, conversational, and spoken—NEVER robotic or copied verbatim from article paragraphs.\n"
            . "3. Slide 1 (index 0 — Hook): Must open within the first 2 seconds with a curiosity gap, bold claim, or sharp stat. STRICTLY 12 to 18 words in both hindi_vo and english_vo.\n"
            . "4. Slides 2, 3, 4 (indices 1, 2, 3 — Middle): Short punchy lines highlighting key stats, twists, or takeaways. STRICTLY 15 to 22 words each in hindi_vo and english_vo, fitting 5 to 8 seconds.\n"
            . "5. Slide 5 (index 4 — Outro/CTA): Ask a quick debate question for comments + naturally mention cricapp.in (14 to 22 words).\n"
            . "6. hindi_vo MUST be natural spoken Devanagari Hindi (cricket terms like IPL, BCCI, powerplay, yorker, cricapp.in are fine). english_vo MUST be natural spoken English.\n"
            . "7. Each slide object MUST include keys: badge (2-4 words), headline (4-8 words), subtext (8-14 words), hindi_vo, english_vo, sec (number between 4.5 and 8.0).\n\n"
            . "Article Category: {$category}\n"
            . "Article Title: {$title}\n"
            . "Article Excerpt: {$excerpt}\n"
            . "Article Content: {$contentSnippet}";

        try {
            $response = Http::connectTimeout(4)
                ->timeout(14)
                ->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.85,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if (!$response->ok()) {
                return [];
            }

            $rawText = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
            if ($rawText === '') {
                return [];
            }

            $rawText = preg_replace('/^```(?:json)?\s*|\s*```$/is', '', $rawText) ?? $rawText;
            $decoded = json_decode(trim($rawText), true);
            $slides = $decoded['slides'] ?? (isset($decoded[0]) ? $decoded : null);
            if (!is_array($slides) || count($slides) < 3) {
                return [];
            }

            $valid = [];
            foreach (array_slice($slides, 0, 6) as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $hi = trim((string) ($item['hindi_vo'] ?? ''));
                $en = trim((string) ($item['english_vo'] ?? ''));
                if ($hi === '' || $en === '') {
                    continue;
                }
                $valid[] = $item;
            }

            return count($valid) >= 3 ? $valid : [];
        } catch (\Throwable $e) {
            Log::warning('ReelScriptService Gemini script generation failed, using fallback: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Build a punchy 5-slide fallback script extracting key stats, names & insights from article text.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildHighRetentionFallbackSlides(
        ?Article $article,
        string $title,
        string $excerpt,
        string $content,
        string $category,
        int $variant,
        bool $wantsEnglish,
        string $coverUrl
    ): array {
        $angle = $variant % 4;
        $cleanContent = $this->cleanText($content);
        $allSections = $this->extractSections($content);
        $stats = $this->extractKeyStats($title . ' ' . $excerpt . ' ' . $cleanContent);
        $entities = $this->extractKeyEntities($title . ' ' . $excerpt . ' ' . $cleanContent);

        $topStat = $stats[0] ?? '';
        $focusEntity = $entities[0] ?? $this->extractTopicPhrase($title);
        $topicPhrase = $this->extractTopicPhrase($title, 7);

        // 1. Slide 1 — High-retention Hook (12–18 words)
        $hookBadgeOptions = [
            0 => $this->smartTrimText($category ?: 'BREAKING UPDATE', 24, ''),
            1 => 'HIDDEN TWIST',
            2 => 'BOLD CALL',
            3 => 'BY THE NUMBERS',
        ];
        $hookBadge = $hookBadgeOptions[$angle];

        $hookEnTemplates = [
            0 => $topStat !== ''
                ? "Wait—did you see these numbers? {$topStat} just flipped everything around {$focusEntity} right now!"
                : "Wait—did you see what just happened with {$topicPhrase}? This twist changes the whole story!",
            1 => "Everyone is talking about {$topicPhrase}, yet almost nobody noticed this massive twist behind the scenes!",
            2 => "This bold move around {$topicPhrase} just shocked cricket fans—here is what actually went down!",
            3 => $topStat !== ''
                ? "Look closely at {$topStat}—that single number explains why {$focusEntity} suddenly holds the edge!"
                : "Forget the noise for a second—one decisive call around {$topicPhrase} just changed everything!",
        ];
        $hookEn = $this->fitWordRange(
            $hookEnTemplates[$angle],
            12,
            18,
            'Watch how this single cricket moment shifts the entire contest.',
            false
        );

        $hookHiTemplates = [
            0 => $topStat !== ''
                ? "रुकिए, क्या आपने {$topStat} वाला यह बड़ा आंकड़ा देखा? इसने {$focusEntity} का पूरा खेल पलट दिया!"
                : "रुकिए, क्या आपने {$topicPhrase} का यह नया मोड़ देखा? एक फैसले ने पूरी कहानी बदल दी!",
            1 => "हर कोई {$topicPhrase} की बात कर रहा है, लेकिन इस असली ट्विस्ट पर किसी का ध्यान नहीं गया!",
            2 => "{$topicPhrase} से जुड़े इस बड़े फैसले ने सबको चौंका दिया—आखिर पर्दे के पीछे क्या हुआ?",
            3 => $topStat !== ''
                ? "ज़रा {$topStat} के इस नंबर पर गौर कीजिए—इसी एक आंकड़े ने {$focusEntity} को सबसे आगे कर दिया!"
                : "सारी अटकलें छोड़िए—{$topicPhrase} के एक साहसी कदम ने पूरे मैच का रुख बदलकर रख दिया!",
        ];
        $hookHi = $this->translateOrFallbackDevanagari(
            $hookEn,
            $hookHiTemplates[$angle],
            12,
            18,
            'अभी पूरा सच जानिए।'
        );

        $hookHeadline = $this->smartTrimText($title, 66, '');
        $hookSubtext = $excerpt !== ''
            ? $this->smartTrimText($excerpt, 96)
            : $this->smartTrimText($hookEn, 96);

        $slides = [];
        $slides[] = $this->normalizeScriptSlide(
            badge: $hookBadge,
            headline: $hookHeadline,
            subtext: $hookSubtext,
            hindiVo: $hookHi,
            englishVo: $hookEn,
            sec: 5.0,
            wantsEnglish: $wantsEnglish,
            image: $coverUrl,
            slideRole: 'hook'
        );

        // 2. Middle Slides (3 punchy points, 15–22 words each, 5–8 seconds)
        $rankedInsights = $this->selectRankedInsights($allSections, $cleanContent, $excerpt, $title, $variant);
        $enPrefixes = [
            0 => ['First big takeaway:', 'Here is the real twist:', 'And look at the impact:'],
            1 => ['Start with the key stat:', 'But look deeper here:', 'That leaves one big shift:'],
            2 => ['Point one:', 'Here is why it matters:', 'The bottom line is clear:'],
            3 => ['Check this detail:', 'Even bigger surprise:', 'Looking ahead next:'],
        ][$angle];

        $hiPrefixes = [
            0 => ['पहली बड़ी बात:', 'लेकिन असली ट्विस्ट यहाँ है:', 'और इसका सीधा असर देखिए:'],
            1 => ['सबसे अहम आंकड़ा देखिए:', 'थोड़ा गहराई से समझिए:', 'इससे एक बड़ा बदलाव आया:'],
            2 => ['पहला बड़ा पॉइंट:', 'यहाँ पूरा खेल बदलता है:', 'नतीजा बिल्कुल साफ है:'],
            3 => ['इस खास बात पर ध्यान दें:', 'इससे बड़ा सरप्राइज़ यह है:', 'आगे की तस्वीर बिल्कुल साफ है:'],
        ][$angle];

        $badgeLabels = [
            0 => ['KEY STAT', 'THE TWIST', 'BIG IMPACT'],
            1 => ['INSIDE DETAIL', 'TURNING POINT', 'WHAT NEXT'],
            2 => ['TAKEAWAY #1', 'TAKEAWAY #2', 'TAKEAWAY #3'],
            3 => ['FACT CHECK', 'GAME CHANGER', 'THE VERDICT'],
        ][$angle];

        for ($i = 0; $i < 3; $i++) {
            $insight = $rankedInsights[$i] ?? [
                'headline' => $this->smartTrimText($title, 54, ''),
                'sentence' => $excerpt !== '' ? $excerpt : $title,
                'stat' => $stats[$i] ?? $topStat,
            ];

            $coreSentence = $this->cleanText((string) $insight['sentence']);
            $enRaw = $enPrefixes[$i] . ' ' . $coreSentence;
            $englishVo = $this->fitWordRange(
                $enRaw,
                15,
                22,
                'That single tactical shift immediately puts huge pressure on the opposition in crucial overs.',
                false
            );

            $statHint = trim((string) ($insight['stat'] ?? ''));
            $hiFallbackBase = $hiPrefixes[$i] . ' ' . ($statHint !== ''
                ? "{$statHint} के साथ {$focusEntity} ने मुकाबले का संतुलन पूरी तरह अपनी तरफ मोड़ लिया है।"
                : "{$focusEntity} के इस अहम कदम ने दबाव वाले ओवरों में विपक्षी टीम की मुश्किलें काफी बढ़ा दी हैं।");

            $hindiVo = $this->translateOrFallbackDevanagari(
                $englishVo,
                $hiFallbackBase,
                15,
                22,
                'इसी वजह से पूरे मुकाबले का संतुलन बदल गया है।'
            );

            $midSec = $this->estimateSlideSeconds($englishVo, $hindiVo, 5.0, 8.0);
            $rawHead = trim((string) $insight['headline']);
            $headCleanLower = mb_strtolower(rtrim($rawHead, '.!?: '), 'UTF-8');
            $sentCleanLower = mb_strtolower($coreSentence, 'UTF-8');
            if (
                $rawHead === '' ||
                ($headCleanLower !== '' && (str_starts_with($sentCleanLower, $headCleanLower) || str_starts_with($headCleanLower, mb_substr($sentCleanLower, 0, 28, 'UTF-8'))))
            ) {
                $rawHead = $statHint !== ''
                    ? "{$statHint} — {$focusEntity}"
                    : "{$focusEntity}: " . ucwords(strtolower($badgeLabels[$i]));
            }

            $slides[] = $this->normalizeScriptSlide(
                badge: $badgeLabels[$i],
                headline: $this->smartTrimText($rawHead, 56, ''),
                subtext: $this->smartTrimText($coreSentence, 98),
                hindiVo: $hindiVo,
                englishVo: $englishVo,
                sec: $midSec,
                wantsEnglish: $wantsEnglish,
                image: $coverUrl,
                slideRole: 'middle'
            );
        }

        // 3. Final Slide — Debate question for comments + natural mention of cricapp.in
        $outros = [
            0 => [
                'badge' => 'YOUR TAKE?',
                'headline' => 'Smart Move Or Huge Risk?',
                'subtext' => 'Drop your verdict in comments & follow live scores on cricapp.in.',
                'en' => "Do you think this call will pay off or backfire? Drop your take in comments and catch live updates on cricapp.in.",
                'hi' => "क्या यह फैसला सही साबित होगा या भारी पड़ेगा? कमेंट में अपनी राय लिखें और लाइव अपडेट्स के लिए cricapp.in पर जाएं।",
            ],
            1 => [
                'badge' => 'JOIN THE DEBATE',
                'headline' => 'Who Wins From Here?',
                'subtext' => 'Share your prediction below & track ball-by-ball updates on cricapp.in.',
                'en' => "Who actually came out on top after this twist? Tell us in the comments and follow ball-by-ball action on cricapp.in.",
                'hi' => "इस बड़े मोड़ के बाद असली फायदा किसे मिला? कमेंट में अपनी राय बताएं और हर बॉल के अपडेट के लिए cricapp.in देखें।",
            ],
            2 => [
                'badge' => 'COMMENT BELOW',
                'headline' => 'Agree Or Disagree?',
                'subtext' => 'Vote in the comments & read full match breakdowns at cricapp.in.',
                'en' => "Would you back this bold cricket strategy under pressure? Comment yes or no below and read the full breakdown on cricapp.in.",
                'hi' => "क्या आप दबाव में ऐसी रणनीति अपनाते? कमेंट में हाँ या ना बताएं और पूरा मैच विश्लेषण अभी cricapp.in पर पढ़ें।",
            ],
            3 => [
                'badge' => 'FAN VERDICT',
                'headline' => 'Game-Changer Or Overhyped?',
                'subtext' => 'Tell us your XI pick below & follow fastest live scorecards on cricapp.in.',
                'en' => "Is this a true game-changer or just hype? Share your pick in the comments and stay ahead with live scores on cricapp.in.",
                'hi' => "क्या यह सच में गेम-चेंजर साबित होगा या सिर्फ चर्चा है? कमेंट में जवाब दें और तेज़ लाइव स्कोर cricapp.in पर पाएं।",
            ],
        ][$angle];

        $slides[] = $this->normalizeScriptSlide(
            badge: $outros['badge'],
            headline: $outros['headline'],
            subtext: $outros['subtext'],
            hindiVo: $outros['hi'],
            englishVo: $outros['en'],
            sec: 5.5,
            wantsEnglish: $wantsEnglish,
            image: $coverUrl,
            slideRole: 'outro'
        );

        return $slides;
    }

    private function normalizeScriptSlide(
        string $badge,
        string $headline,
        string $subtext,
        string $hindiVo,
        string $englishVo,
        float $sec,
        bool $wantsEnglish,
        string $image,
        string $slideRole = 'middle'
    ): array {
        $cleanEn = $this->cleanSpeechLine($englishVo);
        $cleanHi = $this->cleanSpeechLine($hindiVo);

        if ($slideRole === 'hook') {
            $cleanEn = $this->fitWordRange($cleanEn, 12, 18, '', false);
            $cleanHi = $this->fitWordRange($cleanHi, 12, 18, '', true);
        } elseif ($slideRole === 'middle') {
            $cleanEn = $this->fitWordRange($cleanEn, 15, 22, '', false);
            $cleanHi = $this->fitWordRange($cleanHi, 15, 22, '', true);
        }

        $minSec = $slideRole === 'middle' ? 5.0 : 4.5;
        $maxSec = $slideRole === 'middle' ? 8.0 : 6.5;
        $duration = round(max($minSec, min($maxSec, $sec > 0 ? $sec : $this->estimateSlideSeconds($cleanEn, $cleanHi, $minSec, $maxSec))), 1);

        $hinglish = $this->isMostlyHindi($cleanHi) ? $this->hindiToHinglish($cleanHi, $cleanEn) : '';

        return [
            'badge' => $this->smartTrimText(strtoupper($this->cleanText($badge ?: 'CRICKET UPDATE')), 26, ''),
            'headline' => $this->smartTrimText($this->cleanText($headline), 76),
            'subtext' => $this->smartTrimText($this->cleanText($subtext), 115),
            'hindi_vo' => $cleanHi,
            'english_vo' => $cleanEn,
            'narration' => $wantsEnglish ? $cleanEn : ($cleanHi !== '' ? $cleanHi : $cleanEn),
            'narration_hi' => $cleanHi,
            'narration_en' => $cleanEn,
            'narration_hinglish' => $hinglish,
            'sec' => $duration,
            'duration' => $duration,
            'image' => $image,
        ];
    }

    private function cleanSpeechLine(string $text): string
    {
        $clean = $this->cleanText($text);
        $clean = preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', $clean) ?? $clean;
        $clean = preg_replace('/\s+/u', ' ', trim($clean)) ?? '';
        return trim($clean);
    }

    private function fitWordRange(
        string $text,
        int $minWords,
        int $maxWords,
        string $padClause = '',
        bool $isHindi = false
    ): string {
        $clean = $this->cleanSpeechLine($text);
        $words = preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) < $minWords && $padClause !== '') {
            $padWords = preg_split('/\s+/u', $this->cleanSpeechLine($padClause), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($padWords as $pw) {
                $words[] = $pw;
                if (count($words) >= $minWords + 1) {
                    break;
                }
            }
        }

        if (count($words) > $maxWords) {
            $words = array_slice($words, 0, $maxWords);
            $dangling = ['and', 'or', 'the', 'a', 'an', 'of', 'to', 'in', 'on', 'at', 'for', 'with', 'but', 'from', 'by', 'as', 'that', 'is', 'are', 'was', 'were', 'ke', 'ka', 'ki', 'aur', 'ya', 'और', 'या', 'में', 'से', 'को', 'का', 'की', 'के', 'ने', 'पर', 'कि', 'यह', 'वह'];
            while (count($words) > $minWords) {
                $last = mb_strtolower(rtrim((string) end($words), ',.;:!?।-–—'), 'UTF-8');
                if (!in_array($last, $dangling, true)) {
                    break;
                }
                array_pop($words);
            }
        }

        $out = trim(implode(' ', $words));
        $out = rtrim($out, " \t\n\r\0\x0B,;:-–—");
        if ($out !== '' && !preg_match('/[.!?।]$/u', $out)) {
            $out .= $isHindi ? '।' : '.';
        }

        return $out;
    }

    private function estimateSlideSeconds(string $englishVo, string $hindiVo, float $minSec = 5.0, float $maxSec = 8.0): float
    {
        $enWords = count(preg_split('/\s+/u', trim($englishVo), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $hiWords = count(preg_split('/\s+/u', trim($hindiVo), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $est = round(max($enWords, $hiWords) / 2.6, 1);
        return round(max($minSec, min($maxSec, $est)), 1);
    }

    private function translateOrFallbackDevanagari(
        string $englishVo,
        string $nativeDevanagariFallback,
        int $minWords,
        int $maxWords,
        string $padHindi = ''
    ): string {
        $translated = $this->translateToHindiFast($englishVo);
        if ($this->isMostlyHindi($translated)) {
            $translated = preg_replace('/CricApp\s*(?:dot|\.)\s*in/iu', 'cricapp.in', $translated) ?? $translated;
            return $this->fitWordRange($translated, $minWords, $maxWords, $padHindi, true);
        }

        return $this->fitWordRange($nativeDevanagariFallback, $minWords, $maxWords, $padHindi, true);
    }

    /**
     * @return array<int, string>
     */
    private function extractKeyStats(string $text): array
    {
        $matches = [];
        preg_match_all(
            '/(?:₹\s*\d+(?:[.,]\d+)?\s*(?:crore|cr|lakh)?|\b\d+(?:[.,]\d+)?(?:\s*(?:runs?|wickets?|overs?|crore|cr|lakh|kmph|%|sixes|fours|matches?|balls?|players?|slots?|entries|teams?)|\/\d+))\b/iu',
            $text,
            $matches
        );

        $stats = [];
        foreach ($matches[0] ?? [] as $m) {
            $clean = trim(preg_replace('/\s+/u', ' ', $m) ?? '');
            if ($clean !== '' && !in_array($clean, $stats, true)) {
                $stats[] = $clean;
            }
        }

        return array_slice($stats, 0, 8);
    }

    /**
     * @return array<int, string>
     */
    private function extractKeyEntities(string $text): array
    {
        $matches = [];
        preg_match_all('/\b(?:IPL\s*\d{4}|BCCI|ICC|PBKS|CSK|MI|RCB|LSG|GT|KKR|SRH|RR|DC|India|Australia|England|Pakistan|Sri Lanka|[A-Z][a-z]{2,15}\s+[A-Z][a-z]{2,15})\b/u', $text, $matches);

        $entities = [];
        $skip = ['The Big', 'Full Story', 'Key Point', 'Read Complete', 'Match Preview'];
        foreach ($matches[0] ?? [] as $m) {
            $clean = trim($m);
            if ($clean !== '' && !in_array($clean, $skip, true) && !in_array($clean, $entities, true)) {
                $entities[] = $clean;
            }
        }

        return array_slice($entities, 0, 8);
    }

    private function extractTopicPhrase(string $title, int $maxWords = 6): string
    {
        $clean = preg_replace('/[:|—–-].*$/u', '', $title) ?? $title;
        $clean = trim($clean) !== '' ? trim($clean) : $title;
        $words = preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode(' ', array_slice($words, 0, $maxWords));
    }

    /**
     * Pick 3 distinct high-impact content insights rotated by $variant.
     *
     * @return array<int, array<string, string>>
     */
    private function selectRankedInsights(
        array $sections,
        string $cleanContent,
        string $excerpt,
        string $title,
        int $variant
    ): array {
        $candidates = [];

        foreach ($sections as $sec) {
            $head = trim((string) ($sec['headline'] ?? $title));
            $sentences = $sec['sentences'] ?? [];
            if (empty($sentences) && !empty($sec['subtext'])) {
                $sentences = [$sec['subtext']];
            }
            foreach ($sentences as $sent) {
                $sClean = $this->cleanText((string) $sent);
                if (mb_strlen($sClean, 'UTF-8') < 25) {
                    continue;
                }
                if (preg_match('/for fans tracking|live cricket scores\s*&\s*match updates|tap the link|search cricapp|read full story on|subscribe to cricapp/i', $sClean)) {
                    continue;
                }
                $score = 1;
                if (preg_match('/\d+|₹|%/u', $sClean)) {
                    $score += 4;
                }
                if (preg_match('/\b(?:but|however|twist|surprise|only|record|dropped|trade|shock|secret|massive|crucial|pressure|decisive|flipped|shifted)\b/i', $sClean)) {
                    $score += 3;
                }
                $wordCount = count(preg_split('/\s+/u', $sClean, -1, PREG_SPLIT_NO_EMPTY) ?: []);
                if ($wordCount >= 8 && $wordCount <= 28) {
                    $score += 2;
                }
                $stats = $this->extractKeyStats($sClean);
                $candidates[] = [
                    'score' => $score,
                    'headline' => $head,
                    'sentence' => $sClean,
                    'stat' => $stats[0] ?? '',
                ];
            }
        }

        if (empty($candidates)) {
            $fallbackSentences = $this->splitCleanSentences($cleanContent !== '' ? $cleanContent : ($excerpt !== '' ? $excerpt : $title));
            foreach ($fallbackSentences as $idx => $sent) {
                $sClean = $this->cleanText($sent);
                if ($sClean === '') {
                    continue;
                }
                $stats = $this->extractKeyStats($sClean);
                $candidates[] = [
                    'score' => 2,
                    'headline' => $this->smartTrimText($title, 54, ''),
                    'sentence' => $sClean,
                    'stat' => $stats[0] ?? '',
                ];
                if (count($candidates) >= 6) {
                    break;
                }
            }
        }

        if (empty($candidates)) {
            return [];
        }

        usort($candidates, static fn (array $a, array $b) => $b['score'] <=> $a['score']);

        // Deduplicate very similar sentences
        $unique = [];
        $seenPrefixes = [];
        foreach ($candidates as $cand) {
            $prefix = mb_strtolower(mb_substr($cand['sentence'], 0, 36, 'UTF-8'), 'UTF-8');
            if (isset($seenPrefixes[$prefix])) {
                continue;
            }
            $seenPrefixes[$prefix] = true;
            $unique[] = $cand;
        }

        $total = count($unique);
        if ($total <= 3) {
            return $unique;
        }

        $offset = ($variant * 2) % $total;
        $rotated = array_merge(array_slice($unique, $offset), array_slice($unique, 0, $offset));
        return array_slice($rotated, 0, 3);
    }

    /**
     * Build a blank starter project when admin opens Reel Studio directly or clicks Refresh.
     */
    public function buildDefaultBlank(
        int $variant = 0,
        string $voice = 'hi-IN-MadhurNeural',
        array $excludeImages = []
    ): array {
        $variant = max(0, $variant);
        $wantsEnglish = Str::startsWith($voice, 'en-');
        $curated = array_column($this->curatedImages(), 'url');

        $templates = [
            [
                'title' => 'Breaking Cricket Reel',
                'caption' => "Latest Cricket Update! Live scores & full breakdown on CricApp.in\n\n#Cricket #CricApp #CricketReels #IPL #TeamIndia #CricketNews",
                'slides' => [
                    [
                        'badge' => 'BREAKING CRICKET',
                        'headline' => 'Massive Turning Point In Today\'s Thriller!',
                        'subtext' => 'Watch the top 3 moments that changed the match completely.',
                        'hinglish' => 'Bada cricket update! Janiye aaj ke thrilling match ke un 3 moments ke baare mein jinhone poora khel palat diya.',
                        'hi' => 'बड़ा क्रिकेट अपडेट! जानिए आज के रोमांचक मैच के उन तीन पलों के बारे में जिन्होंने पूरा खेल पलट दिया।',
                        'en' => 'Big cricket update! Here are the 3 moments that completely turned today\'s thriller around.',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'MOMENT 1',
                        'headline' => 'Powerplay Assault Stuns The Opposition',
                        'subtext' => 'Clean hitting right from over one put instant scoreboard pressure.',
                        'hinglish' => 'Sabse pehle powerplay mein toofani batting ne vipakshi team par turant bada dabav bana diya.',
                        'hi' => 'सबसे पहले पावरप्ले में तूफानी बल्लेबाजी ने विपक्षी टीम पर तुरंत बड़ा दबाव बना दिया।',
                        'en' => 'First, an explosive powerplay start put the opposition under immediate scoreboard pressure.',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'MOMENT 2',
                        'headline' => 'Death-Overs Spell Seals The Contest',
                        'subtext' => 'Pinpoint yorkers and clever slower balls defended the target.',
                        'hinglish' => 'Iske baad death overs ki sateek yorker bowling ne aakhiri palon mein jeet pakki kar di.',
                        'hi' => 'इसके बाद डेथ ओवर्स की सटीक यॉर्कर गेंदबाजी ने आखिरी पलों में जीत पक्की कर दी।',
                        'en' => 'Then came pinpoint death-over yorkers that sealed the contest in the final overs.',
                        'duration' => 5.0,
                    ],
                ],
            ],
            [
                'title' => 'Fast Bowling Tactical Reel',
                'caption' => "Why Hard-Length Bowling Beats Modern Batters!\n\n#HardLength #FastBowling #CricketTips #CricApp #CricketReels",
                'slides' => [
                    [
                        'badge' => 'BOWLING SECRET',
                        'headline' => 'Why Hard Length Beats Modern Power Hitters',
                        'subtext' => 'The 6m to 8m pitch zone that freezes every batter\'s footwork.',
                        'hinglish' => 'Kya aap jaante hain modern batters ko sabse zyada hard length ball kyun pareshan karti hai?',
                        'hi' => 'क्या आप जानते हैं आधुनिक बल्लेबाजों को सबसे ज्यादा हार्ड लेंथ गेंद क्यों परेशान करती है?',
                        'en' => 'Do you know why hard-length deliveries trouble modern power hitters more than bouncers?',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'NO-MAN\'S LAND',
                        'headline' => 'Neither Full To Drive Nor Short To Pull',
                        'subtext' => 'Extra steep bounce cramps hands near the bat splice.',
                        'hinglish' => '6 se 8 meter ki yeh length na drive karne deti hai aur na hi pull shot ke liye room chhodti hai.',
                        'hi' => 'छह से आठ मीटर की यह लेंथ न ड्राइव करने देती है और न ही पुल शॉट के लिए जगह छोड़ती है।',
                        'en' => 'Pitching 6 to 8 meters out, it prevents easy front-foot drives and cramps pull shots.',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'HEAVY BALL',
                        'headline' => 'High Seam Release Extracts Sharp Kick',
                        'subtext' => 'Hit the deck upright to beat outside edges and build dot-ball pressure.',
                        'hinglish' => 'Tez seam hit se ball tezi se bounce hoti hai aur लगातार dot balls match palat deti hain.',
                        'hi' => 'तेज सीम हिट से गेंद तेजी से उछलती है और लगातार डॉट बॉल मैच पलट देती हैं।',
                        'en' => 'Hitting the deck hard extracts sharp bounce that builds dot-ball pressure and forced mistakes.',
                        'duration' => 5.0,
                    ],
                ],
            ],
            [
                'title' => 'Death Overs Survival Guide',
                'caption' => "3 Mistakes That Decide Tight Death Overs!\n\n#DeathOvers #T20Cricket #MatchAnalysis #CricApp",
                'slides' => [
                    [
                        'badge' => 'CRICKET IQ',
                        'headline' => '3 Mistakes That Cost Tight Final Overs',
                        'subtext' => 'Why small tactical errors turn winning positions into heartbreak.',
                        'hinglish' => 'Death overs mein yeh 3 chhoti galtiyan aksar jeete hue match ko haar mein badal deti hain.',
                        'hi' => 'डेथ ओवर्स में ये तीन छोटी गलतियां अक्सर जीते हुए मैच को हार में बदल देती हैं।',
                        'en' => 'These 3 small tactical mistakes in death overs often turn winning games into heartbreak.',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'MISTAKE #1',
                        'headline' => 'Bowling Wide Without Field Protection',
                        'subtext' => 'Giving width with fine leg up gifts easy boundaries.',
                        'hinglish' => 'Pehli galti: wrong field ke saath predictable line par bowling karna jahan batter wait kar raha ho.',
                        'hi' => 'पहली गलती: गलत फील्ड के साथ अनुमानित लाइन पर गेंदबाजी करना जहाँ बल्लेबाज इंतजार कर रहा हो।',
                        'en' => 'Mistake one: bowling predictable lines into a batter\'s hitting arc without boundary protection.',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'MISTAKE #2',
                        'headline' => 'Panicking After One Boundary',
                        'subtext' => 'Great finishers target unsettled bowlers who abandon slower balls.',
                        'hinglish' => 'Doosri galti: ek six padne ke baad plan chhodkar panic length daalna.',
                        'hi' => 'दूसरी गलती: एक छक्का लगने के बाद प्लान छोड़कर पैनिक लेंथ डालना।',
                        'en' => 'Mistake two: abandoning clever pace variations right after conceding one big hit.',
                        'duration' => 5.0,
                    ],
                ],
            ],
            [
                'title' => 'Captaincy Chess Masterclass',
                'caption' => "How Smart Captains Defend Under-Par Totals!\n\n#CricketCaptaincy #Tactics #CricApp #CricketReels",
                'slides' => [
                    [
                        'badge' => 'TACTICAL MASTERCLASS',
                        'headline' => 'How Captains Defend Low Scores Calmly',
                        'subtext' => 'Field traps and matchup bowling squeeze chases dry.',
                        'hinglish' => 'Kam total defend karne ke liye smart captains kaise bowling matchups aur field traps set karte hain?',
                        'hi' => 'कम स्कोर बचाने के लिए स्मार्ट कप्तान कैसे बॉलिंग मैचअप और फील्ड ट्रैप सेट करते हैं?',
                        'en' => 'How do sharp captains turn under-par totals into nail-biting victories?',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'STRIKE CHOKE',
                        'headline' => 'Target Single Options, Force Big Risks',
                        'subtext' => 'Taking away easy singles forces batters out of rhythm.',
                        'hinglish' => 'Pehle easy singles band kiye jaate hain taaki set batter bada risk lene par majboor ho.',
                        'hi' => 'पहले आसान सिंगल बंद किए जाते हैं ताकि सेट बल्लेबाज बड़ा रिस्क लेने पर मजबूर हो।',
                        'en' => 'First, cutting off easy singles forces set batters to take high-risk aerial shots.',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'PACE OFF TRAP',
                        'headline' => 'Hold Back Your Best Over For Momentum Shift',
                        'subtext' => 'One surprise spinner or strike bowler swing breaks partnerships.',
                        'hinglish' => 'Phir surprise bowler matchup laakar partnership todte hi chase par poora control aa jata hai.',
                        'hi' => 'फिर सरप्राइज बॉलर मैचअप लाकर साझेदारी तोड़ते ही रन चेज पर पूरा कंट्रोल आ जाता है।',
                        'en' => 'Then a timely matchup change breaks the stand and swings momentum back completely.',
                        'duration' => 5.0,
                    ],
                ],
            ],
            [
                'title' => 'Run Chase Psychology',
                'caption' => "Inside The Mind Of A Master Run Chaser!\n\n#RunChase #CricketMindset #ViratKohli #CricApp",
                'slides' => [
                    [
                        'badge' => 'RUN CHASE MINDSET',
                        'headline' => 'What Separates Legends In Pressure Chases?',
                        'subtext' => 'Breaking huge targets into calm 3-over mini goals.',
                        'hinglish' => 'Mushkil run chase mein bade players pressure ke bawajood hamesha shant kaise rehte hain?',
                        'hi' => 'मुश्किल रन चेज में बड़े खिलाड़ी दबाव के बावजूद हमेशा शांत कैसे रहते हैं?',
                        'en' => 'How do the greatest finishers stay calm when the required run rate climbs fast?',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'STEP BY STEP',
                        'headline' => 'Never Chase 60 Runs In One Over',
                        'subtext' => 'Focus on targeting one weaker matchup per two overs.',
                        'hinglish' => 'Woh poora target ek saath nahi balki har 2 over ke chhote targets mein baat kar khelte hain.',
                        'hi' => 'वे पूरा लक्ष्य एक साथ नहीं बल्कि हर दो ओवर के छोटे लक्ष्यों में बांटकर खेलते हैं।',
                        'en' => 'They break daunting targets into small chunks and target one specific matchup every two overs.',
                        'duration' => 5.0,
                    ],
                    [
                        'badge' => 'RUNNING GOLD',
                        'headline' => 'Turn Ones Into Twos Before Death Overs',
                        'subtext' => 'Fast running keeps dot-ball panic completely away.',
                        'hinglish' => 'Tez running se 1s ko 2s mein badalna scoreboard ko hamesha control mein rakhta hai.',
                        'hi' => 'तेज रनिंग से एक रन को दो रन में बदलना स्कोरबोर्ड को हमेशा कंट्रोल में रखता है।',
                        'en' => 'Hustling ones into twos keeps dot-ball percentage low before the final assault.',
                        'duration' => 5.0,
                    ],
                ],
            ],
        ];

        $chosenTpl = $templates[$variant % count($templates)];
        $slidesRaw = $chosenTpl['slides'];
        $slidesRaw[] = [
            'badge' => 'YOUR VERDICT?',
            'headline' => 'Smart Call Or Big Risk?',
            'subtext' => 'Comment your take below & follow live scorecards on cricapp.in.',
            'hinglish' => 'Kya yeh strategy kaam karegi? Comment mein apni rai batayein aur live updates ke liye cricapp.in par jayein.',
            'hi' => 'क्या यह रणनीति मैच में काम करेगी? कमेंट में अपनी राय बताएं और लाइव अपडेट्स के लिए cricapp.in पर जाएं।',
            'en' => 'Do you back this strategy under pressure? Drop your take in comments and follow live cricket scores on cricapp.in.',
            'duration' => 5.5,
        ];

        $bgUrls = $this->pickRotatedBackgrounds(count($slidesRaw), $variant, $curated[0] ?? '', $excludeImages);
        $slides = [];
        foreach ($slidesRaw as $idx => $s) {
            $role = $idx === 0 ? 'hook' : ($idx === count($slidesRaw) - 1 ? 'outro' : 'middle');
            $enVo = $role === 'hook'
                ? $this->fitWordRange($s['en'], 12, 18, '', false)
                : ($role === 'middle' ? $this->fitWordRange($s['en'], 15, 22, '', false) : $s['en']);
            $hiVo = $role === 'hook'
                ? $this->fitWordRange($s['hi'], 12, 18, '', true)
                : ($role === 'middle' ? $this->fitWordRange($s['hi'], 15, 22, '', true) : $s['hi']);
            $sec = (float) ($s['duration'] ?? 5.5);

            $slides[] = [
                'badge' => $s['badge'],
                'headline' => $s['headline'],
                'subtext' => $s['subtext'],
                'hindi_vo' => $hiVo,
                'english_vo' => $enVo,
                'narration' => $wantsEnglish ? $enVo : $hiVo,
                'narration_hinglish' => $s['hinglish'],
                'narration_hi' => $hiVo,
                'narration_en' => $enVo,
                'image' => $bgUrls[$idx] ?? ($curated[$idx % max(1, count($curated))] ?? ''),
                'sec' => $sec,
                'duration' => $sec,
            ];
        }

        $themes = ['stadium', 'crimson', 'pitch'];

        return [
            'source_article_id' => null,
            'variant' => $variant,
            'title' => $chosenTpl['title'],
            'theme' => $themes[$variant % count($themes)],
            'voice' => $voice,
            'article_url' => url('/articles'),
            'social_caption' => $chosenTpl['caption'],
            'slides' => $slides,
        ];
    }

    /**
     * Parse markdown headings and paragraphs into concise vertical reel sections.
     */
    private function extractSections(string $markdown): array
    {
        $sections = [];
        $lines = preg_split('/\R+/u', $markdown) ?: [];

        $currentHeading = '';
        $currentBody = [];

        $flush = function () use (&$currentHeading, &$currentBody, &$sections) {
            $bodyText = $this->cleanText(implode("\n", $currentBody));
            $headText = $this->cleanText($currentHeading);

            if ($headText === '' && $bodyText === '') {
                return;
            }

            $sentences = $this->splitCleanSentences($bodyText);
            $firstSentence = $sentences[0] ?? $headText;
            $secondSentence = $sentences[1] ?? '';

            $headline = $headText !== '' ? $headText : $this->smartTrimText($firstSentence, 72);
            $subtext = $headText !== '' ? $firstSentence : ($secondSentence !== '' ? $secondSentence : $bodyText);
            $headNorm = mb_strtolower(rtrim($headText, '.!?:। '), 'UTF-8');
            $firstNorm = mb_strtolower(rtrim($firstSentence, '.!?:। '), 'UTF-8');
            if ($headNorm !== '' && ($headNorm === $firstNorm || str_starts_with($firstNorm, $headNorm))) {
                $narration = trim($firstSentence . ' ' . $secondSentence);
            } else {
                $headingSep = ($headText !== '' && preg_match('/[?!.।]$/u', $headText)) ? ' ' : '. ';
                $narration = trim(($headText !== '' ? $headText . $headingSep : '') . $firstSentence . ' ' . $secondSentence);
            }

            $altSub = $secondSentence !== '' ? $secondSentence : $subtext;
            $altNarration = trim(($secondSentence !== '' ? $secondSentence . ' ' : '') . ($sentences[2] ?? $firstSentence));

            if (mb_strlen($headline, 'UTF-8') >= 6) {
                $sections[] = [
                    'badge' => $headText !== '' ? $headText : 'MATCH INSIGHT',
                    'headline' => $headline,
                    'subtext' => $subtext !== '' ? $subtext : $headline,
                    'narration' => $narration !== '' ? $narration : $headline,
                    'alt_headline' => $this->smartTrimText($firstSentence !== '' ? $firstSentence : $headline, 72),
                    'alt_subtext' => $altSub !== '' ? $altSub : $headline,
                    'alt_narration' => $altNarration !== '' ? $altNarration : $narration,
                    'sentences' => $sentences,
                ];
            }

            $currentHeading = '';
            $currentBody = [];
        };

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            if (preg_match('/^#{1,4}\s+(.+)$/u', $line, $m)) {
                $flush();
                $currentHeading = $m[1];
                continue;
            }

            $currentBody[] = $line;

            // Keep paragraphs compact when articles lack headings
            if ($currentHeading === '' && count($currentBody) >= 2) {
                $flush();
            }
        }
        $flush();

        return $sections;
    }

    private function splitCleanSentences(string $text): array
    {
        $clean = trim($text);
        if ($clean === '') {
            return [];
        }
        // Protect numbered prefixes like "1. Shattering..." from splitting on the period
        $protected = preg_replace('/(^|\s)(\d{1,2})\.\s+/u', '$1$2__DOTNUM__ ', $clean) ?? $clean;
        $parts = preg_split('/(?<!\d)(?<=[.!?।])\s+/u', $protected, -1, PREG_SPLIT_NO_EMPTY) ?: [$protected];
        return array_map(static fn (string $s) => str_replace('__DOTNUM__', '.', $s), $parts);
    }

    /**
     * Trim text on whole-word boundaries (never cutting a word mid-letter) and strip dangling connectors.
     */
    private function smartTrimText(string $text, int $maxChars, string $suffix = '...'): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($clean === '' || mb_strlen($clean, 'UTF-8') <= $maxChars) {
            return $clean;
        }

        $suffixLen = mb_strlen($suffix, 'UTF-8');
        $budget = max(12, $maxChars - $suffixLen);
        $slice = mb_substr($clean, 0, $budget, 'UTF-8');
        $nextChar = mb_substr($clean, $budget, 1, 'UTF-8');

        // Roll back to the previous word boundary if we stopped inside a word
        if ($nextChar !== '' && !preg_match('/^[\s.,!?;:\-–—।)]/u', $nextChar)) {
            $lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
            if ($lastSpace !== false && $lastSpace >= (int) floor($budget * 0.45)) {
                $slice = mb_substr($slice, 0, $lastSpace, 'UTF-8');
            }
        }

        // Remove dangling connectors/punctuation left at the tail after trimming
        $slice = rtrim($slice, " \t\n\r\0\x0B,;:-–—/&(");
        // Strip a dangling bullet/list lead-in cut right after a colon (e.g. "considerations: Searching")
        $slice = preg_replace('/:\s+\S{1,20}$/u', '', $slice) ?? $slice;
        $slice = preg_replace('/\s+(?:and|or|the|of|with|for|to|in|on|at|a|an|his|her|their|its|as|ke|ka|ki|aur|ya)$/iu', '', $slice) ?? $slice;
        $slice = rtrim($slice, " \t\n\r\0\x0B,;:-–—/&(");

        if ($slice === '') {
            $slice = trim(mb_substr($clean, 0, $budget, 'UTF-8'));
        }

        return $suffix !== '' ? ($slice . $suffix) : $slice;
    }

    private function cleanText(string $text): string
    {
        $text = strip_tags($text);
        // Strip markdown images & links keeping label text
        $text = preg_replace('/!\[[^\]]*\]\([^)]+\)/u', ' ', $text) ?? $text;
        $text = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', $text) ?? $text;
        // Strip markdown emphasis/code markers
        $text = str_replace(['**', '__', '`', '###', '##', '#', '>', '•'], ' ', $text);
        $text = preg_replace('/^\s*[-*+]\s+/mu', '', $text) ?? $text;
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+([,.;!?।])/u', '$1', $text) ?? $text;
        return trim((string) $text);
    }

    private function toSpeechSentence(string $text, int $maxChars = 285): string
    {
        $clean = $this->cleanText($text);
        $clean = preg_replace('/CricApp\.in/iu', 'CricApp dot in', $clean) ?? $clean;
        // Remove emojis / pictographs so neural TTS doesn't read symbol names awkwardly
        $clean = preg_replace('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', '', (string) $clean) ?? $clean;
        $clean = trim(preg_replace('/\s+/u', ' ', (string) $clean) ?? '');
        $clean = preg_replace('/([!?।])\.+/u', '$1', $clean) ?? $clean;

        if ($clean === '') {
            return '';
        }

        // Collect complete sentences within the speaking window so words never get cut mid-word (e.g. "tr." / "n.")
        $sentences = $this->splitCleanSentences($clean);
        $picked = '';
        foreach ($sentences as $idx => $sentence) {
            $candidate = $picked === '' ? $sentence : ($picked . ' ' . $sentence);
            if (mb_strlen($candidate, 'UTF-8') <= $maxChars) {
                $picked = $candidate;
                continue;
            }
            if ($picked === '') {
                $picked = $this->trimOverlongSpeech($sentence, $maxChars);
            } elseif ($idx === 1 && mb_strlen($picked, 'UTF-8') <= 85) {
                // First sentence was only a heading — include the main point trimmed on a complete clause or word boundary
                $picked = $this->trimOverlongSpeech($candidate, $maxChars);
            }
            break;
        }

        $out = trim($picked !== '' ? $picked : $this->trimOverlongSpeech($clean, $maxChars));
        $out = preg_replace('/([!?।])\.+$/u', '$1', $out) ?? $out;
        if ($out !== '' && !preg_match('/[.!?।]$/u', $out)) {
            $out .= $this->isMostlyHindi($out) ? '।' : '.';
        }

        return $out;
    }

    /**
     * Prefer trimming an overlong sentence at a natural clause boundary (: ; — ,) before falling back to word boundary.
     */
    private function trimOverlongSpeech(string $text, int $maxChars): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($clean === '' || mb_strlen($clean, 'UTF-8') <= $maxChars) {
            return $clean;
        }

        $window = mb_substr($clean, 0, $maxChars, 'UTF-8');
        $minThreshold = (int) floor($maxChars * 0.45);
        foreach ([': ', '; ', '—', ', '] as $delim) {
            $pos = mb_strrpos($window, $delim, 0, 'UTF-8');
            if ($pos !== false && $pos >= $minThreshold) {
                $candidate = rtrim(mb_substr($window, 0, $pos, 'UTF-8'), " \t\n\r\0\x0B,;:-–—");
                if (mb_strlen($candidate, 'UTF-8') >= 40) {
                    return $candidate;
                }
            }
        }

        return $this->smartTrimText($clean, $maxChars, '');
    }

    public function isDevanagari(string $text): bool
    {
        return preg_match('/[\x{0900}-\x{097F}]/u', $text) === 1;
    }

    /**
     * Check that the majority of script letters are Devanagari Hindi (not 1 symbol in English text).
     */
    public function isMostlyHindi(string $text): bool
    {
        $devCount = preg_match_all('/[\x{0900}-\x{0963}\x{0966}-\x{097F}]/u', $text) ?: 0;
        $latinCount = preg_match_all('/[A-Za-z]/', $text) ?: 0;
        return $devCount >= 6 && $devCount >= $latinCount;
    }

    /**
     * Fast cached English -> Hindi translation with multi-provider fallback (Render-safe).
     */
    public function translateToHindiFast(string $text): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($clean === '' || $this->isMostlyHindi($clean)) {
            return $clean;
        }

        // Protect brand pronunciation during translation
        $prepared = preg_replace('/CricApp\.in/i', 'CricApp dot in', $clean) ?? $clean;
        $cacheKey = 'reel_hi_script_v2_' . md5($prepared);

        try {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $this->isMostlyHindi($cached)) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // Ignore cache read error
        }

        $translated = $this->translateChunkViaProviders($prepared);

        if ($translated !== '' && $this->isMostlyHindi($translated)) {
            try {
                Cache::put($cacheKey, $translated, now()->addDays(14));
            } catch (\Throwable $e) {
                // Ignore cache write error
            }
            return $translated;
        }

        return $clean;
    }

    private function translateChunkViaProviders(string $text): string
    {
        if ($this->externalTranslateDown) {
            return '';
        }

        $ipv4Curl = defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')
            ? ['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]]
            : [];

        // 0. Score-engine local Python /translate endpoint (deep-translator, fast when daemon is running)
        try {
            $engineUrl = rtrim((string) config('services.cricket.local_url', 'http://127.0.0.1:6020'), '/');
            $resp = Http::connectTimeout(1)->timeout(4)->post($engineUrl . '/translate', [
                'text' => $text,
                'target' => 'hi',
            ]);
            if ($resp->ok()) {
                $candidate = trim((string) ($resp->json('translated_text') ?? ''));
                if ($candidate !== '' && $this->isMostlyHindi($candidate)) {
                    return $candidate;
                }
            }
        } catch (\Throwable $e) {
            // Fall through to external HTTP translators
        }

        // 1. Google clients5 endpoint (IPv4 forced to avoid 60s IPv6 hang)
        try {
            $resp = Http::withOptions($ipv4Curl)
                ->connectTimeout(1)
                ->timeout(3)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0 Safari/537.36',
                ])
                ->get('https://clients5.google.com/translate_a/t', [
                    'client' => 'dict-chrome-ex',
                    'sl' => 'auto',
                    'tl' => 'hi',
                    'q' => $text,
                ]);
            if ($resp->successful()) {
                $arr = $resp->json();
                $candidate = '';
                if (is_array($arr) && isset($arr[0])) {
                    $candidate = is_string($arr[0]) ? $arr[0] : (string) ($arr[0][0] ?? '');
                }
                $candidate = trim($candidate);
                if ($candidate !== '' && $this->isMostlyHindi($candidate)) {
                    return $candidate;
                }
            }
        } catch (\Throwable $e) {
            // Try next provider
        }

        // 2. Google Translate GTX endpoint (IPv4 forced)
        try {
            $resp = Http::withOptions($ipv4Curl)
                ->connectTimeout(1)
                ->timeout(3)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126.0 Safari/537.36',
                ])
                ->get('https://translate.googleapis.com/translate_a/single', [
                    'client' => 'gtx',
                    'sl' => 'auto',
                    'tl' => 'hi',
                    'dt' => 't',
                    'q' => $text,
                ]);
            if ($resp->successful()) {
                $arr = $resp->json();
                if (is_array($arr) && isset($arr[0]) && is_array($arr[0])) {
                    $candidate = '';
                    foreach ($arr[0] as $part) {
                        $candidate .= $part[0] ?? '';
                    }
                    $candidate = trim($candidate);
                    if ($candidate !== '' && $this->isMostlyHindi($candidate)) {
                        return $candidate;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Try next provider
        }

        // 3. MyMemory API fallback (IPv4 forced)
        try {
            $snippet = mb_substr($text, 0, 480);
            $resp = Http::withOptions($ipv4Curl)
                ->connectTimeout(1)
                ->timeout(3)
                ->withHeaders([
                    'User-Agent' => 'CricAppNews/2.0 (Cricket Reel Studio)',
                    'Accept' => 'application/json',
                ])
                ->get('https://api.mymemory.translated.net/get', [
                    'q' => $snippet,
                    'langpair' => 'en|hi',
                ]);
            if ($resp->successful()) {
                $json = $resp->json();
                $res = trim(html_entity_decode((string) ($json['responseData']['translatedText'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($res !== '' && !str_contains(strtoupper($res), 'MYMEMORY WARNING') && $this->isMostlyHindi($res)) {
                    return $res;
                }
            }
        } catch (\Throwable $e) {
            // Ignore
        }

        $this->externalTranslateDown = true;
        return '';
    }

    /**
     * Translate Hindi script back to clean English when admin switches to an English narrator voice.
     */
    public function translateToEnglishFast(string $text): string
    {
        $clean = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($clean === '' || !$this->isDevanagari($clean)) {
            return $clean;
        }

        $ipv4Curl = defined('CURLOPT_IPRESOLVE') && defined('CURL_IPRESOLVE_V4')
            ? ['curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4]]
            : [];

        try {
            $engineUrl = rtrim((string) config('services.cricket.local_url', 'http://127.0.0.1:6020'), '/');
            $resp = Http::connectTimeout(1)->timeout(5)->post($engineUrl . '/translate', [
                'text' => $clean,
                'target' => 'en',
            ]);
            if ($resp->ok()) {
                $candidate = trim((string) ($resp->json('translated_text') ?? ''));
                if ($candidate !== '' && !$this->isDevanagari($candidate)) {
                    return $candidate;
                }
            }
        } catch (\Throwable $e) {
            // Fall through
        }

        try {
            $resp = Http::withOptions($ipv4Curl)
                ->connectTimeout(2)
                ->timeout(3)
                ->get('https://translate.googleapis.com/translate_a/single', [
                    'client' => 'gtx',
                    'sl' => 'auto',
                    'tl' => 'en',
                    'dt' => 't',
                    'q' => $clean,
                ]);
            if ($resp->successful()) {
                $arr = $resp->json();
                if (is_array($arr) && isset($arr[0]) && is_array($arr[0])) {
                    $out = '';
                    foreach ($arr[0] as $part) {
                        $out .= $part[0] ?? '';
                    }
                    $out = trim($out);
                    if ($out !== '' && !$this->isDevanagari($out)) {
                        return $out;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Ignore
        }

        return $clean;
    }

    /**
     * Convert Devanagari Hindi narration into crisp, natural Indian Cricket Hinglish.
     */
    public function hindiToHinglish(string $hindi, string $englishRef = ''): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $hindi) ?? '');
        if ($text === '') {
            return '';
        }

        // Normalize brand & Hindi danda punctuation cleanly
        $text = preg_replace('/CricApp\s*(?:dot|\.)\s*in/iu', 'CricApp.in', $text) ?? $text;
        $text = str_replace(['।', '॥'], '.', $text);

        // 1. Common cricket, English-loanword & Hindi phrasing dictionary (ordered longest-first cleanly)
        $phraseMap = [
            'बॉल-बाय-बॉल' => 'ball-by-ball',
            'व्हाइट-बॉल' => 'white-ball',
            'रेड-बॉल' => 'red-ball',
            'लाइव अपडेट्स' => 'live updates',
            'लाइव स्कोर' => 'live score',
            'मिनी-नीलामी' => 'mini-auction',
            'मिनी नीलामी' => 'mini-auction',
            'मिनी-ऑक्शन' => 'mini-auction',
            'मिनी ऑक्शन' => 'mini-auction',
            'स्ट्राइक रेट' => 'strike rate',
            'डेथ ओवर्स' => 'death overs',
            'सुपर ओवर' => 'super over',
            'रन चेज़' => 'run chase',
            'रन-चेज़' => 'run chase',
            'वर्ल्ड कप' => 'World Cup',
            'विश्व कप' => 'World Cup',
            'टी20' => 'T20',
            'टी-20' => 'T20',
            'वनडे' => 'ODI',
            'टेस्ट मैच' => 'Test match',
            'टेस्ट क्रिकेट' => 'Test cricket',
            'पावरप्ले' => 'powerplay',
            'ब्लूप्रिंट' => 'blueprint',
            'बीसीसीआई' => 'BCCI',
            'आईपीएल' => 'IPL',
            'आईसीसी' => 'ICC',
            'रोहित शर्मा' => 'Rohit Sharma',
            'विराट कोहली' => 'Virat Kohli',
            'बेन स्टोक्स' => 'Ben Stokes',
            'जसप्रीत बुमराह' => 'Jasprit Bumrah',
            'हार्दिक पंड्या' => 'Hardik Pandya',
            'शुभमन गिल' => 'Shubman Gill',
            'सूर्यकुमार यादव' => 'Suryakumar Yadav',
            'महेंद्र सिंह धोनी' => 'MS Dhoni',
            'रिषभ पंत' => 'Rishabh Pant',
            'केएल राहुल' => 'KL Rahul',
            'निलामी' => 'auction',
            'नीलामी' => 'auction',
            'ऑक्शन' => 'auction',
            'ट्रेड' => 'trade',
            'नवंबर' => 'November',
            'दिसंबर' => 'December',
            'जनवरी' => 'January',
            'अक्टूबर' => 'October',
            'अर्शदीप सिंह' => 'Arshdeep Singh',
            'अर्शदीप' => 'Arshdeep',
            'लिस्ट-ए' => 'List A',
            'लिस्ट ए' => 'List A',
            'स्विंग' => 'swing',
            'बाउंस' => 'bounce',
            'हार्ड लेंथ' => 'hard length',
            'प्लेइंग' => 'playing',
            'टॉस' => 'toss',
            'ऑलआउट' => 'all out',
            'ऑल-आउट' => 'all out',
            'डालने' => 'daalne',
            'कोच' => 'coach',
            'पिच' => 'pitch',
            'लीग' => 'league',
            'सीजन' => 'season',
            'फैंस' => 'fans',
            'फ्रेंचाइजियों' => 'franchises',
            'फ्रेंचाइजी' => 'franchise',
            'रोमांचक' => 'thrilling',
            'आक्रामक' => 'aggressive',
            'वास्तव में' => 'vastav mein',
            'बल्लेबाजी' => 'batting',
            'गेंदबाजी' => 'bowling',
            'बल्लेबाजों' => 'batsmen',
            'बल्लेबाज़' => 'batsman',
            'बल्लेबाज' => 'batsman',
            'गेंदबाजों' => 'bowlers',
            'गेंदबाज़' => 'bowler',
            'गेंदबाज' => 'bowler',
            'क्षेत्ररक्षण' => 'fielding',
            'फील्डिंग' => 'fielding',
            'व्हाइटबोर्ड' => 'whiteboard',
            'माइक्रोसेकंड' => 'microsecond',
            'बुक' => 'book',
            'विलो' => 'willow',
            'बच्चे' => 'bachche',
            'होता' => 'hota',
            'शायद' => 'shayad',
            'जीता' => 'jeeta',
            'लिखा' => 'likha',
            'बनाया' => 'banaya',
            'खिलाड़ियों' => 'players',
            'खिलाड़ी' => 'player',
            'कप्तानी' => 'captaincy',
            'कप्तान' => 'captain',
            'विकेटों' => 'wickets',
            'विकेट' => 'wicket',
            'ओवरों' => 'overs',
            'ओवर्स' => 'overs',
            'ओवर' => 'over',
            'यॉर्कर' => 'yorker',
            'बाउंड्री' => 'boundary',
            'स्टेडियम' => 'stadium',
            'टूर्नामेंट' => 'tournament',
            'मुकाबले' => 'match',
            'मुकाबला' => 'match',
            'प्रदर्शन' => 'performance',
            'रणनीति' => 'strategy',
            'विश्लेषण' => 'analysis',
            'रिपोर्ट्स' => 'reports',
            'रिपोर्ट' => 'report',
            'अपडेट्स' => 'updates',
            'अपडेट' => 'update',
            'कहानी' => 'kahani',
            'स्टोरी' => 'story',
            'क्रिकेट' => 'cricket',
            'भारतीय' => 'Indian',
            'भारत' => 'India',
            'इंग्लैंड' => 'England',
            'ऑस्ट्रेलिया' => 'Australia',
            'न्यूजीलैंड' => 'New Zealand',
            'दक्षिण अफ्रीका' => 'South Africa',
            'पाकिस्तान' => 'Pakistan',
            'श्रीलंका' => 'Sri Lanka',
            'बांग्लादेश' => 'Bangladesh',
            'अफगानिस्तान' => 'Afghanistan',
            'वेस्टइंडीज' => 'West Indies',
            'गोवा' => 'Goa',
            'मुंबई' => 'Mumbai',
            'चेन्नई' => 'Chennai',
            'बेंगलुरु' => 'Bengaluru',
            'कोलकाता' => 'Kolkata',
            'दिल्ली' => 'Delhi',
            'स्मार्ट' => 'smart',
            'सुरक्षित' => 'safe',
            'मजबूत' => 'strong',
            'शानदार' => 'shandar',
            'तूफानी' => 'toofani',
            'सटीक' => 'sateek',
            'लाइव' => 'live',
            'स्कोर' => 'score',
            'टारगेट' => 'target',
            'रिकॉर्ड' => 'record',
            'नियम' => 'rule',
            'नियमों' => 'rules',
            'रूल' => 'rule',
            'बैन' => 'ban',
            'एंट्री' => 'entry',
            'वापसी' => 'wapsi',
            'टीमों' => 'teams',
            'टीम' => 'team',
            'मैच' => 'match',
            'बॉल' => 'ball',
            'रनों' => 'runs',
            'रन' => 'runs',
            'छह' => '6',
            'तीन' => '3',
            'सालों' => 'saalon',
            'पहले' => 'pehle',
            'बावजूद' => 'baavjood',
            'क्योंकि' => 'kyunki',
            'इसलिए' => 'isliye',
            'लेकिन' => 'lekin',
            'जबकि' => 'jabki',
            'जानिए' => 'janiye',
            'समझिए' => 'samjhiye',
            'देखिए' => 'dekhiye',
            'पढ़ें' => 'padhein',
            'जुड़ें' => 'judein',
            'अभी' => 'abhi',
            'पूरी' => 'poori',
            'पूरा' => 'poora',
            'बहुत' => 'bahut',
            'सबसे' => 'sabse',
            'अधिक' => 'zyada',
            'बड़ा' => 'bada',
            'बड़ी' => 'badi',
            'क्यों' => 'kyun',
            'कैसे' => 'kaise',
            'क्या' => 'kya',
            'कौन' => 'kaun',
            'कब' => 'kab',
            'कहाँ' => 'kahan',
            'जहाँ' => 'jahan',
            'यहाँ' => 'yahan',
            'वहाँ' => 'wahan',
            'उनकी' => 'unki',
            'उनके' => 'unke',
            'उनका' => 'unka',
            'उसकी' => 'uski',
            'उसके' => 'uske',
            'उसका' => 'uska',
            'इसकी' => 'iski',
            'इसके' => 'iske',
            'इसका' => 'iska',
            'अपने' => 'apne',
            'अपनी' => 'apni',
            'अपना' => 'apna',
            'सभी' => 'sabhi',
            'आखिरी' => 'aakhiri',
            'पहली' => 'pehli',
            'पहले' => 'pehle',
            'दूसरे' => 'doosre',
            'तीसरे' => 'teesre',
            'खिलाफ' => 'khilaf',
            'दौरान' => 'dauran',
            'तुरंत' => 'turant',
            'हमेशा' => 'hamesha',
            'आज' => 'aaj',
            'कल' => 'kal',
            'सिर्फ' => 'sirf',
            'बल्कि' => 'balki',
            'साथ' => 'saath',
            'बाद' => 'baad',
            'तक' => 'tak',
            'लिए' => 'liye',
            'और' => 'aur',
            'या' => 'ya',
            'में' => 'mein',
            'पर' => 'par',
            'से' => 'se',
            'को' => 'ko',
            'का' => 'ka',
            'की' => 'ki',
            'के' => 'ke',
            'ने' => 'ne',
            'है' => 'hai',
            'हैं' => 'hain',
            'था' => 'tha',
            'थे' => 'the',
            'थी' => 'thi',
            'हो' => 'ho',
            'ही' => 'hi',
            'भी' => 'bhi',
            'नहीं' => 'nahi',
            'ना' => 'na',
            'तो' => 'toh',
            'इस' => 'is',
            'उस' => 'us',
            'ये' => 'ye',
            'यह' => 'yeh',
            'वे' => 've',
            'वह' => 'woh',
            'एक' => 'ek',
            'दो' => 'do',
            'जो' => 'jo',
            'जब' => 'jab',
            'तब' => 'tab',
            'अब' => 'ab',
        ];

        // Longest keys first so multi-word phrases replace cleanly before single tokens
        uksort($phraseMap, static fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($phraseMap as $hi => $hn) {
            $text = preg_replace('/(?<![\p{Devanagari}])' . preg_quote($hi, '/') . '(?![\p{Devanagari}])/u', $hn, $text) ?? $text;
        }

        // Collect ALL English reference tokens >= 3 chars so transliterated loanwords & proper nouns stay crisp
        $englishProper = [];
        $englishLoanwords = [];
        if ($englishRef !== '') {
            preg_match_all('/\b[A-Z][A-Za-z0-9\-\/]{1,24}\b/', $englishRef, $matches);
            foreach ($matches[0] ?? [] as $tok) {
                $englishProper[strtolower($tok)] = $tok;
            }
            preg_match_all('/\b[A-Za-z][A-Za-z0-9\-]{3,24}\b/', $englishRef, $allMatches);
            foreach ($allMatches[0] ?? [] as $tok) {
                $englishLoanwords[strtolower($tok)] = $tok;
            }
        }

        $tokens = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $outTokens = [];

        foreach ($tokens as $tok) {
            // Separate punctuation cleanly (include \p{M} so trailing Devanagari matras stay inside $core)
            if (!preg_match('/^([^\p{L}\p{M}\p{N}]*)(.*?)([^\p{L}\p{M}\p{N}]*)$/u', $tok, $m)) {
                $outTokens[] = $tok;
                continue;
            }
            $lead = $m[1];
            $core = $m[2];
            $trail = $m[3];

            if ($core === '') {
                $outTokens[] = $tok;
                continue;
            }

            $wasDevanagari = $this->isDevanagari($core);
            if ($wasDevanagari) {
                $roman = preg_replace_callback(
                    '/[\x{0900}-\x{097F}]+/u',
                    fn ($dm) => $this->transliterateDevanagariCore($dm[0]),
                    $core
                ) ?? $core;
            } else {
                $roman = $core;
            }

            // Restore exact proper noun & loanword spelling from English reference via strict phonetic matching
            $lower = strtolower($roman);
            if (isset($englishProper[$lower])) {
                $roman = $englishProper[$lower];
            } elseif ($wasDevanagari && strlen($lower) >= 4 && !empty($englishLoanwords)) {
                $romanSkel = $this->consonantSkeleton($lower);
                foreach ($englishLoanwords as $engLower => $engOrig) {
                    if ($lower[0] !== $engLower[0] && !($lower[0] === 'p' && $engLower[0] === 'f')) {
                        continue;
                    }
                    $engClean = rtrim($engLower, 's');
                    $engSkel = $this->consonantSkeleton($engLower);
                    $engCleanSkel = $this->consonantSkeleton($engClean);
                    similar_text($lower, $engLower, $pct);
                    if (
                        (strlen($romanSkel) >= 5 && ($romanSkel === $engSkel || $romanSkel === $engCleanSkel)) ||
                        ($pct >= 80.0 && abs(strlen($engLower) - strlen($lower)) <= 2)
                    ) {
                        $roman = isset($englishProper[$engLower]) ? $engOrig : strtolower($engOrig);
                        break;
                    }
                }
            }

            $outTokens[] = $lead . $roman . $trail;
        }

        $result = trim(preg_replace('/\s+/u', ' ', implode(' ', $outTokens)) ?? '');
        // Clean repeated spaces before punctuation & capitalize sentence starts
        $result = preg_replace('/\s+([,\.\!\?\:])/', '$1', $result) ?? $result;
        $result = preg_replace_callback('/(?:^|[.!?]\s+)([a-z])/', static fn ($m) => strtoupper($m[0]), $result) ?? $result;

        return trim($result);
    }

    private function consonantSkeleton(string $word): string
    {
        $w = strtolower(preg_replace('/[^a-z]/', '', $word) ?? '');
        $w = str_replace(['chh', 'ch', 'sh', 'ph', 'ck', 'qu', 'oo', 'ee'], ['X', 'X', 'S', 'f', 'k', 'k', 'u', 'i'], $w);
        $w = strtr($w, ['v' => 'w', 'c' => 'k', 'q' => 'k', 'z' => 'j']);
        if ($w === '') {
            return '';
        }
        $first = $w[0];
        $rest = preg_replace('/[aeiouyh]/', '', substr($w, 1)) ?? '';
        return preg_replace('/(.)\1+/', '$1', $first . $rest) ?? ($first . $rest);
    }

    private function transliterateDevanagariCore(string $word): string
    {
        $word = str_replace(['क्ष', 'त्र', 'ज्ञ', 'श्र'], ['ksh', 'tr', 'gy', 'shr'], $word);

        $map = [
            'अ' => 'a', 'आ' => 'aa', 'इ' => 'i', 'ई' => 'i', 'उ' => 'u', 'ऊ' => 'oo',
            'ए' => 'e', 'ऐ' => 'ai', 'ओ' => 'o', 'औ' => 'au', 'ऋ' => 'ri', 'ऑ' => 'o', 'ऍ' => 'e',
            'क' => 'k', 'ख' => 'kh', 'ग' => 'g', 'घ' => 'gh', 'ङ' => 'ng',
            'च' => 'ch', 'छ' => 'chh', 'ज' => 'j', 'झ' => 'jh', 'ञ' => 'ny',
            'ट' => 't', 'ठ' => 'th', 'ड' => 'd', 'ढ' => 'dh', 'ण' => 'n',
            'त' => 't', 'थ' => 'th', 'द' => 'd', 'ध' => 'dh', 'न' => 'n',
            'प' => 'p', 'फ' => 'ph', 'ब' => 'b', 'भ' => 'bh', 'म' => 'm',
            'य' => 'y', 'र' => 'r', 'ल' => 'l', 'व' => 'v', 'श' => 'sh',
            'ष' => 'sh', 'स' => 's', 'ह' => 'h',
            'क़' => 'q', 'ख़' => 'kh', 'ग़' => 'gh', 'ज़' => 'z', 'ड़' => 'd', 'ढ़' => 'dh', 'फ़' => 'f',
            'ा' => 'a', 'ि' => 'i', 'ी' => 'i', 'ु' => 'u', 'ू' => 'oo',
            'े' => 'e', 'ै' => 'ai', 'ो' => 'o', 'ौ' => 'au', 'ृ' => 'ri', 'ॉ' => 'o', 'ॅ' => 'e',
            'ं' => 'n', 'ँ' => 'n', 'ः' => 'h', '्' => '', '़' => '',
        ];

        $consonants = ['क','ख','ग','घ','ङ','च','छ','ज','झ','ञ','ट','ठ','ड','ढ','ण','त','थ','द','ध','न','प','फ','ब','भ','म','य','र','ल','व','श','ष','स','ह','क़','ख़','ग़','ज़','ड़','ढ़','फ़'];
        $vowelsOrMatras = ['ा','ि','ी','ु','ू','े','ै','ो','ौ','ृ','ॉ','ॅ','्','़'];

        $chars = mb_str_split($word);
        $len = count($chars);
        $res = '';

        for ($i = 0; $i < $len; $i++) {
            $c = $chars[$i];
            $next = ($i + 1 < $len) ? $chars[$i + 1] : '';
            $isCons = in_array($c, $consonants, true);
            $nextIsVowelMark = in_array($next, $vowelsOrMatras, true);

            if (isset($map[$c])) {
                $res .= $map[$c];
                // Add inherent 'a' inside word before next consonant or anusvara (e.g. santulan, mana)
                if ($isCons && !$nextIsVowelMark && $i < $len - 1) {
                    $res .= 'a';
                }
            } else {
                $res .= $c;
            }
        }

        return $res;
    }

    private function buildSocialCaption(Article $article, string $title, string $excerpt): string
    {
        $tags = array_filter(array_map('trim', explode(',', (string) ($article->tags ?? ''))));
        $hashtags = ['#Cricket', '#CricApp', '#CricketReels', '#CricketNews'];

        foreach (array_slice($tags, 0, 5) as $tag) {
            $slugTag = preg_replace('/[^A-Za-z0-9]/', '', ucwords($tag));
            if ($slugTag !== '' && strlen($slugTag) <= 28) {
                $hashtags[] = '#' . $slugTag;
            }
        }

        $hashtags = array_values(array_unique($hashtags));
        $summaryLine = $excerpt !== '' ? $this->smartTrimText($excerpt, 140) : 'Full analysis & live updates inside.';

        return "{$title}\n\n{$summaryLine}\n\nRead full breakdown on CricApp.in:\n" .
            route('articles.show', $article->slug) .
            "\n\n" . implode(' ', $hashtags);
    }
}
