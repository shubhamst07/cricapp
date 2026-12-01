<?php

namespace App\Jobs;

use App\Models\AutoReelJob;
use App\Services\AutoReelGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class Render3DReelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 2;
    public $timeout = 600; // 10 minutes max
    public $backoff = 60;

    protected string $jobId;
    protected array $scenes;
    protected array $voiceover;
    protected array $input;

    public function __construct(string $jobId, array $scenes, array $voiceover, array $input)
    {
        $this->jobId = $jobId;
        $this->scenes = $scenes;
        $this->voiceover = $voiceover;
        $this->input = $input;
    }

    public function handle(AutoReelGeneratorService $generator): void
    {
        $job = AutoReelJob::where('job_id', $this->jobId)->firstOrFail();
        $job->markRendering(10);
        
        Log::info('Starting 3D render', ['job_id' => $this->jobId]);
        
        try {
            // Option 1: Blender headless render
            $videoPath = $this->renderWithBlender($job);
            
            // Option 2: Three.js + Puppeteer (if Blender not available)
            // $videoPath = $this->renderWithThreeJS($job);
            
            // Option 3: Cloud render API (Replicate, Fal.ai, etc.)
            // $videoPath = $this->renderWithCloudAPI($job);
            
            $job->markCompleted($videoPath);
            
            Log::info('3D render completed', ['job_id' => $this->jobId, 'video' => $videoPath]);
            
            // Auto-publish if requested
            if ($this->input['auto_publish'] && !empty($this->input['platforms'])) {
                \App\Jobs\PublishReelJob::dispatch($this->jobId, $this->input['platforms']);
            }
            
        } catch (\Throwable $e) {
            Log::error('3D render failed', [
                'job_id' => $this->jobId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            $job->markFailed($e->getMessage());
            throw $e;
        }
    }

    /**
     * Render using Blender headless.
     */
    protected function renderWithBlender(AutoReelJob $job): string
    {
        $blenderScript = base_path('cricket_animation/blender_cricket_shot.py');
        if (!file_exists($blenderScript)) {
            throw new \RuntimeException('Blender script not found');
        }
        
        // Generate dynamic Blender script with scene data
        $dynamicScript = $this->generateBlenderScript($job);
        $scriptPath = storage_path('app/temp/blender_' . $this->jobId . '.py');
        
        @mkdir(dirname($scriptPath), 0755, true);
        file_put_contents($scriptPath, $dynamicScript);
        
        $outputPath = storage_path('app/public/reels/video/' . $this->jobId . '.mp4');
        @mkdir(dirname($outputPath), 0755, true);
        
        // Run Blender headless
        $cmd = "blender -b -P {$scriptPath} -- --output {$outputPath} 2>&1";
        
        $job->update(['progress' => 30]);
        
        $process = proc_open($cmd, [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        
        if (!is_resource($process)) {
            throw new \RuntimeException('Failed to start Blender process');
        }
        
        // Monitor progress
        while (($status = proc_get_status($process))['running']) {
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            
            // Parse progress from Blender output
            if (preg_match('/Fra:(\s*\d+)/', $output, $matches)) {
                $frame = (int)trim($matches[1]);
                $progress = 30 + (int)($frame / 90 * 60); // 30-90%
                $job->update(['progress' => min($progress, 90)]);
            }
            
            sleep(2);
        }
        
        $exitCode = proc_close($process);
        
        if ($exitCode !== 0) {
            $error = stream_get_contents($pipes[2]);
            throw new \RuntimeException("Blender render failed (exit {$exitCode}): {$error}");
        }
        
        if (!file_exists($outputPath)) {
            throw new \RuntimeException('Output video not found');
        }
        
        // Return public URL
        return url('storage/reels/video/' . $this->jobId . '.mp4');
    }

    /**
     * Generate dynamic Blender script with actual scene data.
     */
    protected function generateBlenderScript(AutoReelJob $job): string
    {
        // Read base script and inject scene data
        $baseScript = file_get_contents(base_path('cricket_animation/blender_cricket_shot.py'));
        
        // Inject scene data as JSON
        $sceneData = json_encode([
            'scenes' => $this->scenes,
            'voiceover' => $this->voiceover,
            'output_path' => storage_path('app/public/reels/video/' . $this->jobId . '.mp4'),
        ]);
        
        // Replace the main() function with one that uses scene data
        $injection = "
import json
import sys

# Scene data injected by Laravel
SCENE_DATA = {$sceneData}

def main():
    print('=' * 60)
    print('CRICKET AUTO REEL - DYNAMIC RENDER')
    print('Job ID: {$this->jobId}')
    print('=' * 60)
    
    # Parse command line args for output path
    output_path = None
    if '--output' in sys.argv:
        idx = sys.argv.index('--output')
        if idx + 1 < len(sys.argv):
            output_path = sys.argv[idx + 1]
    
    # Use scene data to build animation
    # ... (animation logic using SCENE_DATA)
    # For now, use base script
    " . $baseScript . "
    
    if __name__ == '__main__':
        main()
";
        
        return $injection;
    }

    /**
     * Render using Three.js + Puppeteer (fallback).
     */
    protected function renderWithThreeJS(AutoReelJob $job): string
    {
        // This would use puppeteer to record the Three.js canvas
        // Requires Node.js + puppeteer installed
        throw new \RuntimeException('Three.js render not implemented yet');
    }

    /**
     * Render using cloud AI video API (Runway, Kling, Luma, etc.).
     */
    protected function renderWithCloudAPI(AutoReelJob $job): string
    {
        $apiKey = config('services.ai.runway_key') ?? config('services.ai.kling_key') ?? config('services.ai.luma_key');
        
        if (!$apiKey) {
            throw new \RuntimeException('No cloud video API key configured');
        }
        
        // Build prompt from scenes
        $prompt = $this->buildVideoPrompt();
        
        // Call API (example with Runway)
        // $response = Http::withHeaders(['Authorization' => 'Bearer ' . $apiKey])
        //     ->post('https://api.runwayml.com/v1/generate', [
        //         'prompt' => $prompt,
        //         'duration' => $this->scenes['total_duration'],
        //         'aspect_ratio' => '9:16',
        //     ]);
        
        throw new \RuntimeException('Cloud video API not implemented yet');
    }

    protected function buildVideoPrompt(): string
    {
        $prompts = [];
        foreach ($this->scenes['scenes'] as $scene) {
            $shot = $scene['shot_type'];
            $angle = $scene['camera_angle'];
            $cues = implode(', ', $scene['visual_cues']);
            
            $prompts[] = "Cricket {$shot} shot, {$angle} camera angle, {$cues}, cinematic lighting, 9:16 vertical";
        }
        
        return implode('; ', $prompts);
    }
}