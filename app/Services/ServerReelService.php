<?php

namespace App\Services;

use App\Models\Article;
use App\Models\SocialConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;

class ServerReelService
{
    public function __construct(
        protected ReelScriptService $scriptService,
        protected SocialPublishService $socialPublish
    ) {
    }

    /**
     * Render a lightweight 720x1280 MP4 reel with neural Hindi voiceover and publish to connected YT/IG.
     */
    public function generateAndPublishForArticle(Article $article, int $maxDailyReels = 2): array
    {
        $ytConn = SocialConnection::activeFor('youtube');
        $igConn = SocialConnection::activeFor('instagram');
        if (!$ytConn && !$igConn) {
            return ['skipped' => true, 'reason' => 'No YouTube or Instagram connection active.'];
        }

        $dailyKey = 'growth_auto_reel_count_' . now()->format('Y-m-d');
        $todayCount = (int) Cache::get($dailyKey, 0);
        if ($todayCount >= $maxDailyReels) {
            return ['skipped' => true, 'reason' => "Daily auto-reel limit ({$maxDailyReels}) reached."];
        }

        $tmpDir = storage_path('app/tmp_reels/' . Str::random(10));
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0775, true);
        }

        try {
            $project = $this->scriptService->buildFromArticle($article, 0, 'hi-IN-MadhurNeural');
            $slides = array_slice($project['slides'] ?? [], 0, 4);
            $lines = [];
            foreach ($slides as $s) {
                $line = trim((string) ($s['narration_hi'] ?? $s['narration'] ?? $s['headline'] ?? ''));
                if ($line !== '') {
                    $lines[] = $line;
                }
            }
            $spokenText = trim(implode(' ', $lines));
            if ($spokenText === '') {
                $spokenText = $article->title . '. ' . ($article->excerpt ?: 'CricApp par poori match preview padhein.');
            }

            $mp3Path = $tmpDir . '/voice.mp3';
            if (!$this->synthesizeVoiceMp3($spokenText, $mp3Path)) {
                return ['ok' => false, 'reason' => 'Neural TTS synthesis unavailable.'];
            }

            $imgPath = $tmpDir . '/cover.jpg';
            $coverUrl = (string) ($article->cover_image_url ?: 'https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80');
            if (!$this->downloadCoverImage($coverUrl, $imgPath)) {
                return ['ok' => false, 'reason' => 'Could not download cover image for reel.'];
            }

            $mp4Path = $tmpDir . '/reel.mp4';
            if (!$this->renderLightweightMp4($imgPath, $mp3Path, $mp4Path)) {
                return ['ok' => false, 'reason' => 'FFmpeg render failed.'];
            }

            $title = Str::limit(trim($article->title), 92, '');
            $articleUrl = url('/articles/' . $article->slug);
            $caption = "{$article->title}\n\nFull preview & live scorecard: {$articleUrl}\n\n#Cricket #CricApp #TeamIndia #CricketReels #Shorts";

            $results = ['ok' => false, 'youtube' => null, 'instagram' => null];
            if ($ytConn) {
                try {
                    $ytRes = $this->socialPublish->publishYouTubeShort(
                        $mp4Path,
                        $title . ' #Shorts',
                        $caption,
                        ['Cricket', 'LiveCricket', 'CricApp', 'Shorts'],
                        'public'
                    );
                    $results['youtube'] = $ytRes;
                    if (!empty($ytRes['ok']) || ($ytRes['status'] ?? '') === 'published' || !empty($ytRes['id'])) {
                        $results['ok'] = true;
                        $results['url'] = $ytRes['url'] ?? null;
                    }
                } catch (\Throwable $e) {
                    $results['youtube'] = ['ok' => false, 'message' => $e->getMessage()];
                }
            }

            if ($igConn) {
                try {
                    $igRes = $this->socialPublish->publishInstagramReel($mp4Path, $caption);
                    $results['instagram'] = $igRes;
                    if (!empty($igRes['ok']) || ($igRes['status'] ?? '') === 'published' || !empty($igRes['id'])) {
                        $results['ok'] = true;
                    }
                } catch (\Throwable $e) {
                    $results['instagram'] = ['ok' => false, 'message' => $e->getMessage()];
                }
            }

            if (!$results['ok'] && empty($results['reason'])) {
                $errParts = [];
                if (!empty($results['youtube']['message'])) {
                    $errParts[] = 'YT: ' . $results['youtube']['message'];
                }
                if (!empty($results['instagram']['message'])) {
                    $errParts[] = 'IG: ' . $results['instagram']['message'];
                }
                if (!empty($errParts)) {
                    $results['reason'] = implode(' | ', $errParts);
                }
            }

            if ($results['ok']) {
                Cache::put($dailyKey, $todayCount + 1, now()->endOfDay());
            }

            return $results;
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function synthesizeVoiceMp3(string $text, string $outPath): bool
    {
        $scriptPath = base_path('score-engine/tts_cli.py');
        $finder = new ExecutableFinder();
        $pythonBin = $finder->find('python3', null, ['/usr/bin', '/usr/local/bin']);
        if (!is_file($scriptPath) || !$pythonBin) {
            return false;
        }

        $process = new \Symfony\Component\Process\Process([$pythonBin, $scriptPath]);
        $process->setInput(json_encode([
            'text' => Str::limit($text, 750, ''),
            'voice' => 'hi-IN-MadhurNeural',
            'rate' => '+12%',
            'pitch' => '+2Hz',
        ]));
        $process->setTimeout(45);
        $process->run();

        if (!$process->isSuccessful()) {
            return false;
        }

        $data = json_decode($process->getOutput(), true);
        if (!is_array($data) || empty($data['audio_base64'])) {
            return false;
        }

        $bytes = base64_decode($data['audio_base64'], true);
        if ($bytes === false || strlen($bytes) < 1024) {
            return false;
        }

        return file_put_contents($outPath, $bytes) !== false;
    }

    private function downloadCoverImage(string $url, string $outPath): bool
    {
        try {
            $resp = Http::timeout(12)->get($url);
            if ($resp->ok() && strlen($resp->body()) > 1024) {
                return file_put_contents($outPath, $resp->body()) !== false;
            }
        } catch (\Throwable $e) {
            Log::warning('ServerReel cover download failed: ' . $e->getMessage());
        }
        return false;
    }

    private function renderLightweightMp4(string $imgPath, string $mp3Path, string $outPath): bool
    {
        $finder = new ExecutableFinder();
        $ffmpeg = $finder->find('ffmpeg', null, ['/usr/bin', '/usr/local/bin']);
        if (!$ffmpeg) {
            return false;
        }

        // Ultra-fast low-RAM 720x1280 portrait render (2fps stillimage) for Render 512MB / 0.1 CPU safety
        $vf = 'scale=720:1280:force_original_aspect_ratio=increase,crop=720:1280,format=yuv420p';
        $res = Process::timeout(60)->run([
            $ffmpeg, '-y',
            '-loop', '1', '-r', '2', '-i', $imgPath,
            '-i', $mp3Path,
            '-vf', $vf,
            '-c:v', 'libx264', '-preset', 'ultrafast', '-tune', 'stillimage', '-crf', '28', '-threads', '1',
            '-c:a', 'aac', '-b:a', '96k',
            '-movflags', '+faststart',
            '-shortest',
            $outPath,
        ]);

        return $res->successful() && is_file($outPath) && filesize($outPath) > 10000;
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }
}
