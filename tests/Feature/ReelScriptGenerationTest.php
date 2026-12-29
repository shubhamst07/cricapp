<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReelScriptGenerationTest extends TestCase
{
    use RefreshDatabase;

    private function countWords(string $text): int
    {
        return count(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    public function test_generate_script_requires_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $fan = User::factory()->create(['is_admin' => false, 'email' => 'fan@example.com']);

        $payload = [
            'title' => 'IPL 2027 Auction Twist',
            'excerpt' => 'BCCI locks 282 players for 66 slots.',
            'content' => 'Big purse battle ahead.',
        ];

        $this->actingAs($fan)
            ->postJson(route('reels.generate-script'), $payload)
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson(route('reels.generate-script'), $payload)
            ->assertOk();
    }

    public function test_generate_script_fallback_enforces_high_retention_rules_without_gemini_key(): void
    {
        Config::set('services.gemini.api_key', '');
        $admin = User::factory()->create(['is_admin' => true]);

        // Fake external translate calls as down so test stays fast & verifies offline Devanagari fallback
        Http::fake([
            '*' => Http::response([], 503),
        ]);

        $response = $this->actingAs($admin)->postJson(route('reels.generate-script'), [
            'title' => 'IPL 2027 Final Shortlist: 282 Players, 66 Slots & Hardik Pandya Trade',
            'excerpt' => 'BCCI trimmed 1,220 entries to 282 players for the Goa mini-auction with ₹297.95 crore on the table.',
            'content' => "### Purse Battle\nTen franchises will chase 66 remaining squad slots including 25 overseas spots with a combined ₹297.95 crore purse.\n\n### Surprise Captaincy Move\nHowever, Hardik Pandya joining Punjab Kings under Shreyas Iyer completely shifted pre-auction tactical plans.\n\n### Marquee ₹2 Crore Bracket\nOnly two Indian pacers entered the top ₹2 crore bracket alongside 23 overseas stars.",
            'variant' => 0,
            'voice' => 'hi-IN-MadhurNeural',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('used_gemini', false)
            ->assertJsonCount(5, 'slides');

        $slides = $response->json('slides');

        // Slide 1 (Hook): 12–18 words
        $hookEnWords = $this->countWords($slides[0]['english_vo']);
        $hookHiWords = $this->countWords($slides[0]['hindi_vo']);
        $this->assertGreaterThanOrEqual(12, $hookEnWords);
        $this->assertLessThanOrEqual(18, $hookEnWords);
        $this->assertGreaterThanOrEqual(12, $hookHiWords);
        $this->assertLessThanOrEqual(18, $hookHiWords);
        $this->assertMatchesRegularExpression('/[\x{0900}-\x{097F}]/u', $slides[0]['hindi_vo']);

        // Middle Slides (1..3): 15–22 words and 5.0–8.0s
        for ($i = 1; $i <= 3; $i++) {
            $enWords = $this->countWords($slides[$i]['english_vo']);
            $hiWords = $this->countWords($slides[$i]['hindi_vo']);
            $this->assertGreaterThanOrEqual(15, $enWords, "Slide {$i} english_vo word count");
            $this->assertLessThanOrEqual(22, $enWords, "Slide {$i} english_vo word count");
            $this->assertGreaterThanOrEqual(15, $hiWords, "Slide {$i} hindi_vo word count");
            $this->assertLessThanOrEqual(22, $hiWords, "Slide {$i} hindi_vo word count");
            $this->assertGreaterThanOrEqual(5.0, (float) $slides[$i]['sec']);
            $this->assertLessThanOrEqual(8.0, (float) $slides[$i]['sec']);
            $this->assertMatchesRegularExpression('/[\x{0900}-\x{097F}]/u', $slides[$i]['hindi_vo']);
        }

        // Final Slide (Outro): debate question + cricapp.in
        $this->assertStringContainsString('?', $slides[4]['english_vo']);
        $this->assertStringContainsString('cricapp.in', strtolower($slides[4]['english_vo']));
        $this->assertStringContainsString('?', $slides[4]['hindi_vo']);
        $this->assertStringContainsString('cricapp.in', strtolower($slides[4]['hindi_vo']));
    }

    public function test_generate_script_for_article_supports_variant_rotation(): void
    {
        Config::set('services.gemini.api_key', '');
        $admin = User::factory()->create(['is_admin' => true]);

        Http::fake(['*' => Http::response([], 503)]);

        $article = Article::create([
            'user_id' => $admin->id,
            'title' => 'India vs Australia: 3 Tactical Shifts Behind The 42-Run Win',
            'slug' => 'india-vs-australia-tactical-shifts',
            'category' => 'Match Analysis',
            'excerpt' => 'India defended 178 with razor-sharp death bowling and smart powerplay matchups.',
            'content' => "## Powerplay Squeeze\nIndia conceded just 34 runs in the first six overs.\n\n## Spin Trap\nMiddle overs yielded 4 wickets on dry turf.\n\n## Death Yorkers\nJasprit Bumrah nailed 9 yorkers in the final 3 overs.",
            'status' => 'published',
            'published_at' => now(),
        ]);

        $v0 = $this->actingAs($admin)->postJson(route('reels.generate-script'), [
            'article_id' => $article->id,
            'variant' => 0,
        ])->assertOk()->json('slides');

        $v1 = $this->actingAs($admin)->postJson(route('reels.generate-script'), [
            'article_id' => $article->id,
            'variant' => 1,
        ])->assertOk()->json('slides');

        $this->assertNotSame($v0[0]['english_vo'], $v1[0]['english_vo']);
        $this->assertNotSame($v0[4]['english_vo'], $v1[4]['english_vo']);
    }

    public function test_generate_script_uses_gemini_when_configured_and_falls_back_on_error(): void
    {
        Config::set('services.gemini.api_key', 'fake-gemini-key');
        $admin = User::factory()->create(['is_admin' => true]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'slides' => [
                                        [
                                            'badge' => 'HOOK',
                                            'headline' => '282 Players, One Huge Trade',
                                            'subtext' => 'Goa mini-auction shakes up IPL 2027.',
                                            'hindi_vo' => 'रुकिए, क्या आपने 282 खिलाड़ियों वाली यह लिस्ट देखी? एक बड़े ट्रेड ने पूरा खेल पलट दिया!',
                                            'english_vo' => 'Wait—did you see this 282-player shortlist? One massive trade just flipped the entire IPL auction!',
                                            'sec' => 5.0,
                                        ],
                                        [
                                            'badge' => 'PURSE SPLIT',
                                            'headline' => '₹297.95 Cr For 66 Slots',
                                            'subtext' => 'Ten teams battle for 25 overseas spots.',
                                            'hindi_vo' => 'सभी दस टीमें मिलकर सिर्फ 66 खाली जगहों के लिए करीब 298 करोड़ रुपये खर्च करने जा रही हैं।',
                                            'english_vo' => 'All ten franchises are fighting over just 66 open squad slots with nearly 298 crore rupees ready.',
                                            'sec' => 6.0,
                                        ],
                                        [
                                            'badge' => 'CAPTAIN TWIST',
                                            'headline' => 'Pandya Joins Iyer At PBKS',
                                            'subtext' => 'Pre-auction trade reshapes middle order.',
                                            'hindi_vo' => 'असली ट्विस्ट तब आया जब हार्दिक पंड्या ने श्रेयस अय्यर की कप्तानी में पंजाब किंग्स से हाथ मिलाया।',
                                            'english_vo' => 'The biggest twist came when Hardik Pandya teamed up under captain Shreyas Iyer at Punjab Kings.',
                                            'sec' => 6.5,
                                        ],
                                        [
                                            'badge' => 'MARQUEE STARS',
                                            'headline' => 'Only Two Indian ₹2 Cr Pacers',
                                            'subtext' => '23 overseas stars headline top bracket.',
                                            'hindi_vo' => 'सबसे ऊंचे दो करोड़ बेस प्राइस ब्रैकेट में 23 विदेशी सितारों के साथ सिर्फ दो भारतीय गेंदबाज हैं।',
                                            'english_vo' => 'Inside the top two-crore bracket, 23 overseas stars sit alongside only two Indian capped fast bowlers.',
                                            'sec' => 6.0,
                                        ],
                                        [
                                            'badge' => 'YOUR TAKE?',
                                            'headline' => 'Strongest Auction Squad?',
                                            'subtext' => 'Comment below & follow live updates on cricapp.in.',
                                            'hindi_vo' => 'आपके हिसाब से किस टीम का पर्स सबसे मज़बूत है? कमेंट में बताएं और लाइव अपडेट्स cricapp.in पर देखें।',
                                            'english_vo' => 'Which franchise enters Goa with the smartest plan? Comment below and follow live auction updates on cricapp.in.',
                                            'sec' => 5.5,
                                        ],
                                    ],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push(['error' => 'Unavailable'], 500),
            '*' => Http::response([], 503),
        ]);

        $payload = [
            'title' => 'IPL 2027 Shortlist',
            'excerpt' => '282 players shortlisted for 66 slots.',
            'content' => 'Ten teams enter Goa auction.',
        ];

        $this->actingAs($admin)
            ->postJson(route('reels.generate-script'), $payload)
            ->assertOk()
            ->assertJsonPath('used_gemini', true)
            ->assertJsonCount(5, 'slides');

        $this->actingAs($admin)
            ->postJson(route('reels.generate-script'), $payload)
            ->assertOk()
            ->assertJsonPath('used_gemini', false)
            ->assertJsonCount(5, 'slides');
    }

    public function test_studio_exposes_generate_script_endpoint(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get(route('reels.index'))
            ->assertOk()
            ->assertSee('data-generate-script-url="' . route('reels.generate-script') . '"', false);
    }
}
