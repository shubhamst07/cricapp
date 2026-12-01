<?php

namespace App\Http\Controllers;

use App\Services\AutoReelGeneratorService;
use App\Services\ReelScriptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AutoReelController extends Controller
{
    public function __construct(
        private AutoReelGeneratorService $generator,
        private ReelScriptService $scriptService
    ) {}

    /**
     * Show auto reel generator dashboard.
     */
    public function index(Request $request)
    {
        $this->authorizeAdmin();
        
        $recentJobs = \App\Models\AutoReelJob::latest()->take(20)->get();
        $recentArticles = \App\Models\Article::latest()->take(20)->get(['id', 'title', 'slug']);
        $recentMatches = \App\Models\CricketMatch::with(['teamA', 'teamB'])->latest()->take(20)->get(['id', 'team_a_id', 'team_b_id', 'match_date']);
        
        // Pre-compute shot type suggestions for recent articles/matches
        $articleSuggestions = [];
        foreach ($recentArticles as $article) {
            $content = [
                'title' => $article->title,
                'excerpt' => $article->excerpt,
                'content' => $article->content,
                'match_data' => [],
            ];
            $articleSuggestions[$article->id] = $this->generator->getShotTypeReason($content, 'highlight');
        }
        
        $matchSuggestions = [];
        foreach ($recentMatches as $match) {
            $content = [
                'title' => $match->teamA->name . ' vs ' . $match->teamB->name,
                'excerpt' => $match->status_text ?? '',
                'content' => '',
                'match_data' => [],
            ];
            $matchSuggestions[$match->id] = $this->generator->getShotTypeReason($content, 'highlight');
        }
        
        return view('reels.auto', [
            'recentJobs' => $recentJobs,
            'recentArticles' => $recentArticles,
            'recentMatches' => $recentMatches,
            'articleSuggestions' => $articleSuggestions,
            'matchSuggestions' => $matchSuggestions,
            'shotTypes' => $this->getShotTypes(),
            'styles' => $this->getStyles(),
            'voices' => $this->scriptService->voiceOptions(),
        ]);
    }

    /**
     * Generate reel from content.
     */
    public function generate(Request $request)
    {
        $this->authorizeAdmin();
        
        $validated = $request->validate([
            'source_type' => 'required|in:article,match,topic,custom',
            'source_id' => 'nullable|integer',
            'topic' => 'nullable|string|max:200',
            'custom_title' => 'nullable|string|max:200',
            'custom_content' => 'nullable|string',
            'shot_type' => 'nullable|in:cover_drive,pull_shot,straight_drive,cut_shot,slog_sweep,bowling,fielding,celebration,auto',
            'duration' => 'nullable|integer|min:15|max:60',
            'style' => 'nullable|in:cinematic,educational,highlight,analysis',
            'language' => 'nullable|in:hi,en,hinglish',
            'voice' => 'nullable|string|max:64',
            'auto_publish' => 'nullable|boolean',
            'platforms' => 'nullable|array',
            'platforms.*' => 'in:instagram,youtube',
        ]);
        
        // Set defaults
        $input = array_merge([
            'source_type' => $validated['source_type'],
            'source_id' => $validated['source_id'] ?? null,
            'topic' => $validated['topic'] ?? null,
            'shot_type' => $validated['shot_type'] ?? 'auto',
            'duration' => $validated['duration'] ?? 30,
            'style' => $validated['style'] ?? 'highlight',
            'language' => $validated['language'] ?? 'hinglish',
            'voice' => $validated['voice'] ?? 'hi-IN-MadhurNeural',
            'auto_publish' => $validated['auto_publish'] ?? false,
            'platforms' => $validated['platforms'] ?? [],
            'custom_title' => $validated['custom_title'] ?? null,
            'custom_content' => $validated['custom_content'] ?? null,
        ]);
        
        // Generate reel
        $result = $this->generator->generateReel($input);
        
        // Save job record
        $job = \App\Models\AutoReelJob::create([
            'job_id' => $result['job_id'],
            'user_id' => Auth::id(),
            'input' => $input,
            'status' => $result['status'],
            'script' => $result['script'] ?? null,
            'scenes' => $result['scenes'] ?? null,
            'voiceover' => $result['voiceover'] ?? null,
            'social_meta' => $result['social_meta'] ?? null,
            'render_job_id' => $result['render_job_id'] ?? null,
            'error_message' => $result['message'] ?? null,
        ]);
        
        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'job' => $job,
                'result' => $result,
            ]);
        }
        
        return redirect()->route('reels.auto.show', $job->job_id)
            ->with('success', 'Reel generation started! Job ID: ' . $job->job_id);
    }

    /**
     * Show job status.
     */
    public function show(string $jobId)
    {
        $this->authorizeAdmin();
        
        $job = \App\Models\AutoReelJob::where('job_id', $jobId)->firstOrFail();
        
        return view('reels.auto_show', [
            'job' => $job,
            'shotTypes' => $this->getShotTypes(),
            'styles' => $this->getStyles(),
        ]);
    }

    /**
     * Check job status (AJAX polling).
     */
    public function status(string $jobId)
    {
        $this->authorizeAdmin();
        
        $job = \App\Models\AutoReelJob::where('job_id', $jobId)->firstOrFail();
        
        // Check render job status if exists
        $renderStatus = null;
        if ($job->render_job_id) {
            $renderStatus = $this->checkRenderStatus($job->render_job_id);
            if ($renderStatus && $renderStatus !== $job->status) {
                $job->update(['status' => $renderStatus]);
            }
        }
        
        return response()->json([
            'job_id' => $job->job_id,
            'status' => $job->status,
            'progress' => $job->progress ?? 0,
            'video_url' => $job->video_url,
            'error' => $job->error_message,
            'render_status' => $renderStatus,
        ]);
    }

    /**
     * Retry failed job.
     */
    public function retry(string $jobId)
    {
        $this->authorizeAdmin();
        
        $job = \App\Models\AutoReelJob::where('job_id', $jobId)->firstOrFail();
        
        $result = $this->generator->generateReel($job->input);
        
        $job->update([
            'job_id' => $result['job_id'],
            'status' => $result['status'],
            'script' => $result['script'] ?? null,
            'scenes' => $result['scenes'] ?? null,
            'voiceover' => $result['voiceover'] ?? null,
            'social_meta' => $result['social_meta'] ?? null,
            'render_job_id' => $result['render_job_id'] ?? null,
            'error_message' => $result['message'] ?? null,
            'progress' => 0,
        ]);
        
        return response()->json(['status' => 'success', 'job' => $job]);
    }

    /**
     * Publish to social media.
     */
    public function publish(Request $request, string $jobId)
    {
        $this->authorizeAdmin();
        
        $job = \App\Models\AutoReelJob::where('job_id', $jobId)->firstOrFail();
        
        if (!$job->video_url) {
            return response()->json(['status' => 'error', 'message' => 'Video not ready'], 422);
        }
        
        $validated = $request->validate([
            'platforms' => 'required|array|min:1',
            'platforms.*' => 'in:instagram,youtube',
            'caption' => 'nullable|string',
            'privacy' => 'nullable|in:public,unlisted,private',
        ]);
        
        // Dispatch publish job
        // PublishReelJob::dispatch($job, $validated);
        
        return response()->json(['status' => 'success', 'message' => 'Publish queued']);
    }

    /**
     * Quick generate from article.
     */
    public function fromArticle(\App\Models\Article $article)
    {
        $this->authorizeAdmin();
        
        $result = $this->generator->generateReel([
            'source_type' => 'article',
            'source_id' => $article->id,
            'shot_type' => 'auto',
            'duration' => 30,
            'style' => 'highlight',
            'language' => 'hinglish',
        ]);
        
        return response()->json($result);
    }

    /**
     * Quick generate from match.
     */
    public function fromMatch(\App\Models\CricketMatch $match)
    {
        $this->authorizeAdmin();
        
        $result = $this->generator->generateReel([
            'source_type' => 'match',
            'source_id' => $match->id,
            'shot_type' => 'auto',
            'duration' => 30,
            'style' => 'highlight',
            'language' => 'hinglish',
        ]);
        
        return response()->json($result);
    }

    /**
     * Get available shot types.
     */
    private function getShotTypes(): array
    {
        return [
            'auto' => 'Auto (Best Match)',
            'cover_drive' => 'Cover Drive 🏏',
            'pull_shot' => 'Pull Shot 🏏',
            'straight_drive' => 'Straight Drive 🏏',
            'cut_shot' => 'Cut Shot 🏏',
            'slog_sweep' => 'Slog Sweep 🏏',
            'bowling' => 'Bowling Action 🎯',
            'fielding' => 'Fielding/Catch 🧤',
            'celebration' => 'Celebration 🎉',
        ];
    }

    /**
     * Get available styles.
     */
    private function getStyles(): array
    {
        return [
            'highlight' => 'Highlight Reel ⚡',
            'cinematic' => 'Cinematic Story 🎬',
            'educational' => 'Educational/Tips 🎓',
            'analysis' => 'Tactical Analysis 🧠',
        ];
    }

    private function authorizeAdmin(): void
    {
        if (!Auth::check() || !(Auth::user()->is_admin ?? false)) {
            abort(403, 'Admin only');
        }
    }

    private function checkRenderStatus(string $renderJobId): ?string
    {
        // Check render queue status
        // Could be Redis, database, or external service
        return null;
    }
}