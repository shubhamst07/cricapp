<?php

namespace App\Jobs;

use App\Models\AutoReelJob;
use App\Services\SocialPublishService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PublishReelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 180;
    public $backoff = [30, 60, 120];

    protected string $jobId;
    protected array $platforms;
    protected ?string $customCaption;
    protected ?string $privacy;

    public function __construct(string $jobId, array $platforms, ?string $customCaption = null, ?string $privacy = 'public')
    {
        $this->jobId = $jobId;
        $this->platforms = $platforms;
        $this->customCaption = $customCaption;
        $this->privacy = $privacy;
    }

    public function handle(SocialPublishService $social): void
    {
        $job = AutoReelJob::where('job_id', $this->jobId)->firstOrFail();
        
        if (!$job->video_url) {
            throw new \RuntimeException('Video not ready for publishing');
        }
        
        Log::info('Starting social publish', [
            'job_id' => $this->jobId,
            'platforms' => $this->platforms,
        ]);
        
        $videoPath = $this->downloadVideo($job->video_url);
        
        if (!$videoPath) {
            throw new \RuntimeException('Failed to download video for publishing');
        }
        
        $results = [];
        $successCount = 0;
        
        foreach ($this->platforms as $platform) {
            try {
                $caption = $this->customCaption ?? $job->social_meta[$platform]['caption'] ?? $job->script['social_caption'] ?? '';
                $title = $job->script['title'] ?? 'Cricket Reel';
                
                if ($platform === 'instagram') {
                    $result = $social->publishInstagramReel($videoPath, $caption);
                    $results['instagram'] = array_merge(['ok' => true], $result);
                } elseif ($platform === 'youtube') {
                    $tags = $job->script['hashtags'] ?? [];
                    $result = $social->publishYouTubeShort(
                        $videoPath,
                        $title,
                        $caption,
                        $tags,
                        $this->privacy,
                        true
                    );
                    $results['youtube'] = array_merge(['ok' => true], $result);
                }
                
                $successCount++;
                Log::info("Published to {$platform}", ['job_id' => $this->jobId, 'result' => $result]);
                
            } catch (\Throwable $e) {
                $results[$platform] = [
                    'ok' => false,
                    'message' => $e->getMessage(),
                ];
                Log::error("Publish failed for {$platform}", [
                    'job_id' => $this->jobId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        
        // Update job with publish results
        $job->update([
            'publish_results' => $results,
            'publish_status' => $successCount > 0 ? 'published' : 'failed',
            'published_at' => now(),
        ]);
        
        // Cleanup temp video
        @unlink($videoPath);
        
        Log::info('Social publish completed', [
            'job_id' => $this->jobId,
            'success' => $successCount,
            'total' => count($this->platforms),
        ]);
    }

    protected function downloadVideo(string $url): ?string
    {
        try {
            $tempPath = sys_get_temp_dir() . '/reel_publish_' . $this->jobId . '.mp4';
            
            $response = \Illuminate\Support\Facades\Http::withOptions([
                'stream' => true,
            ])->timeout(60)->get($url);
            
            if ($response->successful()) {
                $handle = fopen($tempPath, 'w');
                foreach ($response->body() as $chunk) {
                    fwrite($handle, $chunk);
                }
                fclose($handle);
                
                if (filesize($tempPath) > 1024) {
                    return $tempPath;
                }
            }
        } catch (\Throwable $e) {
            Log::error('Video download failed', ['error' => $e->getMessage()]);
        }
        
        return null;
    }
}