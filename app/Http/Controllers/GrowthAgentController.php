<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Services\GrowthAgentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class GrowthAgentController extends Controller
{
    private function authorizeAdmin(): void
    {
        if (!Auth::check() || !(Auth::user()->is_admin ?? false)) {
            abort(403, 'Unauthorized. Only Admins can access CricApp Growth Agent.');
        }
    }

    public function index(GrowthAgentService $agent): View
    {
        $this->authorizeAdmin();

        $channels = $agent->getChannelStatus();
        $matches = array_map(function (array $m) use ($agent) {
            $m['agent_schedule'] = $agent->describeMatchScheduleStatus($m);
            return $m;
        }, $agent->discoverTargetMatches(8));
        $articles = Article::where('status', 'published')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        $packs = [];
        foreach ($articles as $art) {
            $packs[$art->id] = $agent->buildPromotionPack($art);
        }

        return view('admin.growth-agent', [
            'channels' => $channels,
            'matches' => $matches,
            'articles' => $articles,
            'packs' => $packs,
            'autoEnabled' => (bool) config('services.growth_agent.enabled', false) || trim((string) config('services.growth_agent.cron_secret', '')) !== '',
            'autoReelEnabled' => (bool) config('services.growth_agent.auto_reel', false),
        ]);
    }

    public function runNow(Request $request, GrowthAgentService $agent): RedirectResponse
    {
        $this->authorizeAdmin();

        $broadcast = $request->boolean('broadcast', false);
        $autoReel = $request->boolean('auto_reel', false);
        $limit = max(1, min(3, (int) $request->input('limit', 1)));

        $results = $agent->runMatchCycle($broadcast, $limit, Auth::id(), $autoReel, false);
        $count = count($results);

        if ($count === 0) {
            return redirect()
                ->route('growth.index')
                ->with('agent_status', 'Scan complete: no new match articles needed right now (recent matches already covered).');
        }

        $details = array_map(function (array $r) {
            $tag = "[{$r['phase']}] {$r['match_name']}";
            if (!empty($r['auto_reel'])) {
                $reelMsg = !empty($r['auto_reel']['ok'])
                    ? 'Auto-Reel ✅'
                    : ('Auto-Reel ⚠️ ' . ($r['auto_reel']['reason'] ?? 'skipped'));
                $tag .= " ({$reelMsg})";
            }
            return $tag;
        }, $results);

        return redirect()
            ->route('growth.index')
            ->with('agent_status', "Generated {$count} article(s) + pinged IndexNow: " . implode(' | ', $details));
    }

    public function broadcastArticle(Article $article, GrowthAgentService $agent): RedirectResponse
    {
        $this->authorizeAdmin();

        $res = $agent->broadcastArticle($article);
        $parts = [];
        if (!empty($res['telegram']['ok'])) {
            $parts[] = 'Telegram ✅';
        } elseif (empty($res['telegram']['skipped'])) {
            $parts[] = 'Telegram ⚠️ ' . ($res['telegram']['message'] ?? 'failed');
        }
        if (!empty($res['facebook']['ok'])) {
            $parts[] = 'Facebook Page ✅';
        } elseif (empty($res['facebook']['skipped'])) {
            $parts[] = 'Facebook ⚠️ ' . ($res['facebook']['message'] ?? 'failed');
        }

        $summary = !empty($parts)
            ? implode(' | ', $parts)
            : 'No broadcast channels configured yet (set TELEGRAM_BOT_TOKEN or connect Facebook Page).';

        return redirect()
            ->route('growth.index')
            ->with('agent_status', "Broadcast result for \"{$article->title}\": {$summary}");
    }
}
