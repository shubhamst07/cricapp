<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MatchPost;
use App\Services\CommunityCreatorService;
use App\Services\CricketDataService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class MatchPostController extends Controller
{
    /**
     * Check if current request is from an authorized Administrator.
     */
    protected function checkIsAdmin(Request $request): bool
    {
        $user = Auth::user();
        if ($user && (bool) ($user->is_admin ?? false)) {
            return true;
        }

        $configuredKey = trim((string) env('ADMIN_KEY', ''));
        $headerKey = trim((string) ($request->header('X-Admin-Key') ?: $request->get('admin_key', '')));
        if ($configuredKey !== '' && $headerKey !== '' && hash_equals($configuredKey, $headerKey)) {
            return true;
        }

        return false;
    }

    protected function forgetMatchPostsCache(string $matchId): void
    {
        Cache::forget("match_posts_feed_{$matchId}");
        Cache::forget('feed_latest_posts_v1');
        Cache::forget('feed_latest_posts_v2');
        Cache::forget('dashboard_view_data_guest');
        Cache::forget('dashboard_view_data_guest_stale');
        if ($uid = Auth::id()) {
            Cache::forget("dashboard_view_data_{$uid}");
            Cache::forget("dashboard_view_data_{$uid}_stale");
        }
    }

    /**
     * Fetch specific posts by IDs (used for bookmarked/saved posts on profile).
     */
    public function byIds(Request $request): JsonResponse
    {
        $rawIds = $request->query('ids', '');
        $ids = collect(is_array($rawIds) ? $rawIds : explode(',', (string) $rawIds))
            ->map(fn ($id) => (int) trim((string) $id))
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->take(50)
            ->values()
            ->all();

        if (empty($ids)) {
            return response()->json([
                'status' => 'success',
                'data' => [],
            ]);
        }

        $posts = MatchPost::select([
                'id',
                'match_id',
                'user_id',
                'user_name',
                'avatar_color',
                'content',
                'post_type',
                'media_url',
                'insta_url',
                'team_tag',
                'likes_count',
                'created_at',
            ])
            ->whereIn('id', $ids)
            ->withCount('comments')
            ->with(['comments' => function ($q) {
                $q->orderByDesc('is_pinned')->latest()->take(50);
            }])
            ->latest()
            ->get()
            ->map(function ($post) {
                return [
                    'id' => $post->id,
                    'content' => $post->content,
                    'media_url' => $post->media_url,
                    'insta_url' => $post->insta_url,
                    'post_type' => $post->post_type,
                    'likes_count' => (int) $post->likes_count,
                    'comments_count' => (int) ($post->comments_count ?? 0),
                    'created_at' => $post->created_at ? $post->created_at->diffForHumans() : '',
                    'user_name' => $post->user_name,
                    'team_tag' => $post->team_tag,
                    'comments' => $post->comments->map(fn ($c) => [
                        'id' => $c->id,
                        'user_id' => $c->user_id,
                        'user_name' => $c->user_name,
                        'comment' => $c->comment,
                        'likes_count' => (int) ($c->likes_count ?? 0),
                        'is_pinned' => (bool) ($c->is_pinned ?? false),
                        'created_at' => $c->created_at ? $c->created_at->diffForHumans() : 'Just now',
                    ])->values()->all(),
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => $posts,
        ]);
    }

    /**
     * Get social posts for a match.
     */
    public function index(string $matchId, CricketDataService $cricket, Request $request): JsonResponse
    {
        $isAdmin = $this->checkIsAdmin($request);

        // One-time daily safety sweep for legacy pending posts instead of an UPDATE on every read
        try {
            Cache::remember('match_posts_auto_approved_once', 43200, function () {
                MatchPost::where('is_approved', false)->update(['is_approved' => true]);
                return true;
            });
        } catch (\Throwable $e) {}

        $posts = Cache::remember("match_posts_feed_{$matchId}", 120, function () use ($matchId, $cricket) {
            $items = MatchPost::with('user:id,name,username')
                ->where('match_id', $matchId)
                ->latest()
                ->take(60)
                ->get();

            // If no posts exist yet, auto-seed customized posts for THIS specific match
            if ($items->isEmpty()) {
                $this->seedStarterPosts($matchId, $cricket);
                $items = MatchPost::with('user:id,name,username')
                    ->where('match_id', $matchId)
                    ->latest()
                    ->take(60)
                    ->get();
            }

            return $items;
        });

        return response()->json([
            'status' => 'success',
            'is_admin' => $isAdmin,
            'data' => $posts,
        ]);
    }

    /**
     * Create a fan post for a match.
     */
    public function store(string $matchId, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'content' => 'required|string|max:1000',
            'user_name' => 'nullable|string|max:60',
            'media_url' => 'nullable|string|max:500',
            'image' => 'nullable|file|mimes:jpeg,png,jpg,gif,webp,mp4,mov,webm|max:30720',
            'insta_url' => 'nullable|string|max:500',
            'team_tag' => 'nullable|string|max:50',
            'post_type' => 'nullable|string|in:text,meme,image,video,reel,instagram,highlight,commentary',
            'over_metric' => 'nullable|string|max:20',
            'ball_metric' => 'nullable|numeric',
        ]);

        $user = Auth::user();
        $authorName = $user ? $user->name : (trim($validated['user_name'] ?? '') ?: 'Cricket Fan');
        
        $instaUrl = $validated['insta_url'] ?? null;
        $content = trim($validated['content']);
        $postType = $validated['post_type'] ?? 'text';
        $mediaUrl = $validated['media_url'] ?? null;

        // ================= ANTI-SPAM PROTECTION =================
        $ip = $request->ip() ?: '127.0.0.1';
        $rateKey = 'post_cooldown_' . md5($ip . '_' . ($user ? $user->id : 'guest'));

        // 1. Cooldown Rate-Limit: Minimum 12 seconds between posts
        if (\Illuminate\Support\Facades\Cache::has($rateKey)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please wait 12 seconds before posting another commentary or note.'
            ], 429);
        }

        $pureText = trim(preg_replace('/^\[Commentary\]\s*/i', '', $content));

        // 2. Minimum length check
        if (mb_strlen($pureText) < 3) {
            return response()->json([
                'status' => 'error',
                'message' => 'Commentary is too short. Please write at least 3 characters.'
            ], 422);
        }

        // 3. Repetitive character spam (e.g. "aaaaaaa", "........")
        if (preg_match('/(.)\1{6,}/u', $pureText)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Spam repetitive characters detected. Please write meaningful cricket commentary.'
            ], 422);
        }

        // 4. Bad words & Spam promo link filter
        $spamPattern = '/(satta|betting|telegram|t\.me\/|wa\.me\/|whatsapp\s*group|bonus\s*\d+|casino|rummy|1xbet|stake|porn|xxx|nude|madarchod|bhenchod|chutiya|gandu|bhosdi|harami|lund|gaand|bkl)/i';
        if (preg_match($spamPattern, $pureText) || preg_match($spamPattern, $authorName)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Your post contains inappropriate keywords or spam links and cannot be posted.'
            ], 422);
        }

        // 5. Duplicate post check (same text within last 10 minutes)
        try {
            $duplicate = MatchPost::where('match_id', $matchId)
                ->where('content', 'LIKE', '%' . addcslashes($pureText, '%_') . '%')
                ->where('created_at', '>=', now()->subMinutes(10))
                ->exists();
            if ($duplicate) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Duplicate commentary detected. This update was already posted recently.'
                ], 422);
            }
        } catch (\Throwable $e) {}

        // Set cooldown cache for 12 seconds
        \Illuminate\Support\Facades\Cache::put($rateKey, true, 12);

        // Handle uploaded photo / meme / video file via ImageKit Cloud
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $isVideo = in_array($ext, ['mp4', 'mov', 'webm'], true);
            $imageKit = app(\App\Services\ImageKitService::class);
            $cloudUrl = $imageKit->upload($file, $isVideo ? '/cricapp/reels' : '/cricapp/posts');
            if ($cloudUrl) {
                $mediaUrl = $cloudUrl;
            } else {
                $uploadDir = public_path('uploads/match-memes');
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $filename = time() . '_' . uniqid() . '.' . $ext;
                $file->move($uploadDir, $filename);
                $mediaUrl = '/uploads/match-memes/' . $filename;
            }
            $postType = $isVideo ? 'video' : 'meme';
        } elseif ($mediaUrl) {
            $postType = preg_match('/\.(mp4|mov|webm)(\?|$)/i', (string) $mediaUrl) ? 'video' : 'meme';
        }

        // Auto-detect Instagram link from content or insta_url field
        if (!$instaUrl && preg_match('/https?:\/\/(www\.)?instagram\.com\/(p|reel|tv)\/([a-zA-Z0-9_\-]+)/', $content, $matches)) {
            $instaUrl = $matches[0];
            $postType = 'instagram';
        } elseif ($instaUrl) {
            $postType = 'instagram';
        }

        // Random avatar badge colors
        $colors = ['indigo', 'emerald', 'rose', 'amber', 'purple', 'sky', 'cyan'];
        $avatarColor = $colors[array_rand($colors)];

        // Admin Check for Live Commentary:
        // Live match commentary broadcasting is reserved exclusively for the Admin.
        // All commentary posts published by the Admin are 100% direct live (no approval queue).
        $isAdmin = $this->checkIsAdmin($request);
        if ($postType === 'commentary' && !$isAdmin) {
            return response()->json([
                'status' => 'error',
                'message' => 'Live commentary posting is reserved for match administrators. Please unlock Admin mode with PIN.'
            ], 403);
        }

        $isApproved = true; // All authorized admin posts publish live directly without waiting for approval

        $overMetric = $validated['over_metric'] ?? $request->input('over_metric');
        $ballMetric = isset($validated['ball_metric']) ? (float) $validated['ball_metric'] : (is_numeric($request->input('ball_metric')) ? (float) $request->input('ball_metric') : null);

        $contentHi = null;
        $contentHn = $pureText;
        if ($postType === 'commentary') {
            try {
                $aiService = app(\App\Services\AiCommentaryService::class);
                $contentHi = $aiService->translateToHindi($pureText);
            } catch (\Throwable $e) {}
        }

        $post = MatchPost::create([
            'match_id' => $matchId,
            'user_id' => $user ? $user->id : null,
            'user_name' => $authorName,
            'avatar_color' => $avatarColor,
            'content' => $content,
            'post_type' => $postType,
            'media_url' => $mediaUrl,
            'insta_url' => $instaUrl,
            'team_tag' => $validated['team_tag'] ?? null,
            'likes_count' => 0,
            'is_approved' => $isApproved,
            'over_metric' => $overMetric ? (string) $overMetric : null,
            'ball_metric' => $ballMetric,
            'content_hi' => $contentHi,
            'content_hn' => $contentHn,
        ]);

        $this->forgetMatchPostsCache($matchId);

        $message = 'Live commentary published directly to over! ⚡';

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'is_approved' => $isApproved,
            'data' => $post,
        ], 201);
    }

    /**
     * Admin Approve commentary post.
     */
    public function approve(int $id, Request $request): JsonResponse
    {
        if (!$this->checkIsAdmin($request)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized. Admin access required.'], 403);
        }

        $post = MatchPost::find($id);
        if (!$post) {
            return response()->json(['status' => 'error', 'message' => 'Post not found'], 404);
        }

        $post->update(['is_approved' => true]);
        $this->forgetMatchPostsCache((string) $post->match_id);

        return response()->json([
            'status' => 'success',
            'message' => 'Commentary approved and published to live match! ✅',
            'data' => $post
        ]);
    }

    /**
     * Admin Delete / Reject post.
     */
    public function update(int $id, Request $request): JsonResponse
    {
        $post = MatchPost::find($id);
        if (!$post) {
            return response()->json(['status' => 'error', 'message' => 'Post not found.'], 404);
        }

        $isOwner = \Illuminate\Support\Facades\Auth::check() && (int) $post->user_id === (int) \Illuminate\Support\Facades\Auth::id();
        if (!$isOwner && !$this->checkIsAdmin($request)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        $validated = $request->validate([
            'content' => 'required|string|max:2500',
            'media_url' => 'nullable|url|max:2000',
            'insta_url' => 'nullable|url|max:2000',
            'media_file' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif,mp4,mov,webm|max:20480',
        ]);

        $updateData = ['content' => $validated['content']];

        if ($request->hasFile('media_file')) {
            $file = $request->file('media_file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $isVideo = in_array($ext, ['mp4', 'mov', 'webm'], true);

            $cdnUrl = app(\App\Services\ImageKitService::class)->upload($file, '/cricapp/feed');
            if (!$cdnUrl) {
                $dir = public_path('uploads/feed-media');
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $filename = 'feed_' . time() . '_' . \Illuminate\Support\Str::random(6) . '.' . $ext;
                $file->move($dir, $filename);
                $cdnUrl = url('uploads/feed-media/' . $filename);
            }

            $updateData['media_url'] = $cdnUrl;
            $updateData['post_type'] = $isVideo ? 'video' : 'image';
        } elseif ($request->has('media_url')) {
            $updateData['media_url'] = $validated['media_url'] ?: null;
        }

        if ($request->has('insta_url')) {
            $updateData['insta_url'] = $validated['insta_url'] ?: null;
        }

        $post->update($updateData);
        $this->forgetMatchPostsCache((string) $post->match_id);

        return response()->json([
            'status' => 'success',
            'content' => $post->content,
            'message' => 'Post updated successfully.',
        ]);
    }

    public function destroy(int $id, Request $request): JsonResponse
    {
        $post = MatchPost::find($id);
        if (!$post) {
            return response()->json(['status' => 'error', 'message' => 'Post not found.'], 404);
        }

        $isOwner = \Illuminate\Support\Facades\Auth::check() && (int) $post->user_id === (int) \Illuminate\Support\Facades\Auth::id();
        if (!$isOwner && !$this->checkIsAdmin($request)) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized.'], 403);
        }

        $matchId = (string) $post->match_id;
        $post->delete();
        $this->forgetMatchPostsCache($matchId);

        return response()->json([
            'status' => 'success',
            'message' => 'Post deleted successfully.'
        ]);
    }

    /**
     * Like a post.
     */
    public function like(int $id): JsonResponse
    {
        $post = MatchPost::find($id);
        if (!$post) {
            return response()->json(['status' => 'error', 'message' => 'Post not found'], 404);
        }

        $post->increment('likes_count');
        $this->forgetMatchPostsCache((string) $post->match_id);

        return response()->json([
            'status' => 'success',
            'likes_count' => $post->likes_count,
        ]);
    }

    /**
     * Get comments for a post.
     */
    public function getComments(int $id): JsonResponse
    {
        $post = MatchPost::find($id);
        if (!$post) {
            return response()->json(['status' => 'error', 'message' => 'Post not found'], 404);
        }

        $hasPinCols = Cache::remember('post_comments_pin_ready_v1', 86400, function () {
            return \Illuminate\Support\Facades\Schema::hasColumns('post_comments', ['likes_count', 'is_pinned']);
        });
        $commentCols = ['id', 'match_post_id', 'user_id', 'user_name', 'avatar_color', 'comment', 'created_at'];
        if ($hasPinCols) {
            $commentCols[] = 'likes_count';
            $commentCols[] = 'is_pinned';
        }

        $commentsQuery = $post->comments()->select($commentCols);
        if ($hasPinCols) {
            $commentsQuery->orderByDesc('is_pinned');
        }
        $comments = $commentsQuery->latest()->take(100)->get();

        return response()->json([
            'status' => 'success',
            'data' => $comments,
        ]);
    }

    /**
     * Add a comment to a post.
     */
    public function addComment(int $id, Request $request): JsonResponse
    {
        $post = MatchPost::find($id);
        if (!$post) {
            return response()->json(['status' => 'error', 'message' => 'Post not found'], 404);
        }

        $validated = $request->validate([
            'comment' => 'required|string|max:500',
            'user_name' => 'nullable|string|max:60',
        ]);

        $user = Auth::user();
        $authorName = $user ? $user->name : (trim($validated['user_name'] ?? '') ?: 'Cricket Fan');

        $colors = ['indigo', 'emerald', 'rose', 'amber', 'purple', 'sky', 'cyan'];
        $avatarColor = $colors[array_rand($colors)];

        $comment = $post->comments()->create([
            'user_id' => $user ? $user->id : null,
            'user_name' => $authorName,
            'avatar_color' => $avatarColor,
            'comment' => $validated['comment'],
        ]);
        $this->forgetMatchPostsCache((string) $post->match_id);

        return response()->json([
            'status' => 'success',
            'message' => 'Comment added successfully!',
            'data' => $comment,
            'comments_count' => $post->comments()->count(),
        ], 201);
    }

    /**
     * Like a comment.
     */
    public function likeComment(int $commentId): JsonResponse
    {
        $comment = \App\Models\PostComment::with('post:id,match_id')->find($commentId);
        if (!$comment) {
            return response()->json(['status' => 'error', 'message' => 'Comment not found'], 404);
        }

        $comment->increment('likes_count');
        if ($comment->post) {
            $this->forgetMatchPostsCache((string) $comment->post->match_id);
        } else {
            Cache::forget('feed_latest_posts_v1');
        }

        return response()->json([
            'status' => 'success',
            'likes_count' => (int) $comment->likes_count,
        ]);
    }

    /**
     * Pin or unpin a comment (Post author or Admin only).
     */
    public function pinComment(int $commentId, Request $request): JsonResponse
    {
        $comment = \App\Models\PostComment::with('post')->find($commentId);
        if (!$comment || !$comment->post) {
            return response()->json(['status' => 'error', 'message' => 'Comment not found'], 404);
        }

        $user = Auth::user();
        $post = $comment->post;
        $isPostAuthor = $user && (
            ($post->user_id && (int) $user->id === (int) $post->user_id) ||
            ($post->user_id === null && strcasecmp((string) $user->name, (string) $post->user_name) === 0)
        );

        if (!$isPostAuthor && !$this->checkIsAdmin($request)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Only the post author can pin comments.',
            ], 403);
        }

        $newPinned = !$comment->is_pinned;
        if ($newPinned) {
            \App\Models\PostComment::where('match_post_id', $post->id)
                ->where('id', '!=', $comment->id)
                ->update(['is_pinned' => false]);
        }

        $comment->is_pinned = $newPinned;
        $comment->save();

        $this->forgetMatchPostsCache((string) $post->match_id);

        return response()->json([
            'status' => 'success',
            'is_pinned' => (bool) $comment->is_pinned,
        ]);
    }

    /**
     * Seed customized starter posts for THIS specific match using a smart team & format algorithm.
     */
    protected function seedStarterPosts(string $matchId, CricketDataService $cricket): void
    {
        $match = $cricket->findMatchById($cricket->getCurrentMatches(), $matchId);
        if (empty($match)) {
            $match = $cricket->getMatchDetails($matchId);
        }

        $teams = $match['teams'] ?? [];
        $team1 = $teams[0] ?? 'Team 1';
        $team2 = $teams[1] ?? 'Team 2';
        $matchName = $match['name'] ?? ($match['title'] ?? "{$team1} vs {$team2}");
        $matchType = strtoupper($match['matchType'] ?? 'MATCH');
        $venue = $match['venue'] ?? '';

        // Extract batters & bowlers from scorecard
        $scorecard = $cricket->getMatchScorecard($matchId);
        $scData = $scorecard['data'] ?? [];

        $batters = [];
        $bowlers = [];

        if (!empty($scData['innings'])) {
            foreach ($scData['innings'] as $inn) {
                foreach ($inn['batting'] ?? [] as $b) {
                    if (!empty($b['name']) && !in_array($b['name'], $batters)) {
                        $batters[] = $b['name'];
                    }
                }
                foreach ($inn['bowling'] ?? [] as $bw) {
                    $bName = $bw['name'] ?? ($bw['bowler'] ?? null);
                    if ($bName && !in_array($bName, $bowlers)) {
                        $bowlers[] = $bName;
                    }
                }
            }
        }

        if (empty($batters) && !empty($scData['batting'])) {
            $batters = collect($scData['batting'])->pluck('name')->filter()->values()->toArray();
        }
        if (empty($bowlers) && !empty($scData['bowling'])) {
            $bowlers = collect($scData['bowling'])->pluck('name')->filter()->values()->toArray();
        }

        $batter1 = $batters[0] ?? "{$team1} Batsman";
        $batter2 = $batters[1] ?? ($batters[0] ?? "{$team1} Top Order");
        $bowler1 = $bowlers[0] ?? "{$team2} Pacer";
        $bowler2 = $bowlers[1] ?? ($bowlers[0] ?? "{$team2} Bowler");

        // Team-Specific Database: Profiles, Handles, Slangs (no broken placeholder IG URLs)
        $teamMeta = [
            'South Africa' => [
                'handle' => '@proteasmencsa',
                'slang' => 'Proteas Fire 🔥',
                'fanclub' => 'Proteas South Fanclub 🇿🇦',
            ],
            'Australia' => [
                'handle' => '@cricketaustralia',
                'slang' => 'Baggy Green Era 🇦🇺',
                'fanclub' => 'Aussie Cricket Corner 🦘',
            ],
            'India' => [
                'handle' => '@indiancricketteam',
                'slang' => 'Bleed Blue 🇮🇳',
                'fanclub' => 'Bharat Army Official 🇮🇳',
            ],
            'New Zealand' => [
                'handle' => '@blackcapsnz',
                'slang' => 'BlackCaps Power 🇳🇿',
                'fanclub' => 'Kiwi Cricket Brigade 🥝',
            ],
            'Pakistan' => [
                'handle' => '@therealpcb',
                'slang' => 'Jazba Junoon 🇵🇰',
                'fanclub' => 'Pak Cricket Fans Club 🇵🇰',
            ],
            'Sri Lanka' => [
                'handle' => '@officialslc',
                'slang' => 'Lions Pride 🇱🇰',
                'fanclub' => 'Sri Lanka Papare Band 🇱🇰',
            ],
        ];

        $t1Meta = $teamMeta[$team1] ?? [
            'handle' => '@icc',
            'slang' => "Cheering for {$team1} 🏏",
            'fanclub' => "{$team1} Fans United",
        ];

        $t2Meta = $teamMeta[$team2] ?? [
            'handle' => '@icc',
            'slang' => "{$team2} Army 🏏",
            'fanclub' => "{$team2} Fan Club",
        ];

        $usedImageUrls = [];
        try {
            $usedImageUrls = MatchPost::whereNotNull('media_url')
                ->latest('id')
                ->take(25)
                ->pluck('media_url')
                ->filter()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            $usedImageUrls = [];
        }

        $nextUniqueImage = fn (string $slotKey, string $promptHint): string => $this->pickUniqueStarterImage(
            $matchId,
            $slotKey,
            $promptHint,
            $usedImageUrls
        );

        $seeds = [];

        // 1. SPECIFIC MATCH TYPE LOGIC
        if (str_contains($matchType, 'TEST') || str_contains(strtoupper($matchName), 'TEST')) {
            // TEST MATCH SOCIAL VIBES (Sessions, Patience, Pitch, Bowling spells)
            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => $t1Meta['fanclub'],
                'avatar_color' => 'indigo',
                'content' => "Test cricket at its finest at {$venue}! {$batter1} showing grit, solid forward defense and playing the moving ball so late. This is how you respect the red cherry! 🔴👏 #TestCricket #{$team1}Cricket",
                'post_type' => 'text',
                'media_url' => null,
                'insta_url' => null,
                'team_tag' => $team1,
                'likes_count' => rand(85, 190),
                'created_at' => now()->subMinutes(24),
            ];

            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => "{$t1Meta['handle']} Moments 🎬",
                'avatar_color' => 'rose',
                'content' => "MOMENT OF THE DAY: {$batter1} driving through the covers with unbelievable balance! Pure poetry in motion. 🔥🏏 #CricketHighlights #CoverDrive",
                'post_type' => 'highlight',
                'insta_url' => null,
                'media_url' => $nextUniqueImage('test_reel', "Test cricket batter playing classic cover drive on sunlit pitch during {$team1} vs {$team2}"),
                'team_tag' => $team1,
                'likes_count' => rand(150, 420),
                'created_at' => now()->subMinutes(17),
            ];

            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => 'Red Ball Memes Hub 😂',
                'avatar_color' => 'amber',
                'content' => "{$team2} bowlers checking the pitch after bowling 30 tight overs in scorching heat: 'Is this a pitch or a highway?' 🥵 Waiting for the second new ball already! 😂",
                'post_type' => 'meme',
                'media_url' => $nextUniqueImage('test_meme', "Shining red leather cricket ball resting on cracked green pitch before second new ball"),
                'insta_url' => null,
                'team_tag' => $team2,
                'likes_count' => rand(90, 210),
                'created_at' => now()->subMinutes(11),
            ];

            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => 'Pitch & Tactics Desk 📊',
                'avatar_color' => 'emerald',
                'content' => "Tactical breakdown: {$team2}'s plan to bowl short into the ribs hasn't worked so far because {$batter1} and {$batter2} are swaying out smoothly. If {$team1} bats through to Tea, 380+ is on the cards. Critical session ahead!",
                'post_type' => 'highlight',
                'media_url' => $nextUniqueImage('test_tactics', "Cricket fast bowler steaming in toward wooden stumps at golden hour"),
                'insta_url' => null,
                'team_tag' => 'Tactics',
                'likes_count' => rand(40, 95),
                'created_at' => now()->subMinutes(4),
            ];

        } elseif (str_contains($matchType, 'T20') || str_contains(strtoupper($matchName), 'T20')) {
            // T20 MATCH SOCIAL VIBES (Powerplay, Sixes, Death Overs, Strike rates)
            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => "{$t1Meta['handle']} Official Reels 🎬",
                'avatar_color' => 'rose',
                'content' => "HIGH VOLTAGE T20 ACTION! ⚡ That 95-meter rocket six by {$batter1} clean out of the stadium! Pure fireworks! 🚀 #T20Blast #SixHit #{$team1}",
                'post_type' => 'highlight',
                'insta_url' => null,
                'media_url' => $nextUniqueImage('t20_reel', "T20 batter launching a huge six under bright night floodlights"),
                'team_tag' => $team1,
                'likes_count' => rand(220, 580),
                'created_at' => now()->subMinutes(20),
            ];

            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => 'T20 Trolls & Memes 😂',
                'avatar_color' => 'amber',
                'content' => "Bowlers when they hear 'Death Overs start ho gaye': 'Main toh khud bhag jaata hoon' 💀 {$batter1} batting with a 170+ strike rate is illegal in T20s!",
                'post_type' => 'meme',
                'media_url' => $nextUniqueImage('t20_meme', "Dramatic night cricket stadium crowd cheering during death overs"),
                'insta_url' => null,
                'team_tag' => $team2,
                'likes_count' => rand(110, 310),
                'created_at' => now()->subMinutes(14),
            ];

            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => $t2Meta['fanclub'],
                'avatar_color' => 'indigo',
                'content' => "{$team2} need a couple of quick wickets right now! {$bowler1} has to nail the wide yorkers to stem the bleeding. A chase of 180+ will be tricky under lights!",
                'post_type' => 'text',
                'media_url' => null,
                'insta_url' => null,
                'team_tag' => $team2,
                'likes_count' => rand(65, 140),
                'created_at' => now()->subMinutes(8),
            ];

            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => 'Powerplay Analytics 📊',
                'avatar_color' => 'cyan',
                'content' => "FAST & FURIOUS: Run rate hovering at 9.4 RPO! Short boundaries and lightning-fast outfield making life hell for spinners. Expecting a thrilling 200+ finish!",
                'post_type' => 'highlight',
                'media_url' => $nextUniqueImage('t20_analytics', "Wide angle green cricket outfield under dusk lights ready for powerplay"),
                'insta_url' => null,
                'team_tag' => 'MatchStats',
                'likes_count' => rand(45, 115),
                'created_at' => now()->subMinutes(3),
            ];

        } else {
            // ODI / GENERAL MATCH SOCIAL VIBES (Middle overs, Chase dynamics, Century hunts)
            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => "{$t1Meta['fanclub']}",
                'avatar_color' => 'indigo',
                'content' => "{$team1} building a sensational foundation in {$matchName}! The acceleration after the 30th over is going to be explosive with {$batter1} well set.",
                'post_type' => 'text',
                'media_url' => null,
                'insta_url' => null,
                'team_tag' => $team1,
                'likes_count' => rand(55, 130),
                'created_at' => now()->subMinutes(22),
            ];

            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => "Viral Cricket Reels 🎬",
                'avatar_color' => 'rose',
                'content' => "WHAT A GRAB! Dive, roll and catch inches off the turf! Outstanding fielding effort that turned this match on its head! 🔥 #CricketHighlights #Flyer",
                'post_type' => 'highlight',
                'insta_url' => null,
                'media_url' => $nextUniqueImage('odi_reel', "Athletic cricketer diving across green outfield turf to take a spectacular catch"),
                'team_tag' => $team2,
                'likes_count' => rand(130, 360),
                'created_at' => now()->subMinutes(15),
            ];

            $seeds[] = [
                'match_id' => $matchId,
                'user_name' => 'Cricket Memes Hub 😂',
                'avatar_color' => 'amber',
                'content' => "Watching {$team1} vs {$team2} on a Sunday afternoon with chai-samosa hits completely different! Cricket fans living their best life today. ☕️🏏",
                'post_type' => 'meme',
                'media_url' => $nextUniqueImage('odi_meme', "Vibrant cricket stadium stand packed with fans watching afternoon match"),
                'insta_url' => null,
                'team_tag' => $team1,
                'likes_count' => rand(80, 220),
                'created_at' => now()->subMinutes(7),
            ];
        }

        foreach ($seeds as $seed) {
            try {
                $creator = CommunityCreatorService::resolveOrCreateForName(
                    (string) ($seed['user_name'] ?? 'CKT Fans United'),
                    $seed['team_tag'] ?? $team1
                );
                $seed['user_id'] = $creator->id;
                $seed['user_name'] = $creator->name;
            } catch (\Throwable $e) {
                // Keep seeding resilient if DB schema isn't migrated in isolated unit checks
            }
            MatchPost::create($seed);
        }
    }

    /**
     * Download a meme / photo attachment directly to the user's device cleanly (bypassing cross-origin download restrictions).
     */
    public function downloadMedia(MatchPost $post): Response
    {
        $mediaUrl = trim((string) $post->media_url);
        if ($mediaUrl === '') {
            abort(404, 'No downloadable media found for this post.');
        }

        if (str_starts_with($mediaUrl, '/uploads/') || str_starts_with($mediaUrl, '/storage/')) {
            $localPath = public_path(ltrim($mediaUrl, '/'));
            if (is_file($localPath)) {
                $ext = pathinfo($localPath, PATHINFO_EXTENSION) ?: 'jpg';
                return response()->download($localPath, "cricapp-meme-{$post->id}.{$ext}");
            }
        }

        $parsed = parse_url($mediaUrl);
        if ($parsed === false || !in_array(strtolower((string) ($parsed['scheme'] ?? '')), ['http', 'https'], true)) {
            abort(404, 'Invalid media URL.');
        }

        try {
            $resp = Http::timeout(15)->get($mediaUrl);
            if ($resp->successful()) {
                $contentType = (string) ($resp->header('Content-Type') ?: 'image/jpeg');
                $mimeBase = strtolower(trim(strtok($contentType, ';') ?: 'image/jpeg'));
                $ext = match ($mimeBase) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    'image/gif' => 'gif',
                    'video/mp4' => 'mp4',
                    default => 'jpg',
                };

                return response($resp->body(), 200, [
                    'Content-Type' => $mimeBase,
                    'Content-Disposition' => 'attachment; filename="cricapp-meme-' . $post->id . '.' . $ext . '"',
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }
        } catch (\Throwable $e) {
            // Fall through to redirect
        }

        return redirect()->away($mediaUrl);
    }

    /**
     * Select a unique, non-repeating cricket image URL for seeded match posts.
     */
    protected function pickUniqueStarterImage(string $matchId, string $slotKey, string $promptHint, array &$usedUrls): string
    {
        $pool = self::curatedCricketImagePool();
        $count = count($pool);
        $startIndex = abs((int) crc32($matchId . '|' . $slotKey)) % $count;

        $normalizedUsed = array_map(static fn (string $u): string => strtok($u, '?') ?: $u, $usedUrls);

        for ($offset = 0; $offset < $count; $offset++) {
            $candidate = $pool[($startIndex + $offset) % $count];
            $base = strtok($candidate, '?') ?: $candidate;
            if (!in_array($base, $normalizedUsed, true)) {
                $usedUrls[] = $candidate;
                return $candidate;
            }
        }

        // Fallback if all curated photos already appeared in recent feed posts: compact unique Pollinations cricket scene
        $seed = random_int(100000, 999999);
        $shortHint = \Illuminate\Support\Str::limit(trim(preg_replace('/[^a-zA-Z0-9\s]/', ' ', $promptHint)), 55, '');
        $prompt = trim($shortHint . ' cricket stadium broadcast photo no text');
        $generated = 'https://image.pollinations.ai/prompt/' . rawurlencode($prompt) . "?width=900&height=600&nologo=true&seed={$seed}";
        $usedUrls[] = $generated;
        return $generated;
    }

    public static function curatedCricketImagePool(): array
    {
        return [
            'https://images.unsplash.com/photo-1531415074968-036ba1b575da?auto=format&fit=crop&w=900&q=80',
            'https://upload.wikimedia.org/wikipedia/commons/8/82/Cricket_6.jpg',
            'https://images.unsplash.com/photo-1587280501635-68a0e82cd5ff?auto=format&fit=crop&w=900&q=80',
            'https://upload.wikimedia.org/wikipedia/commons/9/92/LightsMohali.png',
            'https://images.unsplash.com/photo-1512719994953-eabf50895df7?auto=format&fit=crop&w=900&q=80',
            'https://upload.wikimedia.org/wikipedia/commons/6/62/Cricket-ball-red-madeinaustralia.jpg',
            'https://images.unsplash.com/photo-1593766827228-8737b4534aa6?auto=format&fit=crop&w=900&q=80',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/6/6e/Wankhede_ICC_WCF.jpg/1280px-Wankhede_ICC_WCF.jpg',
            'https://images.unsplash.com/photo-1624526267942-ab0ff8a3e97e?auto=format&fit=crop&w=900&q=80',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/b/bb/Cricket_stumps_without_bails.jpg/1280px-Cricket_stumps_without_bails.jpg',
            'https://images.unsplash.com/photo-1508098682722-e99c43a406b2?auto=format&fit=crop&w=900&q=80',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/c/cb/Narendra_Modi_Stadium_view_from_the_gallery.jpg/1280px-Narendra_Modi_Stadium_view_from_the_gallery.jpg',
            'https://images.unsplash.com/photo-1461896836934-ffe607ba8211?auto=format&fit=crop&w=900&q=80',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/5/52/Chinnaswamy_Stadium.jpg/1280px-Chinnaswamy_Stadium.jpg',
            'https://images.unsplash.com/photo-1517649763962-0c623266ddc0?auto=format&fit=crop&w=900&q=80',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/7/77/Lords-Cricket-Ground-Pavilion-06-08-2017.jpg/1280px-Lords-Cricket-Ground-Pavilion-06-08-2017.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/9/98/The_Gabba_Panorama.jpg/1280px-The_Gabba_Panorama.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/4/49/Multan_Cricket_Stadium_in_2020.jpg',
            'https://upload.wikimedia.org/wikipedia/commons/thumb/6/69/Muralitharan_bowling_to_Adam_Gilchrist.jpg/1280px-Muralitharan_bowling_to_Adam_Gilchrist.jpg',
            'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=900&q=80',
        ];
    }
}
