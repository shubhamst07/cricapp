<?php

namespace App\Services;

use App\Http\Controllers\Api\MatchPostController;
use App\Models\Article;
use App\Models\MatchPost;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ArticleFeedGeneratorService
{
    /**
     * Generate 5 varied social feed posts (meme, tactical highlight, stats take, fan debate, news card)
     * from a published Article and attach them to /feed.
     */
    public function generateForArticle(Article $article, bool $forceRegenerate = false): array
    {
        if ($article->status !== 'published') {
            return [];
        }

        $matchKey = 'article_' . $article->id;

        if (!$forceRegenerate && MatchPost::where('match_id', $matchKey)->exists()) {
            return [];
        }

        if ($forceRegenerate) {
            MatchPost::where('match_id', $matchKey)->delete();
        }

        $articleUrl = route('articles.show', $article->slug);
        $teamInfo = $this->detectTeamContext($article);
        $drafts = $this->buildPostDraftsWithAi($article, $articleUrl, $teamInfo);

        if (count($drafts) < 5) {
            $drafts = $this->buildFallbackPostDrafts($article, $articleUrl, $teamInfo);
        }

        $usedUrls = [];
        try {
            $usedUrls = MatchPost::whereNotNull('media_url')
                ->latest('id')
                ->take(30)
                ->pluck('media_url')
                ->filter()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            $usedUrls = [];
        }

        $created = [];
        $offsets = [18, 13, 8, 4, 0];

        foreach (array_slice($drafts, 0, 5) as $idx => $draft) {
            $creatorName = (string) ($draft['user_name'] ?? 'CKT Fans United');
            $teamTag = Str::limit((string) ($draft['team_tag'] ?? $teamInfo['team']), 50, '');
            $postType = in_array($draft['post_type'] ?? 'text', ['meme', 'highlight', 'text', 'news'], true)
                ? (string) $draft['post_type']
                : 'text';

            $mediaUrl = $this->resolveMediaForDraft($article, $postType, $idx, (string) ($draft['image_hint'] ?? $article->title), $usedUrls);

            $userId = null;
            $resolvedName = $creatorName;
            try {
                $creator = CommunityCreatorService::resolveOrCreateForName($creatorName, $teamTag);
                $userId = $creator->id;
                $resolvedName = $creator->name;
            } catch (\Throwable $e) {
                // Keep resilient in isolated tests
            }

            $post = MatchPost::create([
                'match_id' => $matchKey,
                'user_id' => $userId,
                'user_name' => $resolvedName,
                'avatar_color' => $draft['avatar_color'] ?? 'indigo',
                'content' => trim((string) ($draft['content'] ?? '')),
                'post_type' => $postType,
                'media_url' => $mediaUrl,
                'insta_url' => null,
                'team_tag' => $teamTag,
                'likes_count' => random_int(35, 220),
                'is_approved' => true,
                'created_at' => now()->subMinutes($offsets[$idx] ?? 0),
            ]);

            $created[] = $post;
        }

        $this->clearFeedCaches();

        return $created;
    }

    protected function detectTeamContext(Article $article): array
    {
        $haystack = strtolower($article->title . ' ' . ($article->tags ?? '') . ' ' . $article->category);

        $map = [
            'india' => ['team' => 'India', 'fanclub' => 'Bharat Army Official 🇮🇳'],
            'virat' => ['team' => 'India', 'fanclub' => 'Bharat Army Official 🇮🇳'],
            'rohit' => ['team' => 'India', 'fanclub' => 'Bharat Army Official 🇮🇳'],
            'bumrah' => ['team' => 'India', 'fanclub' => 'Bharat Army Official 🇮🇳'],
            'australia' => ['team' => 'Australia', 'fanclub' => 'Aussie Cricket Corner 🦘'],
            'south africa' => ['team' => 'South Africa', 'fanclub' => 'Proteas South Fanclub 🇿🇦'],
            'new zealand' => ['team' => 'New Zealand', 'fanclub' => 'Kiwi Cricket Brigade 🥝'],
            'pakistan' => ['team' => 'Pakistan', 'fanclub' => 'Pak Cricket Fans Club 🇵🇰'],
            'sri lanka' => ['team' => 'Sri Lanka', 'fanclub' => 'Sri Lanka Papare Band 🇱🇰'],
            'ipl' => ['team' => 'IPL T20', 'fanclub' => 'Mumbai Royals Fan Club'],
            'women' => ['team' => 'India Women', 'fanclub' => 'India Women Fan Club'],
        ];

        foreach ($map as $needle => $info) {
            if (str_contains($haystack, $needle)) {
                return $info;
            }
        }

        return ['team' => 'Cricket', 'fanclub' => 'CKT Fans United'];
    }

    protected function extractKeySentences(Article $article): array
    {
        $plain = trim(preg_replace('/[#*`>\[\]()]+/', ' ', strip_tags((string) $article->content)) ?? '');
        $plain = trim(preg_replace('/\s+/', ' ', $plain) ?? '');
        $sentences = preg_split('/(?<=[.!?])\s+/', $plain) ?: [];
        $clean = [];
        foreach ($sentences as $s) {
            $s = trim($s);
            if (mb_strlen($s) >= 45 && mb_strlen($s) <= 240) {
                $clean[] = $s;
            }
            if (count($clean) >= 6) {
                break;
            }
        }
        return $clean;
    }

    protected function buildPostDraftsWithAi(Article $article, string $articleUrl, array $teamInfo): array
    {
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            return [];
        }

        $model = trim((string) config('services.gemini.model', 'gemini-2.0-flash')) ?: 'gemini-2.0-flash';
        $plainContent = Str::limit(trim(strip_tags((string) $article->content)), 1800, '');

        $prompt = "You are a social media editor for CricApp.in. Given this cricket article, generate EXACTLY 5 distinct social feed posts in valid JSON array format (no markdown fences).\n"
            . "Article Title: {$article->title}\n"
            . "Category: {$article->category}\n"
            . "Excerpt: {$article->excerpt}\n"
            . "Content Summary: {$plainContent}\n"
            . "Article Link (must appear at end of posts 2, 3, 5): {$articleUrl}\n\n"
            . "Return a JSON array of 5 objects with keys: post_type, user_name, avatar_color, team_tag, image_hint, content.\n"
            . "Slot 1: post_type='meme', user_name='Cricket Memes Hub 😂', avatar_color='amber' — funny relatable Hinglish+English cricket meme reaction to this story.\n"
            . "Slot 2: post_type='highlight', user_name='Pitch & Tactics Desk 📊', avatar_color='emerald' — sharp tactical insight + article link.\n"
            . "Slot 3: post_type='text', user_name='Powerplay Analytics 📊', avatar_color='cyan' — crisp stat/key takeaway + article link.\n"
            . "Slot 4: post_type='text', user_name='{$teamInfo['fanclub']}', avatar_color='indigo' — passionate fan debate question asking fans to comment.\n"
            . "Slot 5: post_type='news', user_name='Cricbuzz Editorial', avatar_color='rose' — crisp breaking story summary + article link.\n"
            . "Keep each content under 420 characters.";

        try {
            $resp = Http::timeout(15)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'temperature' => 0.75,
                        'responseMimeType' => 'application/json',
                    ],
                ]
            );

            if (!$resp->successful()) {
                return [];
            }

            $raw = (string) ($resp->json('candidates.0.content.parts.0.text') ?? '');
            $raw = trim(preg_replace('/^```(?:json)?|```$/m', '', $raw) ?? '');
            $decoded = json_decode($raw, true);

            if (is_array($decoded) && count($decoded) >= 5) {
                return array_values(array_filter($decoded, fn ($row) => is_array($row) && !empty($row['content'])));
            }
        } catch (\Throwable $e) {
            Log::info('ArticleFeedGeneratorService AI fallback used: ' . $e->getMessage());
        }

        return [];
    }

    protected function buildFallbackPostDrafts(Article $article, string $articleUrl, array $teamInfo): array
    {
        $title = trim($article->title);
        $excerpt = trim($article->excerpt ?: Str::limit(strip_tags((string) $article->content), 160));
        $sentences = $this->extractKeySentences($article);
        $tacticLine = $sentences[0] ?? $excerpt;
        $statLine = $sentences[1] ?? ($sentences[0] ?? $excerpt);
        $team = $teamInfo['team'];
        $tagSlug = Str::studly(preg_replace('/[^a-zA-Z0-9\s]/', ' ', $team) ?: 'Cricket');

        return [
            [
                'post_type' => 'meme',
                'user_name' => 'Cricket Memes Hub 😂',
                'avatar_color' => 'amber',
                'team_tag' => $team,
                'image_hint' => "Funny cricket fans reaction stadium meme {$title}",
                'content' => "Cricket fans right now after reading '{$title}': 'Bhai script writer ko award do!' 😂🔥\n\nFull story: {$articleUrl}\n#CricketMemes #{$tagSlug} #CricApp",
            ],
            [
                'post_type' => 'highlight',
                'user_name' => 'Pitch & Tactics Desk 📊',
                'avatar_color' => 'emerald',
                'team_tag' => 'Tactics',
                'image_hint' => "Cricket tactical pitch breakdown {$title}",
                'content' => "🎯 **Tactical Takeaway — {$title}**\n\n{$tacticLine}\n\n📖 Full breakdown on CricApp: {$articleUrl}",
            ],
            [
                'post_type' => 'text',
                'user_name' => 'Powerplay Analytics 📊',
                'avatar_color' => 'cyan',
                'team_tag' => $team,
                'image_hint' => '',
                'content' => "📊 **Key Talking Point:** {$statLine}\n\nWhat do the numbers say? Read the complete analysis here 👉 {$articleUrl} #{$tagSlug}",
            ],
            [
                'post_type' => 'text',
                'user_name' => $teamInfo['fanclub'],
                'avatar_color' => 'indigo',
                'team_tag' => $team,
                'image_hint' => '',
                'content' => "🗣️ **Fan Debate:** {$title}\n\nDo you agree with this take or would you change the gameplan? Drop your opinion in the comments! 👇🏏 #{$tagSlug} #CricketFans",
            ],
            [
                'post_type' => 'news',
                'user_name' => 'Cricbuzz Editorial',
                'avatar_color' => 'rose',
                'team_tag' => strtoupper($article->category ?: 'CRICKET NEWS'),
                'image_hint' => "Cricket breaking news {$title}",
                'content' => "📰 **{$title}**\n\n{$excerpt}\n\n👉 Read full story on CricApp.in: {$articleUrl}",
            ],
        ];
    }

    protected function resolveMediaForDraft(Article $article, string $postType, int $index, string $hint, array &$usedUrls): ?string
    {
        if ($postType === 'text') {
            return null;
        }

        // Use article cover image on the primary news card if valid & not already duplicated in this batch
        $cover = trim((string) ($article->featured_image ?? ''));
        if ($postType === 'news' && $cover !== '' && str_starts_with($cover, 'http') && !in_array($cover, $usedUrls, true)) {
            $usedUrls[] = $cover;
            return $cover;
        }

        $pool = MatchPostController::curatedCricketImagePool();
        $count = count($pool);
        $startIndex = abs((int) crc32($article->slug . '|' . $index . '|' . $postType)) % $count;
        $normalizedUsed = array_map(static fn (string $u): string => strtok($u, '?') ?: $u, $usedUrls);

        for ($offset = 0; $offset < $count; $offset++) {
            $candidate = $pool[($startIndex + $offset) % $count];
            $base = strtok($candidate, '?') ?: $candidate;
            if (!in_array($base, $normalizedUsed, true)) {
                $usedUrls[] = $candidate;
                return $candidate;
            }
        }

        $seed = random_int(100000, 999999);
        $shortHint = Str::limit(trim(preg_replace('/[^a-zA-Z0-9\s]/', ' ', $hint)), 55, '');
        $url = 'https://image.pollinations.ai/prompt/' . rawurlencode(trim($shortHint . ' cricket stadium photo no text')) . "?width=900&height=600&nologo=true&seed={$seed}";
        $usedUrls[] = $url;
        return $url;
    }

    protected function clearFeedCaches(): void
    {
        try {
            Cache::forget('feed_latest_posts_v1');
            Cache::forget('dashboard_view_data_guest');
            Cache::forget('dashboard_view_data_guest_stale');
            if ($uid = Auth::id()) {
                Cache::forget("dashboard_view_data_{$uid}");
                Cache::forget("dashboard_view_data_{$uid}_stale");
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
