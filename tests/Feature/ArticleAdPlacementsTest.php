<?php

namespace Tests\Feature;

use App\Models\Article;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ArticleAdPlacementsTest extends TestCase
{
    private function makeArticle(string $content): Article
    {
        $article = new Article([
            'title' => 'India vs Australia Match Preview',
            'slug' => 'india-vs-australia-match-preview',
            'category' => 'Match Preview',
            'excerpt' => 'Complete pitch report, playing XI, and key battles.',
            'content' => $content,
            'author_name' => 'CricApp Editorial',
            'views_count' => 100,
            'is_featured' => false,
            'tags' => 'IND vs AUS,Cricket',
        ]);
        $article->published_at = Carbon::parse('2026-12-14 09:00:00');
        $article->created_at = $article->published_at;
        $article->updated_at = $article->published_at;

        return $article;
    }

    public function test_renders_three_ad_placements_with_faq_section(): void
    {
        config()->set('services.adsense.client_id', 'ca-pub-7211778841091994');
        config()->set('services.adsense.article_top_slot', '1111111111');
        config()->set('services.adsense.article_in_slot', '2222222222');
        config()->set('services.adsense.article_in_is_fluid', true);
        config()->set('services.adsense.article_bottom_slot', '3333333333');

        $content = <<<'MD'
## Pitch Report
The surface offers good bounce early on.

## Key Players
Watch out for the top-order batters.

## Probable Playing XI
Both teams are likely to stick to their winning combinations.

## Frequently Asked Questions
### When does the match start?
The match starts at 7:30 PM IST.
MD;

        $html = view('articles.show', [
            'article' => $this->makeArticle($content),
            'relatedArticles' => collect(),
            'isAdmin' => false,
        ])->render();

        $topPos = strpos($html, 'data-ad-placement="above-the-fold"');
        $contentPos = strpos($html, 'id="article-content"');
        $h2SecondPos = strpos($html, 'Key Players');
        $inPos = strpos($html, 'data-ad-placement="in-article"');
        $h2ThirdPos = strpos($html, 'Probable Playing XI');
        $preFaqPos = strpos($html, 'data-ad-placement="pre-faq"');
        $faqPos = strpos($html, 'Frequently Asked Questions');

        $this->assertNotFalse($topPos);
        $this->assertNotFalse($contentPos);
        $this->assertNotFalse($inPos);
        $this->assertNotFalse($preFaqPos);

        $this->assertLessThan($contentPos, $topPos);
        $this->assertGreaterThan($h2SecondPos, $inPos);
        $this->assertLessThan($h2ThirdPos, $inPos);
        $this->assertLessThan($faqPos, $preFaqPos);
        $this->assertStringContainsString('data-ad-layout="in-article"', $html);
        $this->assertStringContainsString('data-ad-slot="1111111111"', $html);
        $this->assertStringContainsString('data-ad-slot="2222222222"', $html);
        $this->assertStringContainsString('data-ad-slot="3333333333"', $html);
    }

    public function test_renders_three_ad_placements_without_faq_section(): void
    {
        config()->set('services.adsense.client_id', 'ca-pub-7211778841091994');
        config()->set('services.adsense.article_top_slot', '1111111111');
        config()->set('services.adsense.article_in_slot', '1111111111');
        config()->set('services.adsense.article_in_is_fluid', false);
        config()->set('services.adsense.article_bottom_slot', '1111111111');

        $content = <<<'MD'
First paragraph with match context.

## Section One
Details about batting.

## Section Two
Details about bowling.
MD;

        $html = view('articles.show', [
            'article' => $this->makeArticle($content),
            'relatedArticles' => collect(),
            'isAdmin' => false,
        ])->render();

        $this->assertSame(3, substr_count($html, 'data-ad-placement='));
        $this->assertStringContainsString('data-ad-placement="above-the-fold"', $html);
        $this->assertStringContainsString('data-ad-placement="in-article"', $html);
        $this->assertStringContainsString('data-ad-placement="pre-faq"', $html);
    }

    public function test_skips_manual_ad_containers_when_slots_are_not_configured(): void
    {
        config()->set('services.adsense.client_id', 'ca-pub-7211778841091994');
        config()->set('services.adsense.article_top_slot', null);
        config()->set('services.adsense.article_in_slot', null);
        config()->set('services.adsense.article_bottom_slot', null);

        $html = view('articles.show', [
            'article' => $this->makeArticle("## Heading\nBody text."),
            'relatedArticles' => collect(),
            'isAdmin' => false,
        ])->render();

        $this->assertStringNotContainsString('data-ad-placement=', $html);
    }

    public function test_renders_markdown_pipe_tables_as_html_table(): void
    {
        $content = <<<'MD'
Intro text.

| Detail | Travis Head PSL Offer Summary |
| :--- | :--- |
| **Franchise** | Multan Sultans (PSL) |
| **Total Contract Value** | **AUD 23.2 Million** (~₹138.46 Crore) |
MD;

        $html = view('articles.show', [
            'article' => $this->makeArticle($content),
            'relatedArticles' => collect(),
            'isAdmin' => false,
        ])->render();

        $this->assertStringContainsString('<table', $html);
        $this->assertStringContainsString('<thead', $html);
        $this->assertStringContainsString('<tbody', $html);
        $this->assertStringContainsString('Travis Head PSL Offer Summary', $html);
        $this->assertStringContainsString('Multan Sultans (PSL)', $html);
        $this->assertStringNotContainsString('| :--- | :--- |', $html);
    }

    public function test_article_view_includes_live_scores_funnel_cta(): void
    {
        $html = view('articles.show', [
            'article' => $this->makeArticle("## Match Analysis\nSome analysis."),
            'relatedArticles' => collect(),
            'isAdmin' => false,
        ])->render();

        $this->assertStringContainsString(route('live-scores.index'), $html);
        $this->assertStringContainsString('Live Scores →', $html);
        $this->assertStringContainsString('🔴 Open Live Scores →', $html);
    }
}
