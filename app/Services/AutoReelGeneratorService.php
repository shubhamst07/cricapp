<?php

namespace App\Services;

use App\Jobs\Render3DReelJob;
use App\Models\Article;
use App\Models\CricketMatch;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AutoReelGeneratorService
{
    /**
     * Generate a complete reel from any cricket content source.
     *
     * @param  array  $input  [
     *                        'source_type' => 'article'|'match'|'topic'|'custom',
     *                        'source_id' => int|null,
     *                        'topic' => string|null,
     *                        'shot_type' => 'cover_drive'|'pull_shot'|'straight_drive'|'cut_shot'|'slog_sweep'|'auto',
     *                        'duration' => int (seconds, 15-60),
     *                        'style' => 'cinematic'|'educational'|'highlight'|'analysis',
     *                        'language' => 'hi'|'en'|'hinglish',
     *                        'voice' => string (TTS voice ID),
     *                        'auto_publish' => bool,
     *                        'platforms' => ['instagram', 'youtube'],
     *                        ]
     */
    public function generateReel(array $input): array
    {
        $jobId = 'reel_'.Str::uuid()->toString();

        try {
            // 1. RESOLVE CONTENT SOURCE
            $content = $this->resolveContent($input);

            // 2. GENERATE SCRIPT & STORYBOARD
            $script = $this->generateScript($content, $input);

            // 3. PLAN 3D SCENES
            $scenes = $this->planScenes($script, $input);

            // 4. GENERATE VOICEOVER
            $voiceover = $this->generateVoiceover($script, $input);

            // 5. RENDER VIDEO (async via queue)
            $renderJob = $this->queueRender($jobId, $scenes, $voiceover, $input);

            // 6. PREPARE SOCIAL METADATA
            $socialMeta = $this->prepareSocialMeta($script, $content, $input);

            return [
                'status' => 'queued',
                'job_id' => $jobId,
                'render_job_id' => $renderJob['id'] ?? null,
                'estimated_time' => $renderJob['estimated_seconds'] ?? 120,
                'script' => $script,
                'scenes' => $scenes,
                'voiceover' => $voiceover,
                'social_meta' => $socialMeta,
                'content_source' => $content,
            ];

        } catch (\Throwable $e) {
            Log::error('AutoReelGenerator failed', [
                'job_id' => $jobId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'status' => 'error',
                'job_id' => $jobId,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Resolve content from various sources.
     */
    private function resolveContent(array $input): array
    {
        $sourceType = $input['source_type'] ?? 'topic';

        switch ($sourceType) {
            case 'article':
                $article = Article::findOrFail($input['source_id']);

                return [
                    'type' => 'article',
                    'title' => $article->title,
                    'excerpt' => $article->excerpt,
                    'content' => $article->content,
                    'content_hi' => $article->content_hi,
                    'content_hinglish' => $article->content_hinglish,
                    'category' => $article->category,
                    'featured_image' => $article->featured_image,
                    'slug' => $article->slug,
                    'match_data' => $this->extractMatchData($article),
                ];

            case 'match':
                $match = CricketMatch::with(['teamA', 'teamB', 'venue', 'innings.players'])->findOrFail($input['source_id']);

                return [
                    'type' => 'match',
                    'title' => $match->teamA->name.' vs '.$match->teamB->name,
                    'excerpt' => $match->status_text ?? 'Live match update',
                    'content' => $this->matchToNarrative($match),
                    'match_data' => $this->matchToData($match),
                    'venue' => $match->venue->name ?? '',
                    'date' => $match->match_date?->format('d M Y'),
                ];

            case 'topic':
                return $this->generateTopicContent($input['topic'] ?? 'Cricket Tips');

            case 'custom':
                return [
                    'type' => 'custom',
                    'title' => $input['custom_title'] ?? 'Cricket Update',
                    'excerpt' => $input['custom_excerpt'] ?? '',
                    'content' => $input['custom_content'] ?? '',
                    'match_data' => $input['match_data'] ?? [],
                ];

            default:
                throw new \InvalidArgumentException("Unknown source_type: {$sourceType}");
        }
    }

    /**
     * Generate script & storyboard from content.
     */
    private function generateScript(array $content, array $input): array
    {
        $style = $input['style'] ?? 'highlight';
        $duration = $input['duration'] ?? 30;
        $language = $input['language'] ?? 'hinglish';
        $shotType = $input['shot_type'] ?? 'auto';

        // AUTO-DETECT shot type from content if not explicitly set
        if ($shotType === 'auto') {
            $shotType = $this->detectBestShotType($content, $style);
            $input['shot_type'] = $shotType; // Store for later use
        }

        // Calculate slides based on duration (5-6 seconds per slide)
        $slideCount = max(3, min(8, (int) ($duration / 5)));

        // Use AI/LLM to generate script (with fallback to template)
        $script = $this->generateScriptWithAI($content, $style, $slideCount, $language, $shotType);

        if (! $script) {
            $script = $this->generateScriptTemplate($content, $style, $slideCount, $language, $shotType);
        }

        // Ensure detected shot type is in script
        $script['detected_shot_type'] = $shotType;

        return $script;
    }

    /**
     * Generate script using AI (Gemini/Claude/GPT via API).
     */
    private function generateScriptWithAI(array $content, string $style, int $slides, string $language, string $shotType): ?array
    {
        $apiKey = config('services.ai.gemini_key') ?? config('services.ai.openai_key');

        if (! $apiKey) {
            return null;
        }

        $prompt = $this->buildScriptPrompt($content, $style, $slides, $language, $shotType);

        try {
            $response = Http::timeout(30)->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key='.$apiKey, [
                'contents' => [[
                    'parts' => [['text' => $prompt]],
                ]],
                'generationConfig' => [
                    'temperature' => 0.7,
                    'maxOutputTokens' => 2048,
                    'responseMimeType' => 'application/json',
                ],
            ]);

            if ($response->successful()) {
                $json = $response->json('candidates.0.content.parts.0.text');

                return json_decode($json, true);
            }
        } catch (\Throwable $e) {
            Log::warning('AI script generation failed', ['error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * Build AI prompt for script generation.
     */
    private function buildScriptPrompt(array $content, string $style, int $slides, string $language, string $shotType): string
    {
        $shotGuidance = $shotType !== 'auto'
            ? "Feature the **{$shotType}** shot prominently in the animation."
            : 'Choose the most dramatic shot type for each slide.';

        $category = $content['category'] ?? 'General';
        $matchData = json_encode($content['match_data'] ?? []);
        $duration = $slides * 5; // Approximate duration

        return "You are a cricket content director creating a **{$duration}-second vertical Reel/Short (9:16)**.\n\n".
            "**CONTENT SOURCE:**\n".
            "- Title: {$content['title']}\n".
            "- Excerpt: {$content['excerpt']}\n".
            "- Full Content: {$content['content']}\n".
            "- Category: {$category}\n".
            "- Match Data: {$matchData}\n\n".
            "**REQUIREMENTS:**\n".
            "- Style: {$style} (cinematic|educational|highlight|analysis)\n".
            "- Language: {$language} (hi|en|hinglish)\n".
            "- Slides: {$slides} (each 5-6 seconds)\n".
            "- {$shotGuidance}\n".
            "- Output: JSON only, no markdown\n\n".
            "**JSON STRUCTURE:**\n".
            '{
  "title": "Catchy Reel Title (max 60 chars)",
  "theme": "stadium|crimson|pitch",
  "voice": "hi-IN-MadhurNeural|hi-IN-SwaraNeural|en-IN-PrabhatNeural|en-IN-NeerjaNeural",
  "slides": [
    {
      "index": 0,
      "badge": "UPPERCASE BADGE (max 24 chars)",
      "headline": "Main headline (max 78 chars)",
      "subtext": "Supporting text (max 115 chars)",
      "narration_en": "English voiceover script (max 285 chars)",
      "narration_hi": "Hindi voiceover script (max 285 chars)",
      "narration_hinglish": "Hinglish voiceover script (max 285 chars)",
      "shot_type": "cover_drive|pull_shot|straight_drive|cut_shot|slog_sweep|bowling|fielding|celebration",
      "camera_angle": "main|side|batsman_pov|high|drone",
      "duration": 5.5,
      "visual_cues": ["ball_trajectory", "bat_swing", "dust_particles", "boundary_rope", "crowd_cheer"],
      "text_overlay": "Key stat/quote for screen"
    }
  ],
  "social_caption": "Full caption with hashtags for Instagram/YouTube",
  "hashtags": ["#Cricket", "#CricApp", "#Reels"],
  "cta": "Follow @CricApp for live scores!"
}';
    }

    /**
     * Template-based script generation (fallback).
     */
    private function generateScriptTemplate(array $content, string $style, int $slides, string $language, string $shotType): array
    {
        $templates = [
            'highlight' => $this->highlightTemplate($content, $slides, $shotType),
            'educational' => $this->educationalTemplate($content, $slides, $shotType),
            'analysis' => $this->analysisTemplate($content, $slides, $shotType),
            'cinematic' => $this->cinematicTemplate($content, $slides, $shotType),
        ];

        $template = $templates[$style] ?? $templates['highlight'];

        return [
            'title' => $template['title'],
            'theme' => $template['theme'],
            'voice' => $this->selectVoice($language),
            'slides' => $template['slides'],
            'social_caption' => $template['caption'],
            'hashtags' => $template['hashtags'],
            'cta' => $template['cta'],
        ];
    }

    /**
     * Highlight reel template.
     */
    private function highlightTemplate(array $content, int $slides, string $shotType): array
    {
        $matchData = $content['match_data'] ?? [];
        $keyMoments = $matchData['key_moments'] ?? [];

        $slideData = [];
        $shotTypes = ['cover_drive', 'pull_shot', 'straight_drive', 'cut_shot', 'slog_sweep'];

        for ($i = 0; $i < $slides; $i++) {
            $shot = $shotType !== 'auto' ? $shotType : $shotTypes[$i % count($shotTypes)];
            $moment = $keyMoments[$i] ?? null;

            $slideData[] = [
                'index' => $i,
                'badge' => $this->getBadge($i, $slides, 'highlight'),
                'headline' => $moment['headline'] ?? $this->getHeadline($content, $i),
                'subtext' => $moment['description'] ?? $this->getSubtext($content, $i),
                'narration_en' => $this->buildNarration($content, $i, 'en'),
                'narration_hi' => $this->buildNarration($content, $i, 'hi'),
                'narration_hinglish' => $this->buildNarration($content, $i, 'hinglish'),
                'shot_type' => $shot,
                'camera_angle' => $this->getCameraAngle($shot, $i),
                'duration' => 5.5,
                'visual_cues' => $this->getVisualCues($shot),
                'text_overlay' => $this->getTextOverlay($matchData, $i),
            ];
        }

        return [
            'title' => $content['title'],
            'theme' => 'stadium',
            'slides' => $slideData,
            'caption' => $this->buildHighlightCaption($content),
            'hashtags' => ['#Cricket', '#Highlights', '#CricApp', '#CricketReels'],
            'cta' => 'Watch full highlights on CricApp.in!',
        ];
    }

    /**
     * Educational/tips template.
     */
    private function educationalTemplate(array $content, int $slides, string $shotType): array
    {
        $tips = $this->extractTips($content);

        $slideData = [];
        for ($i = 0; $i < $slides; $i++) {
            $tip = $tips[$i] ?? ['title' => 'Cricket Tip', 'detail' => 'Practice makes perfect'];
            $shot = $shotType !== 'auto' ? $shotType : 'cover_drive';

            $slideData[] = [
                'index' => $i,
                'badge' => 'TIP '.($i + 1),
                'headline' => $tip['title'],
                'subtext' => $tip['detail'],
                'narration_en' => $tip['detail'],
                'narration_hi' => $this->translateToHindi($tip['detail']),
                'narration_hinglish' => $this->toHinglish($tip['detail']),
                'shot_type' => $shot,
                'camera_angle' => $i === 0 ? 'main' : 'side',
                'duration' => 6.0,
                'visual_cues' => ['technique_focus', 'slow_motion', 'annotation_arrows'],
                'text_overlay' => $tip['title'],
            ];
        }

        return [
            'title' => $content['title'],
            'theme' => 'pitch',
            'slides' => $slideData,
            'caption' => $this->buildEducationalCaption($content),
            'hashtags' => ['#CricketTips', '#LearnCricket', '#CricApp', '#CricketCoaching'],
            'cta' => 'Save this tip! Follow for more.',
        ];
    }

    /**
     * Analysis template.
     */
    private function analysisTemplate(array $content, int $slides, string $shotType): array
    {
        $analysisPoints = $this->extractAnalysisPoints($content);

        $slideData = [];
        for ($i = 0; $i < $slides; $i++) {
            $point = $analysisPoints[$i] ?? ['title' => 'Analysis', 'detail' => 'Key tactical insight'];
            $shot = $shotType !== 'auto' ? $shotType : 'bowling';

            $slideData[] = [
                'index' => $i,
                'badge' => $i === 0 ? 'ANALYSIS' : 'INSIGHT '.$i,
                'headline' => $point['title'],
                'subtext' => $point['detail'],
                'narration_en' => $point['detail'],
                'narration_hi' => $this->translateToHindi($point['detail']),
                'narration_hinglish' => $this->toHinglish($point['detail']),
                'shot_type' => $shot,
                'camera_angle' => 'high',
                'duration' => 6.5,
                'visual_cues' => ['tactical_board', 'field_placement', 'wagon_wheel', 'pitch_map'],
                'text_overlay' => $point['title'],
            ];
        }

        return [
            'title' => $content['title'],
            'theme' => 'crimson',
            'slides' => $slideData,
            'caption' => $this->buildAnalysisCaption($content),
            'hashtags' => ['#CricketAnalysis', '#Tactics', '#CricApp', '#CricketIQ'],
            'cta' => 'Agree? Comment your take!',
        ];
    }

    /**
     * Cinematic template.
     */
    private function cinematicTemplate(array $content, int $slides, string $shotType): array
    {
        $shotTypes = ['cover_drive', 'pull_shot', 'straight_drive', 'cut_shot', 'slog_sweep'];

        $slideData = [];
        for ($i = 0; $i < $slides; $i++) {
            $shot = $shotType !== 'auto' ? $shotType : $shotTypes[$i % count($shotTypes)];

            $slideData[] = [
                'index' => $i,
                'badge' => $this->getCinematicBadge($i, $slides),
                'headline' => $this->getCinematicHeadline($content, $i),
                'subtext' => $this->getCinematicSubtext($content, $i),
                'narration_en' => $this->buildCinematicNarration($content, $i, 'en'),
                'narration_hi' => $this->buildCinematicNarration($content, $i, 'hi'),
                'narration_hinglish' => $this->buildCinematicNarration($content, $i, 'hinglish'),
                'shot_type' => $shot,
                'camera_angle' => $this->getCinematicCamera($i, $slides),
                'duration' => 5.0,
                'visual_cues' => $this->getCinematicCues($shot, $i),
                'text_overlay' => '',
            ];
        }

        return [
            'title' => $content['title'],
            'theme' => 'stadium',
            'slides' => $slideData,
            'caption' => $this->buildCinematicCaption($content),
            'hashtags' => ['#CricketCinematic', '#CricketArt', '#CricApp', '#Reels'],
            'cta' => 'Feel the game. Follow CricApp.',
        ];
    }

    /**
     * Plan 3D scenes for each slide.
     */
    private function planScenes(array $script, array $input): array
    {
        $scenes = [];

        foreach ($script['slides'] as $slide) {
            $scenes[] = [
                'slide_index' => $slide['index'],
                'shot_type' => $slide['shot_type'],
                'camera_angle' => $slide['camera_angle'],
                'duration' => $slide['duration'],
                'animation_params' => $this->getAnimationParams($slide['shot_type'], $slide['camera_angle']),
                'visual_cues' => $slide['visual_cues'],
                'text_overlay' => $slide['text_overlay'],
                'narration' => $slide['narration_'.($input['language'] ?? 'hinglish')],
                'transition' => $slide['index'] === 0 ? 'fade_in' : 'cut',
            ];
        }

        return [
            'scenes' => $scenes,
            'total_duration' => array_sum(array_column($scenes, 'duration')),
            'resolution' => '720x1280',
            'fps' => 30,
            'format' => 'mp4',
            'codec' => 'h264',
        ];
    }

    /**
     * Get animation parameters for Blender/Three.js.
     */
    private function getAnimationParams(string $shotType, string $cameraAngle): array
    {
        $params = [
            'cover_drive' => [
                'ball_start' => [0, -9, 1.8],
                'ball_bounce' => [0.2, -0.5, 0.1],
                'ball_contact' => [1.5, 1.0, 0.6],
                'ball_boundary' => [8, 5, 0.05],
                'bat_swing' => 'cover_drive',
                'bat_contact_frame' => 28,
                'particles' => ['dust_at_bounce', 'boundary_celebration'],
            ],
            'pull_shot' => [
                'ball_start' => [0, -9, 1.8],
                'ball_bounce' => [0, -3, 1.5],
                'ball_contact' => [-2.5, 1, 1.0],
                'ball_boundary' => [-8, 3, 0.05],
                'bat_swing' => 'pull_shot',
                'bat_contact_frame' => 30,
                'particles' => ['dust_at_bounce', 'boundary_celebration'],
            ],
            'straight_drive' => [
                'ball_start' => [0, -9, 1.8],
                'ball_bounce' => [0, -2, 0.5],
                'ball_contact' => [0, 3, 0.6],
                'ball_boundary' => [0, 12, 0.05],
                'bat_swing' => 'straight_drive',
                'bat_contact_frame' => 28,
                'particles' => ['dust_at_bounce', 'boundary_celebration'],
            ],
            'cut_shot' => [
                'ball_start' => [0, -9, 1.8],
                'ball_bounce' => [0.5, -4, 1.0],
                'ball_contact' => [3.5, 1, 0.8],
                'ball_boundary' => [9, 2, 0.05],
                'bat_swing' => 'cut_shot',
                'bat_contact_frame' => 29,
                'particles' => ['dust_at_bounce', 'boundary_celebration'],
            ],
            'slog_sweep' => [
                'ball_start' => [0, -9, 1.8],
                'ball_bounce' => [0, -3, 1.2],
                'ball_contact' => [-2, 2, 2.5],
                'ball_boundary' => [-6, 8, 5],
                'bat_swing' => 'slog_sweep',
                'bat_contact_frame' => 30,
                'particles' => ['dust_at_bounce', 'boundary_celebration', 'six_particles'],
            ],
            'bowling' => [
                'ball_start' => [0, -10, 2],
                'ball_release' => [0, -7, 1.8],
                'ball_bounce' => [0.1, -0.5, 0.1],
                'ball_stumps' => [0, 10, 0.5],
                'bat_swing' => 'none',
                'particles' => ['dust_at_bounce', 'stump_cam'],
            ],
            'fielding' => [
                'ball_start' => [5, 5, 2],
                'ball_catch' => [2, 2, 1.8],
                'bat_swing' => 'none',
                'particles' => ['catch_glow', 'appeal_animation'],
            ],
            'celebration' => [
                'bat_swing' => 'none',
                'particles' => ['fireworks', 'confetti', 'team_huddle'],
            ],
        ];

        $base = $params[$shotType] ?? $params['cover_drive'];
        $base['camera'] = $this->getCameraParams($cameraAngle);

        return $base;
    }

    /**
     * Camera parameters.
     */
    private function getCameraParams(string $angle): array
    {
        return [
            'main' => ['position' => [0, -15, 8], 'target' => [0, 0, 1], 'fov' => 45],
            'side' => ['position' => [8, -5, 5], 'target' => [2, 1, 1], 'fov' => 40],
            'batsman_pov' => ['position' => [-5, 0, 3], 'target' => [0, 2, 1], 'fov' => 50],
            'high' => ['position' => [0, -25, 15], 'target' => [0, 5, 1], 'fov' => 35],
            'drone' => ['position' => [0, 0, 40], 'target' => [0, 0, 0], 'fov' => 60],
        ][$angle] ?? ['position' => [0, -15, 8], 'target' => [0, 0, 1], 'fov' => 45];
    }

    /**
     * Generate voiceover via TTS.
     */
    private function generateVoiceover(array $script, array $input): array
    {
        $voice = $input['voice'] ?? $script['voice'] ?? 'hi-IN-MadhurNeural';
        $language = $input['language'] ?? 'hinglish';

        $fullText = '';
        foreach ($script['slides'] as $slide) {
            $key = 'narration_'.$language;
            if (isset($slide[$key]) && $slide[$key]) {
                $fullText .= $slide[$key].' ';
            }
        }

        // Call TTS service (Edge TTS / Google TTS / Score Engine)
        $audioUrl = $this->callTTS($fullText, $voice);

        // Also generate per-slide audio for precise sync
        $slideAudios = [];
        foreach ($script['slides'] as $slide) {
            $key = 'narration_'.$language;
            $text = $slide[$key] ?? '';
            if ($text) {
                $slideAudios[] = [
                    'slide_index' => $slide['index'],
                    'text' => $text,
                    'audio_url' => $this->callTTS($text, $voice),
                    'duration' => $this->estimateAudioDuration($text),
                ];
            }
        }

        return [
            'full_audio_url' => $audioUrl,
            'slide_audios' => $slideAudios,
            'voice' => $voice,
            'language' => $language,
            'total_duration' => array_sum(array_column($slideAudios, 'duration')),
        ];
    }

    /**
     * Call TTS API.
     */
    private function callTTS(string $text, string $voice): string
    {
        // Try score-engine first
        $engineUrl = rtrim(config('services.cricket.local_url', 'http://127.0.0.1:6020'), '/');

        try {
            $response = Http::timeout(15)->post($engineUrl.'/tts', [
                'text' => $text,
                'voice' => $voice,
            ]);

            if ($response->successful() && ! empty($response->json('audio_base64'))) {
                // Save to storage and return URL
                return $this->saveBase64Audio($response->json('audio_base64'));
            }
        } catch (\Throwable $e) {
            // Fall through to Google TTS
        }

        // Fallback: Google Translate TTS
        return $this->googleTTS($text, $voice);
    }

    /**
     * Google Translate TTS fallback.
     */
    private function googleTTS(string $text, string $voice): string
    {
        $isHindi = Str::startsWith($voice, 'hi-');
        $lang = $isHindi ? 'hi' : 'en-IN';

        $chunks = $this->splitText($text, 180);
        $audioFiles = [];

        foreach ($chunks as $chunk) {
            $url = 'https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl='.$lang.'&q='.urlencode($chunk);
            $audioFiles[] = $url; // In production, download and concatenate
        }

        return $audioFiles[0] ?? '';
    }

    /**
     * Queue render job.
     */
    private function queueRender(string $jobId, array $scenes, array $voiceover, array $input): array
    {
        // Dispatch to queue (Blender headless render)
        Render3DReelJob::dispatch($jobId, $scenes, $voiceover, $input);

        return [
            'id' => 'render_'.Str::uuid()->toString(),
            'status' => 'queued',
            'estimated_seconds' => 120,
            'priority' => 'normal',
        ];
    }

    /**
     * Prepare social media metadata.
     */
    private function prepareSocialMeta(array $script, array $content, array $input): array
    {
        return [
            'instagram' => [
                'caption' => $script['social_caption'],
                'hashtags' => $script['hashtags'],
                'cover_frame' => 0, // First frame as cover
                'aspect_ratio' => '9:16',
            ],
            'youtube' => [
                'title' => $script['title'],
                'description' => $script['social_caption']."\n\n".$script['cta'],
                'tags' => $script['hashtags'],
                'privacy' => $input['privacy'] ?? 'public',
                'category' => 'Sports',
                'shorts' => true,
            ],
            'common' => [
                'title' => $script['title'],
                'description' => $script['social_caption'],
                'thumbnail_time' => 1.5,
            ],
        ];
    }

    // ========== HELPER METHODS ==========

    private function extractMatchData(Article $article): array
    {
        // Parse match data from article content
        return [
            'teams' => [],
            'venue' => '',
            'key_moments' => [],
            'scorecard' => [],
        ];
    }

    private function matchToNarrative(CricketMatch $match): string
    {
        $narrative = "Match between {$match->teamA->name} and {$match->teamB->name} ";
        $narrative .= "at {$match->venue->name} on {$match->match_date?->format('d M Y')}. ";

        if ($match->innings) {
            foreach ($match->innings as $inn) {
                $narrative .= "{$inn->batting_team->name} scored {$inn->runs}/{$inn->wickets} in {$inn->overs} overs. ";
            }
        }

        return $narrative;
    }

    private function matchToData(CricketMatch $match): array
    {
        return [
            'team_a' => $match->teamA->name,
            'team_b' => $match->teamB->name,
            'venue' => $match->venue->name ?? '',
            'date' => $match->match_date?->format('d M Y'),
            'status' => $match->status,
            'result' => $match->result_text ?? '',
            'key_moments' => $this->extractKeyMoments($match),
        ];
    }

    private function extractKeyMoments(CricketMatch $match): array
    {
        // Extract from match data - boundaries, wickets, partnerships
        return [];
    }

    private function generateTopicContent(string $topic): array
    {
        $topics = [
            'cover drive technique' => [
                'title' => 'Master the Cover Drive',
                'content' => 'The cover drive is cricket\'s most elegant shot. Key points: 1) Front foot to pitch of ball, 2) Head over front knee, 3) High elbow, 4) Follow through towards cover.',
            ],
            'fast bowling tips' => [
                'title' => 'Fast Bowling Secrets',
                'content' => 'Want to bowl faster? Focus on: 1) Run-up rhythm, 2) Braced front leg, 3) Hip-shoulder separation, 4) Wrist position at release.',
            ],
            'spin bowling variations' => [
                'title' => 'Spin Bowling Variations',
                'content' => 'Master these variations: 1) Off-break, 2) Doosra, 3) Carrom ball, 4) Slider, 5) Top-spinner. Each needs different grip and wrist action.',
            ],
            'run chase strategy' => [
                'title' => 'How to Chase Like a Pro',
                'content' => 'Successful chasing: 1) Assess required rate, 2) Target weak bowlers, 3) Rotate strike early, 4) Accelerate in last 5 overs, 5) Finish with boundaries.',
            ],
        ];

        $data = $topics[strtolower($topic)] ?? [
            'title' => ucwords($topic),
            'content' => "Expert insights on {$topic}. Learn the techniques used by pros.",
        ];

        return [
            'type' => 'topic',
            'title' => $data['title'],
            'excerpt' => Str::limit($data['content'], 150),
            'content' => $data['content'],
            'match_data' => [],
        ];
    }

    private function selectVoice(string $language): string
    {
        return match ($language) {
            'hi' => 'hi-IN-MadhurNeural',
            'en' => 'en-IN-PrabhatNeural',
            default => 'hi-IN-MadhurNeural',
        };
    }

    private function getBadge(int $index, int $total, string $style): string
    {
        if ($index === 0) {
            return 'CRICKET '.strtoupper($style);
        }
        if ($index === $total - 1) {
            return 'FOLLOW CRICAPP';
        }

        return $style === 'highlight' ? 'MOMENT '.$index : strtoupper($style).' '.$index;
    }

    private function getHeadline(array $content, int $index): string
    {
        $headlines = [
            'The Game Changer',
            'Turning Point',
            'Moment of Brilliance',
            'What Happened Next',
            'The Final Twist',
        ];

        return $headlines[$index % count($headlines)];
    }

    private function getSubtext(array $content, int $index): string
    {
        return Str::limit($content['excerpt'] ?? $content['content'] ?? 'Cricket action unfolds', 115);
    }

    private function buildNarration(array $content, int $index, string $lang): string
    {
        $text = $content['excerpt'] ?? $content['content'] ?? '';

        return $this->trimForSpeech($text, 280);
    }

    private function buildCinematicNarration(array $content, int $index, string $lang): string
    {
        $phrases = [
            'en' => ['The ball kisses the bat', 'Timing is everything', 'Pure class on display', 'Poetry in motion', 'Cricket at its finest'],
            'hi' => ['बल्ले से गेंद का मिलन', 'टाइमिंग ही सब कुछ है', 'शानदार प्रदर्शन', 'गति में कविता', 'क्रिकेट का बेहतरीन नमूना'],
            'hinglish' => ['Ball bat se perfectly mila', 'Timing hi sab kuch hai', 'Poora class dikhaya', 'Poetry in motion', 'Cricket at its best'],
        ];

        return $phrases[$lang][$index % count($phrases[$lang])];
    }

    private function getCameraAngle(string $shotType, int $index): string
    {
        $angles = ['main', 'side', 'batsman_pov', 'high', 'drone'];

        return $angles[$index % count($angles)];
    }

    private function getCinematicCamera(int $index, int $total): string
    {
        if ($index === 0) {
            return 'drone';
        }
        if ($index === $total - 1) {
            return 'high';
        }

        return ['side', 'batsman_pov', 'main'][$index % 3];
    }

    private function getVisualCues(string $shotType): array
    {
        $cues = [
            'cover_drive' => ['ball_trajectory', 'bat_swing', 'dust_particles', 'boundary_rope'],
            'pull_shot' => ['ball_trajectory', 'bat_swing_horizontal', 'dust_particles', 'boundary_rope'],
            'straight_drive' => ['ball_trajectory', 'bat_swing_straight', 'dust_particles', 'bowler_reaction'],
            'cut_shot' => ['ball_trajectory', 'late_cut', 'dust_particles', 'point_fielder'],
            'slog_sweep' => ['ball_trajectory', 'big_swing', 'six_particles', 'crowd_cheer'],
            'bowling' => ['run_up', 'release_point', 'ball_spin', 'stump_cam'],
            'fielding' => ['dive_catch', 'throw', 'appeal', 'celebration'],
            'celebration' => ['team_huddle', 'fireworks', 'confetti', 'bat_raise'],
        ];

        return $cues[$shotType] ?? $cues['cover_drive'];
    }

    private function getCinematicCues(string $shotType, int $index): array
    {
        $base = $this->getVisualCues($shotType);
        $cinematic = ['slow_motion', 'dramatic_lighting', 'particle_trails', 'motion_blur'];

        return array_merge($base, array_slice($cinematic, 0, 2));
    }

    private function getCinematicBadge(int $index, int $total): string
    {
        if ($index === 0) {
            return 'CRICKET CINEMATIC';
        }
        if ($index === $total - 1) {
            return 'FEEL THE GAME';
        }
        $badges = ['THE SHOT', 'THE MOMENT', 'THE ART', 'PURE CLASS'];

        return $badges[$index % count($badges)];
    }

    private function getCinematicHeadline(array $content, int $index): string
    {
        $headlines = [
            'When Bat Meets Ball Perfectly',
            'Timing Is Everything',
            'Poetry In Motion',
            'The Sound Of Sweet Contact',
            'Cricket At Its Finest',
        ];

        return $headlines[$index % count($headlines)];
    }

    private function getCinematicSubtext(array $content, int $index): string
    {
        $subtexts = [
            'Every great shot tells a story of patience and precision',
            'The milliseconds that separate good from legendary',
            'Where technique becomes art and power meets grace',
            'The sound that echoes through the stadium',
            'Moments like these define why we love this game',
        ];

        return $subtexts[$index % count($subtexts)];
    }

    private function getCinematicNarration(array $content, int $index, string $lang): string
    {
        $phrases = [
            'en' => ['The ball kisses the bat', 'Timing is everything', 'Pure class on display', 'Poetry in motion', 'Cricket at its finest'],
            'hi' => ['बल्ले से गेंद का मिलन', 'टाइमिंग ही सब कुछ है', 'शानदार प्रदर्शन', 'गति में कविता', 'क्रिकेट का बेहतरीन नमूना'],
            'hinglish' => ['Ball bat se perfectly mila', 'Timing hi sab kuch hai', 'Poora class dikhaya', 'Poetry in motion', 'Cricket at its best'],
        ];

        return $phrases[$lang][$index % count($phrases[$lang])];
    }

    private function getTextOverlay(array $matchData, int $index): string
    {
        $overlays = [
            'RUNS: '.($matchData['scorecard'][0]['runs'] ?? '---'),
            'WICKETS: '.($matchData['scorecard'][0]['wickets'] ?? '---'),
            'OVERS: '.($matchData['scorecard'][0]['overs'] ?? '---'),
            'RR: '.($matchData['scorecard'][0]['run_rate'] ?? '---'),
            'TARGET: '.($matchData['target'] ?? '---'),
        ];

        return $overlays[$index % count($overlays)];
    }

    private function extractTips(array $content): array
    {
        // Parse tips from content
        return [
            ['title' => 'Perfect Grip', 'detail' => 'Hold bat with top hand firm, bottom hand relaxed. V-shape between thumb and index finger.'],
            ['title' => 'Footwork First', 'detail' => 'Move feet to pitch of ball. Front foot forward for drives, back foot for cuts/pulls.'],
            ['title' => 'Head Position', 'detail' => 'Head over front knee at contact. Eyes level, watch ball onto bat.'],
            ['title' => 'High Backlift', 'detail' => 'High backlift = more power. But control matters more. Practice both.'],
            ['title' => 'Follow Through', 'detail' => 'Complete the shot. Bat finishes high for drives, across body for pulls.'],
        ];
    }

    private function extractAnalysisPoints(array $content): array
    {
        return [
            ['title' => 'Powerplay Dominance', 'detail' => 'Team scored 65/0 in first 6 overs. Openers targeted wide lines.'],
            ['title' => 'Middle Overs Squeeze', 'detail' => 'Spinners conceded only 5/an over. Batters couldn\'t rotate strike.'],
            ['title' => 'Death Bowling Masterclass', 'detail' => 'Yorkers at 140kph. 3 wickets in final 2 overs. Match turned.'],
            ['title' => 'Field Placement Genius', 'detail' => 'Captain set trap at deep midwicket. Baited the pull shot. Caught!'],
            ['title' => 'Chase Blueprint', 'detail' => 'Targeted 10/an over. 4 overs left, needed 36. Finished with 2 balls spare.'],
        ];
    }

    private function buildHighlightCaption(array $content): string
    {
        return "{$content['title']} 🏏\n\n".
               'Relive the best moments from this epic encounter! '.
               "From stunning boundaries to game-changing wickets.\n\n".
               "📊 Full scorecard & ball-by-ball: CricApp.in\n".
               '🔔 Follow for live match updates!';
    }

    private function buildEducationalCaption(array $content): string
    {
        return "🎓 Cricket Masterclass: {$content['title']}\n\n".
               'Level up your game with these pro techniques. '.
               "Save this reel for your next net session!\n\n".
               "💡 More tips at CricApp.in\n".
               '👇 Which tip helped you most?';
    }

    private function buildAnalysisCaption(array $content): string
    {
        return "🧠 Tactical Breakdown: {$content['title']}\n\n".
               'Why the match turned. Key decisions that decided the result. '.
               "Cricket IQ at its finest.\n\n".
               "📈 Full analysis on CricApp.in\n".
               '💬 Agree or disagree? Comment below!';
    }

    private function buildCinematicCaption(array $content): string
    {
        return "✨ {$content['title']}\n\n".
               "Cricket isn't just a game. It's poetry in motion. ".
               "Every shot tells a story.\n\n".
               "🎬 More cinematic cricket at CricApp.in\n".
               '❤️ Feel the game. Follow us.';
    }

    private function trimForSpeech(string $text, int $maxChars): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/\s+/', ' ', $text);
        if (mb_strlen($text) <= $maxChars) {
            return trim($text);
        }

        return trim(mb_substr($text, 0, $maxChars)).'...';
    }

    private function translateToHindi(string $text): string
    {
        // Use translation service or return placeholder
        return 'हिंदी अनुवाद: '.$text;
    }

    private function toHinglish(string $text): string
    {
        // Convert to Hinglish
        return str_replace(
            ['the', 'and', 'to', 'of', 'in', 'for', 'with', 'on', 'a', 'is'],
            ['the', 'aur', 'ko', 'ka', 'mein', 'ke liye', 'ke saath', 'pe', 'ek', 'hai'],
            strtolower($text)
        );
    }

    private function splitText(string $text, int $maxLen): array
    {
        $words = preg_split('/\s+/', $text);
        $chunks = [];
        $current = '';

        foreach ($words as $word) {
            if (mb_strlen($current.' '.$word) <= $maxLen) {
                $current .= ($current ? ' ' : '').$word;
            } else {
                $chunks[] = $current;
                $current = $word;
            }
        }
        if ($current) {
            $chunks[] = $current;
        }

        return $chunks ?: [$text];
    }

    private function estimateAudioDuration(string $text): float
    {
        // Rough estimate: 150 words per minute = 2.5 words/sec
        $words = str_word_count($text);

        return max(1.0, $words / 2.5);
    }

    private function saveBase64Audio(string $base64): string
    {
        $filename = 'tts_'.Str::uuid().'.mp3';
        $path = storage_path('app/public/reels/audio/'.$filename);

        @mkdir(dirname($path), 0755, true);
        file_put_contents($path, base64_decode($base64));

        return url('storage/reels/audio/'.$filename);
    }

    /**
     * Auto-detect the best shot type based on content analysis.
     * Returns shot type that best matches the content narrative.
     */
    private function detectBestShotType(array $content, string $style): string
    {
        $text = strtolower(($content['content'] ?? '').' '.($content['excerpt'] ?? '').' '.($content['title'] ?? ''));
        $matchData = $content['match_data'] ?? [];

        // Keywords mapping to shot types
        $shotKeywords = [
            'cover_drive' => [
                'cover drive', 'coverdrive', 'off drive', 'through covers', 'off side',
                'elegant drive', 'classy drive', 'textbook drive', 'front foot drive',
                'pitch of the ball', 'leaning forward', 'high elbow', 'follow through',
            ],
            'pull_shot' => [
                'pull shot', 'pullshot', 'short ball', 'bouncer', 'hook shot', 'hookshot',
                'rock back', 'back foot', 'horizontal bat', 'leg side', 'midwicket',
                'swivel', 'pivot', 'short pitched', 'rising ball',
            ],
            'straight_drive' => [
                'straight drive', 'straightdrive', 'past the bowler', 'down the ground',
                'full toss', 'yorker length', 'straight bat', 'present face',
                'bowler\'s head', 'non-striker', 'mid on', 'mid off',
            ],
            'cut_shot' => [
                'cut shot', 'cutshot', 'late cut', 'square cut', 'outside off',
                'width', 'back foot', 'point', 'third man', 'guide', 'angle',
                'delicate', 'placement', 'soft hands',
            ],
            'slog_sweep' => [
                'slog sweep', 'slogsweep', 'sweep shot', 'sweep', 'spinner', 'flighted',
                'kneel', 'down on one knee', 'over midwicket', 'over square leg',
                'six', 'maximum', 'big hit', 'power', 'slog',
            ],
            'bowling' => [
                'bowling', 'bowler', 'delivery', 'spell', 'wicket', 'lbw', 'bowled',
                'caught behind', 'edge', 'swing', 'seam', 'reverse swing', 'yorker',
                'bouncer', 'slower ball', 'variation', 'line and length', 'five-for',
                'hat-trick', 'opening spell', 'death bowling',
            ],
            'fielding' => [
                'catch', 'fielding', 'fielder', 'run out', 'direct hit', 'diving catch',
                'slip catch', 'boundary catch', 'reflex', 'stunner', 'one-handed',
                'acrobatic', 'ground fielding', 'throw', 'relay', 'close in',
            ],
            'celebration' => [
                'celebration', 'celebrate', 'victory', 'win', 'trophy', 'champion',
                'team huddle', 'high five', 'embrace', 'jump', 'fist pump',
                'century celebration', 'milestone', 'record', 'achievement',
            ],
        ];

        // Score each shot type
        $scores = [];
        foreach ($shotKeywords as $shot => $keywords) {
            $score = 0;
            foreach ($keywords as $keyword) {
                $count = substr_count($text, $keyword);
                $score += $count * (strlen($keyword) > 10 ? 3 : 1); // Weight longer phrases more
            }
            $scores[$shot] = $score;
        }

        // Style-based boosts
        $styleBoosts = [
            'highlight' => ['cover_drive' => 2, 'pull_shot' => 2, 'straight_drive' => 1, 'slog_sweep' => 2],
            'cinematic' => ['cover_drive' => 3, 'straight_drive' => 2, 'slog_sweep' => 1],
            'educational' => ['cover_drive' => 2, 'pull_shot' => 1, 'cut_shot' => 2, 'straight_drive' => 1],
            'analysis' => ['bowling' => 3, 'fielding' => 2, 'cover_drive' => 1],
        ];

        if (isset($styleBoosts[$style])) {
            foreach ($styleBoosts[$style] as $shot => $boost) {
                $scores[$shot] = ($scores[$shot] ?? 0) + $boost;
            }
        }

        // Match data context boosts
        if (! empty($matchData)) {
            // If match has lots of boundaries -> batting shots
            if (($matchData['total_fours'] ?? 0) + ($matchData['total_sixes'] ?? 0) > 10) {
                $scores['cover_drive'] = ($scores['cover_drive'] ?? 0) + 2;
                $scores['pull_shot'] = ($scores['pull_shot'] ?? 0) + 1;
                $scores['slog_sweep'] = ($scores['slog_sweep'] ?? 0) + 2;
            }
            // If match has lots of wickets -> bowling/fielding
            if (($matchData['total_wickets'] ?? 0) > 10) {
                $scores['bowling'] = ($scores['bowling'] ?? 0) + 3;
                $scores['fielding'] = ($scores['fielding'] ?? 0) + 2;
            }
        }

        // Find highest scored shot
        arsort($scores);
        $bestShot = array_key_first($scores);

        // Fallback priority order
        $fallbackOrder = ['cover_drive', 'pull_shot', 'straight_drive', 'cut_shot', 'slog_sweep', 'bowling', 'fielding', 'celebration'];

        if ($scores[$bestShot] <= 0) {
            // No keywords matched, use style default
            $styleDefaults = [
                'highlight' => 'cover_drive',
                'cinematic' => 'cover_drive',
                'educational' => 'cover_drive',
                'analysis' => 'bowling',
            ];

            return $styleDefaults[$style] ?? 'cover_drive';
        }

        return $bestShot;
    }

    /**
     * Get human-readable reason for shot selection (for UI display).
     */
    public function getShotTypeReason(array $content, string $style): array
    {
        $detected = $this->detectBestShotType($content, $style);

        $reasons = [
            'cover_drive' => 'Content mentions elegant drives, off-side play, or front-foot technique',
            'pull_shot' => 'Content references short balls, bouncers, back-foot play, or leg-side hits',
            'straight_drive' => 'Content describes straight bats, full tosses, or driving past bowler',
            'cut_shot' => 'Content mentions late cuts, outside off stump, or placement shots',
            'slog_sweep' => 'Content discusses sweep shots, spinners, power hitting, or sixes',
            'bowling' => 'Content focuses on bowling spells, wickets, variations, or bowler perspective',
            'fielding' => 'Content highlights catches, run-outs, or fielding brilliance',
            'celebration' => 'Content covers victories, milestones, centuries, or team celebrations',
        ];

        return [
            'shot_type' => $detected,
            'reason' => $reasons[$detected] ?? 'Best match for content style',
            'confidence' => $this->calculateConfidence($content, $style, $detected),
        ];
    }

    private function calculateConfidence(array $content, string $style, string $shot): int
    {
        $text = strtolower(($content['content'] ?? '').' '.($content['excerpt'] ?? ''));
        $keywords = $this->getShotKeywords($shot);

        $matches = 0;
        foreach ($keywords as $kw) {
            if (str_contains($text, $kw)) {
                $matches++;
            }
        }

        return min(100, max(10, $matches * 15 + 20));
    }

    private function getShotKeywords(string $shot): array
    {
        $map = [
            'cover_drive' => ['cover drive', 'off drive', 'through covers', 'front foot', 'elegant'],
            'pull_shot' => ['pull shot', 'short ball', 'bouncer', 'hook', 'back foot', 'rock back'],
            'straight_drive' => ['straight drive', 'past bowler', 'down ground', 'full toss', 'straight bat'],
            'cut_shot' => ['cut shot', 'late cut', 'square cut', 'outside off', 'point'],
            'slog_sweep' => ['slog sweep', 'sweep', 'spinner', 'kneel', 'six', 'maximum'],
            'bowling' => ['bowling', 'bowler', 'wicket', 'spell', 'yorker', 'swing', 'seam'],
            'fielding' => ['catch', 'fielding', 'run out', 'diving', 'stunner', 'reflex'],
            'celebration' => ['celebration', 'victory', 'win', 'trophy', 'century', 'milestone'],
        ];

        return $map[$shot] ?? [];
    }
}
