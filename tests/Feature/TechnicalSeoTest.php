<?php

namespace Tests\Feature;

use App\Models\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicalSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_emit_single_clean_self_referencing_canonical_and_branded_title(): void
    {
        $article = Article::create([
            'title' => 'IPL 2027 Auction Recap',
            'slug' => 'ipl-2027-auction-recap-seo-test',
            'category' => 'IPL 2027',
            'excerpt' => 'Complete auction recap.',
            'content' => 'Full breakdown of squads.',
            'status' => 'published',
            'published_at' => now(),
        ]);

        // 1. Homepage with tracking query params -> self canonical = root, single canonical tag, no "- Laravel"
        $home = $this->get('/?utm_source=instagram&fbclid=xyz');
        $home->assertOk();
        $homeHtml = $home->getContent();
        $this->assertSame(1, substr_count($homeHtml, 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="' . url('/') . '">', $homeHtml);
        $this->assertStringNotContainsString('- Laravel', $homeHtml);
        $this->assertStringContainsString('adsbygoogle.js', $homeHtml);

        // 2. Live scores with section & utm query params -> self canonical = /live-scores (no query string)
        $live = $this->get('/live-scores?section=local&utm_source=google');
        $live->assertOk();
        $liveHtml = $live->getContent();
        $this->assertSame(1, substr_count($liveHtml, 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="' . route('live-scores.index') . '">', $liveHtml);
        $this->assertSame(1, preg_match('/<link rel="canonical" href="([^"]+)">/', $liveHtml, $liveCanonMatch));
        $this->assertStringNotContainsString('?', $liveCanonMatch[1]);

        // 3. Articles index & detail with query params -> clean canonical without query string
        $articlesIdx = $this->get('/articles?utm_medium=social');
        $articlesIdx->assertOk();
        $this->assertSame(1, substr_count($articlesIdx->getContent(), 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="' . route('articles.index') . '">', $articlesIdx->getContent());

        $articleShow = $this->get('/articles/' . $article->slug . '?utm_campaign=reel');
        $articleShow->assertOk();
        $articleHtml = $articleShow->getContent();
        $this->assertSame(1, substr_count($articleHtml, 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="' . route('articles.show', $article->slug) . '">', $articleHtml);

        // 4. Guest/login page -> single clean canonical without query string, no "- Laravel"
        $login = $this->get('/login?utm_source=share');
        $login->assertOk();
        $loginHtml = $login->getContent();
        $this->assertSame(1, substr_count($loginHtml, 'rel="canonical"'));
        $this->assertStringContainsString('<link rel="canonical" href="' . route('login') . '">', $loginHtml);
        $this->assertStringNotContainsString('- Laravel', $loginHtml);
    }

    public function test_robots_txt_allows_public_pages_disallows_admin_and_login_and_points_to_sitemap(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertIsString($robots);
        $this->assertStringContainsString('User-agent: *', $robots);
        $this->assertStringContainsString('Allow: /', $robots);
        $this->assertStringContainsString('Disallow: /admin/', $robots);
        $this->assertStringContainsString('Disallow: /login/', $robots);
        $this->assertStringContainsString('Sitemap: https://cricapp.in/sitemap.xml', $robots);
    }
}
