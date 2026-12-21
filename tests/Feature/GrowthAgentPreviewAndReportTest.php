<?php

namespace Tests\Feature;

use App\Services\ArticleGeneratorService;
use App\Services\CricketDataService;
use App\Services\GrowthAgentService;
use App\Services\IndexNowService;
use App\Services\ServerReelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class GrowthAgentPreviewAndReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_article_includes_seo_keywords_table_and_faq(): void
    {
        $cricket = $this->createMock(CricketDataService::class);
        $indexNow = $this->createMock(IndexNowService::class);
        $serverReel = $this->createMock(ServerReelService::class);

        $service = new GrowthAgentService($cricket, new ArticleGeneratorService(), $indexNow, $serverReel);

        $article = $service->generateMatchArticle([
            'id' => '998877',
            'name' => 'Australia vs India',
            'series' => 'Border-Gavaskar Trophy 2026',
            'venue' => 'Melbourne Cricket Ground',
            'status' => 'Match starts at 05:00 GMT',
            'matchType' => 'test',
            'matchStarted' => false,
            'matchEnded' => false,
        ], 'preview');

        $this->assertNotNull($article);
        $this->assertStringContainsString('Match Preview', $article->title);
        $this->assertStringContainsString('Playing XI', $article->title);
        $this->assertStringContainsString('Pitch Report', $article->title);
        $this->assertStringContainsString('Prediction', $article->title);
        $this->assertStringContainsString('Australia vs India Playing XI', $article->tags);
        $this->assertStringContainsString('Australia vs India Pitch Report', $article->tags);
        $this->assertStringContainsString('| Detail | Match Information |', $article->content);
        $this->assertStringContainsString('Fantasy / Key Player Roles', $article->content);
        $this->assertStringContainsString('Frequently Asked Questions (FAQ)', $article->content);
    }

    public function test_post_match_summary_generates_in_cron_mode_with_top_performers_tables(): void
    {
        Cache::flush();

        $endedMatch = [
            'id' => '776655',
            'name' => 'England vs South Africa',
            'series' => 'ENG tour of SA 2026',
            'venue' => 'Centurion Park',
            'status' => 'England won by 42 runs',
            'matchType' => 'odi',
            'matchStarted' => true,
            'matchEnded' => true,
            'score' => [
                ['inning' => 'England Inning 1', 'r' => 312, 'w' => 6, 'o' => '50.0'],
                ['inning' => 'South Africa Inning 1', 'r' => 270, 'w' => 10, 'o' => '45.2'],
            ],
        ];

        $cricket = $this->createMock(CricketDataService::class);
        $cricket->method('getCurrentMatches')->willReturn([$endedMatch]);
        $cricket->method('getUpcomingMatches')->willReturn([]);
        $cricket->method('getMatchScorecard')->with('776655')->willReturn([
            'data' => [
                'innings' => [
                    [
                        'batsmen' => [
                            ['name' => 'Joe Root', 'runs' => 118, 'balls' => 102, 'sr' => 115.7],
                            ['name' => 'Aiden Markram', 'runs' => 76, 'balls' => 69, 'sr' => 110.1],
                        ],
                        'bowlers' => [
                            ['name' => 'Mark Wood', 'wickets' => 4, 'runs' => 49, 'overs' => '9.2', 'econ' => 5.25],
                        ],
                    ],
                ],
            ],
        ]);

        $indexNow = $this->createMock(IndexNowService::class);
        $indexNow->method('pingUrls')->willReturn(true);
        $serverReel = $this->createMock(ServerReelService::class);

        $service = new GrowthAgentService($cricket, new ArticleGeneratorService(), $indexNow, $serverReel);

        $processed = $service->runMatchCycle(false, 2, null, false, true);
        $this->assertCount(1, $processed);
        $this->assertSame('report', $processed[0]['phase']);

        $article = \App\Models\Article::find($processed[0]['article_id']);
        $this->assertNotNull($article);
        $this->assertSame('Match Report', $article->category);
        $this->assertStringContainsString('Match Summary & Highlights', $article->title);
        $this->assertStringContainsString('Joe Root', $article->content);
        $this->assertStringContainsString('Mark Wood', $article->content);
        $this->assertStringContainsString('Top Batting Performances', $article->content);
        $this->assertStringContainsString('Best Bowling Figures', $article->content);
        $this->assertStringContainsString('| **England Inning 1** | **312/6** | 50.0 | 6.24 |', $article->content);

        // Second cycle must dedupe and skip already-generated post-match summary
        $secondCycle = $service->runMatchCycle(false, 2, null, false, true);
        $this->assertCount(0, $secondCycle);
    }

    public function test_navigation_shows_growth_agent_link_only_to_admins(): void
    {
        $admin = \App\Models\User::factory()->create(['is_admin' => true]);
        $user = \App\Models\User::factory()->create(['is_admin' => false]);

        $this->actingAs($admin)->view('layouts.navigation')
            ->assertSee('Growth Agent (Admin)')
            ->assertSee(route('growth.index'));

        $this->actingAs($user)->view('layouts.navigation')
            ->assertDontSee('Growth Agent (Admin)')
            ->assertDontSee(route('growth.index'));
    }

    public function test_report_uses_status_text_instead_of_raw_completed_enum(): void
    {
        $cricket = $this->createMock(CricketDataService::class);
        $indexNow = $this->createMock(IndexNowService::class);
        $serverReel = $this->createMock(ServerReelService::class);

        $service = new GrowthAgentService($cricket, new ArticleGeneratorService(), $indexNow, $serverReel);

        $withStatusText = $service->generateMatchArticle([
            'id' => '554433',
            'name' => 'England vs South Africa',
            'series' => 'SA v ENG 2026-27',
            'venue' => 'Centurion',
            'status' => 'completed',
            'status_text' => 'South Africa won by 5 wickets',
            'matchType' => 'test',
            'matchStarted' => true,
            'matchEnded' => true,
        ], 'report');

        $this->assertStringContainsString('South Africa won by 5 wickets', $withStatusText->content);
        $this->assertStringNotContainsString('Final result: **completed**', $withStatusText->content);

        $withoutStatusText = $service->generateMatchArticle([
            'id' => '554434',
            'name' => 'India vs Australia',
            'series' => 'BGT 2026-27',
            'venue' => 'MCG',
            'status' => 'completed',
            'matchType' => 'test',
            'matchStarted' => true,
            'matchEnded' => true,
        ], 'report');

        $this->assertStringNotContainsString('Final result: **completed**', $withoutStatusText->content);
        $this->assertStringContainsString('Match Completed', $withoutStatusText->content);
    }
}
