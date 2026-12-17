<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SocialPostController extends Controller
{
    public function index(): View
    {
        abort_unless(Auth::check() && (Auth::user()->is_admin ?? false), 403);

        $article = Article::published()->latest('published_at')->first()
            ?? Article::latest('id')->first()
            ?? new Article([
                'title' => 'CricApp.in Live Cricket Updates',
                'slug' => 'live-scores',
                'excerpt' => 'Follow live cricket scores, ball-by-ball commentary, and breaking cricket news on CricApp.in.',
                'tags' => 'Cricket,IPL2027,CricApp',
            ]);

        return $this->show($article);
    }

    public function show(Article $article): View
    {
        abort_unless(Auth::check() && (Auth::user()->is_admin ?? false), 403);

        $articleUrl = route('articles.show', $article->slug);
        $autoCaption = $this->buildAutoCaption($article, $articleUrl);

        $igConnected = !empty(config('services.meta.instagram_account_id')) && !empty(config('services.meta.instagram_access_token'));
        $fbConnected = !empty(config('services.meta.facebook_page_id')) && !empty(config('services.meta.instagram_access_token'));

        return view('articles.post-studio', compact(
            'article',
            'articleUrl',
            'autoCaption',
            'igConnected',
            'fbConnected'
        ));
    }

    public function publish(Request $request, Article $article): JsonResponse
    {
        abort_unless(Auth::check() && (Auth::user()->is_admin ?? false), 403);

        $validated = $request->validate([
            'caption' => 'required|string|max:2200',
            'image_url' => 'nullable|url|max:2000',
            'image_file' => 'nullable|image|max:8192',
            'post_instagram' => 'boolean',
            'post_facebook' => 'boolean',
        ]);

        $imageUrl = $validated['image_url'] ?? null;
        if ($request->hasFile('image_file')) {
            $file = $request->file('image_file');
            $cdnUrl = app(\App\Services\ImageKitService::class)->upload($file, '/cricapp/social-posts');
            if (!$cdnUrl) {
                $dir = public_path('uploads/social-posts');
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $filename = 'post_' . time() . '_' . Str::random(6) . '.' . ($file->getClientOriginalExtension() ?: 'jpg');
                $file->move($dir, $filename);
                $cdnUrl = url('uploads/social-posts/' . $filename);
            }
            $imageUrl = $cdnUrl;
        }

        if (empty($imageUrl)) {
            return response()->json([
                'ok' => false,
                'message' => 'Please provide an Image URL or upload a photo from your device.',
            ], 422);
        }

        $graphVersion = config('services.meta.graph_version', 'v22.0');
        $token = config('services.meta.instagram_access_token');
        $results = [];

        if (!empty($validated['post_instagram'])) {
            $igId = config('services.meta.instagram_account_id');
            if (!$igId || !$token) {
                $results['instagram'] = ['ok' => false, 'message' => 'Instagram account/token not configured.'];
            } else {
                $results['instagram'] = $this->publishToInstagram($graphVersion, $igId, $token, $imageUrl, $validated['caption']);
            }
        }

        if (!empty($validated['post_facebook'])) {
            $fbPageId = config('services.meta.facebook_page_id');
            if (!$fbPageId || !$token) {
                $results['facebook'] = ['ok' => false, 'message' => 'FACEBOOK_PAGE_ID or Meta token not configured.'];
            } else {
                $results['facebook'] = $this->publishToFacebook($graphVersion, $fbPageId, $token, $imageUrl, $validated['caption']);
            }
        }

        $anySuccess = collect($results)->contains(fn ($r) => ($r['ok'] ?? false) === true);

        if ($anySuccess) {
            try {
                \App\Models\MatchPost::create([
                    'match_id' => 'general',
                    'user_id' => Auth::id(),
                    'user_name' => Auth::user()->name ?? 'CricApp Official',
                    'avatar_color' => 'bg-gradient-to-tr from-amber-500 to-rose-500',
                    'content' => $validated['caption'],
                    'post_type' => 'image',
                    'media_url' => $imageUrl,
                    'is_approved' => true,
                ]);
            } catch (\Throwable $e) {
                // Do not fail social publish if feed sync fails
            }
        }

        return response()->json([
            'ok' => $anySuccess,
            'results' => $results,
        ], $anySuccess ? 200 : 422);
    }

    private function publishToInstagram(string $version, string $igId, string $token, string $imageUrl, string $caption): array
    {
        // Instagram Graph API rejects .webp; convert ImageKit URLs to JPEG on the fly
        if (str_contains($imageUrl, 'ik.imagekit.io') && !str_contains($imageUrl, 'tr=')) {
            $imageUrl .= (str_contains($imageUrl, '?') ? '&' : '?') . 'tr=f-jpg';
        }

        $createRes = Http::timeout(25)->post("https://graph.facebook.com/{$version}/{$igId}/media", [
            'image_url' => $imageUrl,
            'caption' => $caption,
            'access_token' => $token,
        ]);

        if (!$createRes->successful() || empty($createRes->json('id'))) {
            return [
                'ok' => false,
                'message' => $createRes->json('error.message') ?? 'Failed to create Instagram media container.',
            ];
        }

        $creationId = $createRes->json('id');
        sleep(3);
        $pubRes = Http::timeout(25)->post("https://graph.facebook.com/{$version}/{$igId}/media_publish", [
            'creation_id' => $creationId,
            'access_token' => $token,
        ]);

        if (!$pubRes->successful() || empty($pubRes->json('id'))) {
            return [
                'ok' => false,
                'message' => $pubRes->json('error.message') ?? 'Failed to publish Instagram post.',
            ];
        }

        return [
            'ok' => true,
            'id' => $pubRes->json('id'),
            'message' => 'Published to Instagram Feed!',
        ];
    }

    private function publishToFacebook(string $version, string $pageId, string $token, string $imageUrl, string $message): array
    {
        // Fetch Page Access Token so Meta posts as the Page (avoids deprecated publish_actions error)
        $pageToken = $token;
        $pageRes = Http::timeout(15)->get("https://graph.facebook.com/{$version}/{$pageId}", [
            'fields' => 'access_token',
            'access_token' => $token,
        ]);
        if ($pageRes->successful() && !empty($pageRes->json('access_token'))) {
            $pageToken = $pageRes->json('access_token');
        }

        $res = Http::timeout(25)->post("https://graph.facebook.com/{$version}/{$pageId}/photos", [
            'url' => $imageUrl,
            'message' => $message,
            'access_token' => $pageToken,
        ]);

        if (!$res->successful() || empty($res->json('id'))) {
            return [
                'ok' => false,
                'message' => $res->json('error.message') ?? 'Failed to publish Facebook Page post.',
            ];
        }

        return [
            'ok' => true,
            'id' => $res->json('id'),
            'message' => 'Published to Facebook Page!',
        ];
    }

    private function buildAutoCaption(Article $article, string $articleUrl): string
    {
        $summary = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($article->excerpt ?: $article->content)))), 220);

        $hashtags = collect(explode(',', (string) $article->tags))
            ->map(fn ($t) => '#' . preg_replace('/[^A-Za-z0-9]/', '', trim($t)))
            ->filter(fn ($t) => strlen($t) > 1)
            ->take(6)
            ->implode(' ');

        if ($hashtags === '') {
            $hashtags = '#Cricket #CricketNews #CricApp #IPL2027';
        }

        return "🏏 {$article->title}\n\n{$summary}\n\n👉 Full Story & Live Scores: {$articleUrl}\n\n{$hashtags}";
    }
}
