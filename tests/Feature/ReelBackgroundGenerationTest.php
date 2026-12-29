<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReelBackgroundGenerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_slide_bgs_requires_admin(): void
    {
        $payload = [
            'slides' => [
                ['headline' => 'Powerplay Sixes', 'subtext' => 'Explosive start', 'voiceover' => 'Powerplay assault'],
            ],
        ];

        $this->postJson(route('reels.generate-slide-bgs'), $payload)
            ->assertStatus(401);

        $admin = User::factory()->create(['is_admin' => true]);
        $regularUser = User::factory()->create(['is_admin' => false, 'email' => 'fan@example.com']);
        $this->actingAs($regularUser)
            ->postJson(route('reels.generate-slide-bgs'), $payload)
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson(route('reels.generate-slide-bgs'), $payload)
            ->assertOk();
    }

    public function test_generate_slide_bgs_falls_back_seamlessly_without_gemini_key(): void
    {
        Config::set('services.gemini.api_key', '');
        $admin = User::factory()->create(['is_admin' => true]);

        $slides = [
            [
                'headline' => 'Massive Sixer In Powerplay!',
                'subtext' => 'Lofted boundary blitz under floodlights.',
                'voiceover' => 'Powerplay mein toofani batting ne match palat diya.',
            ],
            [
                'headline' => 'Death-Overs Yorker Masterclass',
                'subtext' => 'Pinpoint bowling shatters stumps.',
                'voiceover' => 'Aakhiri overs ki sateek yorker ne wicket uda diya.',
            ],
            [
                'headline' => 'Captaincy Chess Trap Works',
                'subtext' => 'Smart field placement chokes singles.',
                'voiceover' => 'Captain ki tactical field placement ne pressure banaya.',
            ],
            [
                'headline' => 'IPL 2027 Auction Purse Battle',
                'subtext' => 'Franchises target marquee stars in Goa.',
                'voiceover' => 'Sabse badi auction race shuru ho chuki hai.',
            ],
            [
                'headline' => 'Follow CricApp.in For Live Scores',
                'subtext' => 'Ball-by-ball updates & match analysis.',
                'voiceover' => 'Live updates ke liye CricApp dot in par judiye.',
            ],
        ];

        $response = $this->actingAs($admin)
            ->postJson(route('reels.generate-slide-bgs'), ['slides' => $slides]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('used_gemini', false)
            ->assertJsonCount(5, 'slides');

        $returnedSlides = $response->json('slides');
        $seeds = [];
        $moods = [];
        $angles = [];
        $urls = [];

        foreach ($returnedSlides as $item) {
            $this->assertFalse($item['used_gemini']);
            $this->assertIsInt($item['seed']);
            $this->assertNotEmpty($item['prompt']);
            $this->assertNotEmpty($item['image_url']);

            $lowerPrompt = strtolower($item['prompt']);
            $this->assertStringContainsString('9:16', $lowerPrompt);
            $this->assertStringContainsString('no text', $lowerPrompt);
            $this->assertStringContainsString('no letters', $lowerPrompt);
            $this->assertStringContainsString('no logos', $lowerPrompt);
            $this->assertStringContainsString('no watermarks', $lowerPrompt);
            $this->assertStringContainsString('dark', $lowerPrompt);

            $expectedUrl = 'https://image.pollinations.ai/prompt/'
                . rawurlencode($item['prompt'])
                . '?width=1080&height=1920&nologo=true&seed='
                . $item['seed'];
            $this->assertSame($expectedUrl, $item['image_url']);

            $seeds[] = $item['seed'];
            $moods[] = strtolower($item['mood']);
            $angles[] = strtolower($item['angle']);
            $urls[] = $item['image_url'];
        }

        $this->assertCount(5, array_unique($seeds));
        $this->assertCount(5, array_unique($moods));
        $this->assertCount(5, array_unique($angles));
        $this->assertCount(5, array_unique($urls));
    }

    public function test_single_slide_regeneration_respects_exclusions(): void
    {
        Config::set('services.gemini.api_key', '');
        $admin = User::factory()->create(['is_admin' => true]);

        $response = $this->actingAs($admin)
            ->postJson(route('reels.generate-slide-bgs'), [
                'slides' => [
                    [
                        'headline' => 'Spinners Turn The Match',
                        'subtext' => 'Googly grips dry pitch surface.',
                        'voiceover' => 'Dry pitch par spin ne khel badal diya.',
                    ],
                ],
                'exclude_seeds' => [123456, 654321],
                'exclude_moods' => ['electric emerald and cool indigo stadium floodlights'],
                'exclude_angles' => ['extreme low-angle worm-eye perspective'],
            ]);

        $response->assertOk()->assertJsonCount(1, 'slides');
        $slide = $response->json('slides.0');
        $this->assertNotContains($slide['seed'], [123456, 654321]);
        $this->assertNotSame('electric emerald and cool indigo stadium floodlights', strtolower($slide['mood']));
        $this->assertNotSame('extreme low-angle worm-eye perspective', strtolower($slide['angle']));
    }

    public function test_uses_gemini_api_when_key_configured_and_falls_back_on_error(): void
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
                                    [
                                        'index' => 0,
                                        'angle' => 'low-angle pitch view',
                                        'mood' => 'neon emerald floodlights',
                                        'prompt' => 'cricket batter hitting a soaring six under glowing stadium floodlights at night',
                                    ],
                                    [
                                        'index' => 1,
                                        'angle' => 'telephoto close-up',
                                        'mood' => 'misty cobalt spotlight',
                                        'prompt' => 'glowing red cricket ball streaking past shattered stumps in stadium mist',
                                    ],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200)
                ->push(['error' => 'Server Error'], 500),
        ]);

        $slides = [
            ['headline' => 'Huge Six', 'subtext' => 'Massive hit', 'voiceover' => 'Big six!'],
            ['headline' => 'Clean Bowled', 'subtext' => 'Stumps flying', 'voiceover' => 'Out!'],
        ];

        $okResp = $this->actingAs($admin)->postJson(route('reels.generate-slide-bgs'), ['slides' => $slides]);
        $okResp->assertOk()
            ->assertJsonPath('used_gemini', true)
            ->assertJsonPath('slides.0.used_gemini', true)
            ->assertJsonPath('slides.1.used_gemini', true);

        $this->assertStringContainsString(
            'cricket batter hitting a soaring six under glowing stadium floodlights at night',
            strtolower($okResp->json('slides.0.prompt'))
        );

        // Second call hits 500 from Gemini -> graceful keyword fallback
        $fallbackResp = $this->actingAs($admin)->postJson(route('reels.generate-slide-bgs'), ['slides' => $slides]);
        $fallbackResp->assertOk()
            ->assertJsonPath('used_gemini', false)
            ->assertJsonPath('slides.0.used_gemini', false)
            ->assertJsonPath('slides.1.used_gemini', false);
    }

    public function test_reel_studio_page_exposes_generate_bgs_endpoint_and_loader(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get(route('reels.index'))
            ->assertOk()
            ->assertSee('data-generate-bgs-url="' . route('reels.generate-slide-bgs') . '"', false)
            ->assertSee('id="reel-preview-bg-loader"', false);
    }

    public function test_proxy_image_recovers_from_pollinations_402_with_dynamic_9_16_jpeg(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        Http::fake([
            'image.pollinations.ai/*' => Http::response([
                'status' => 402,
                'success' => false,
                'error' => ['code' => 'FREE_LIMIT'],
            ], 402),
            '*' => Http::response([], 503),
        ]);

        $pollinationsUrl = 'https://image.pollinations.ai/prompt/cricket%20stadium%20floodlights%2C%20crimson%20glow?width=1080&height=1920&nologo=true&seed=777123';

        $resp = $this->actingAs($admin)
            ->get(route('reels.proxy-image', ['url' => $pollinationsUrl]));

        $resp->assertOk();
        $this->assertSame('image/jpeg', $resp->headers->get('Content-Type'));
        $bytes = $resp->getContent();
        $this->assertGreaterThan(5000, strlen($bytes));
        $im = @imagecreatefromstring($bytes);
        $this->assertNotFalse($im);
        $this->assertSame(720, imagesx($im));
        $this->assertSame(1280, imagesy($im));
        imagedestroy($im);
    }

    public function test_supports_16_9_youtube_landscape_backgrounds_and_studio_selector(): void
    {
        Config::set('services.gemini.api_key', '');
        $admin = User::factory()->create(['is_admin' => true]);

        $bgResp = $this->actingAs($admin)->postJson(route('reels.generate-slide-bgs'), [
            'aspect_ratio' => '16:9',
            'slides' => [
                ['headline' => 'IPL 2027 Deep Analysis', 'subtext' => 'Full auction breakdown', 'voiceover' => 'Full tactical guide.'],
            ],
        ]);

        $bgResp->assertOk();
        $slide = $bgResp->json('slides.0');
        $this->assertStringContainsString('16:9', strtolower($slide['prompt']));
        $this->assertStringContainsString('width=1920&height=1080', $slide['image_url']);

        Http::fake([
            'image.pollinations.ai/*' => Http::response(['status' => 402], 402),
            '*' => Http::response([], 503),
        ]);

        $proxyResp = $this->actingAs($admin)
            ->get(route('reels.proxy-image', ['url' => $slide['image_url']]));
        $proxyResp->assertOk();
        $im = @imagecreatefromstring($proxyResp->getContent());
        $this->assertNotFalse($im);
        $this->assertSame(1280, imagesx($im));
        $this->assertSame(720, imagesy($im));
        imagedestroy($im);

        $this->actingAs($admin)
            ->get(route('reels.index'))
            ->assertOk()
            ->assertSee('id="reel-aspect-ratio"', false);
    }
}
