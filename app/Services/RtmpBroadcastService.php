<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;

class RtmpBroadcastService
{
    private const SESSION_TTL_SECONDS = 21600; // 6 hours

    protected function safeRoomId(string $roomId): string
    {
        return preg_replace('/[^a-zA-Z0-9_\-]/', '_', trim($roomId)) ?: 'room';
    }

    protected function roomCacheKey(string $roomId): string
    {
        return 'rtmp_broadcast_room_' . $this->safeRoomId($roomId);
    }

    protected function sessionDir(string $sessionId): string
    {
        $safeSession = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $sessionId);
        return storage_path('app/rtmp_sessions/' . $safeSession);
    }

    /**
     * Normalize a user-provided RTMP URL or stream key for YouTube / Facebook / Custom RTMP.
     */
    public static function buildRtmpUrl(string $platform, ?string $streamKeyOrUrl): ?string
    {
        $raw = trim((string) $streamKeyOrUrl);
        if ($raw === '') {
            return null;
        }

        // If user pasted a complete rtmp:// or rtmps:// URL, validate scheme and return
        if (preg_match('#^rtmps?://[^\s"\'<>]+$#i', $raw)) {
            return $raw;
        }

        // Otherwise treat as Stream Key
        if (preg_match('/[\s"\'<>]/', $raw)) {
            throw new \InvalidArgumentException("Invalid {$platform} stream key format.");
        }

        return match ($platform) {
            'youtube' => 'rtmp://a.rtmp.youtube.com/live2/' . ltrim($raw, '/'),
            'facebook' => 'rtmps://live-api-s.facebook.com:443/rtmp/' . ltrim($raw, '/'),
            default => null,
        };
    }

    /**
     * Check whether server-side FFmpeg + Python3 relay prerequisites are installed.
     */
    public function checkCapabilities(): array
    {
        $finder = new ExecutableFinder();
        $ffmpeg = $finder->find('ffmpeg');
        $python = $finder->find('python3') ?: $finder->find('python');

        return [
            'ffmpeg' => $ffmpeg !== null,
            'python' => $python !== null,
            'ffmpeg_path' => $ffmpeg,
            'python_path' => $python,
            'ready' => ($ffmpeg !== null && $python !== null),
        ];
    }

    /**
     * Start a new FFmpeg RTMP relay session for a room (YouTube, Facebook, or both).
     */
    public function startSession(string $roomId, array $input): array
    {
        $targets = [];
        $platforms = [];

        $ytTarget = self::buildRtmpUrl('youtube', $input['youtube_stream_key'] ?? $input['youtube_rtmp_url'] ?? '');
        if ($ytTarget !== null) {
            $targets[] = $ytTarget;
            $platforms[] = 'youtube';
        }

        $fbTarget = self::buildRtmpUrl('facebook', $input['facebook_stream_key'] ?? $input['facebook_rtmp_url'] ?? '');
        if ($fbTarget !== null) {
            $targets[] = $fbTarget;
            $platforms[] = 'facebook';
        }

        $customTarget = self::buildRtmpUrl('custom', $input['custom_rtmp_url'] ?? '');
        if ($customTarget !== null) {
            $targets[] = $customTarget;
            $platforms[] = 'custom';
        }

        if (empty($targets)) {
            throw new \InvalidArgumentException('Provide at least one YouTube or Facebook Stream Key / RTMP URL.');
        }

        $caps = $this->checkCapabilities();
        if (!$caps['ready']) {
            throw new \RuntimeException(
                'Server FFmpeg/Python relay is not available in this environment (' .
                (!$caps['ffmpeg'] ? 'missing ffmpeg' : 'missing python') .
                '). Deploy with Docker/Linux or use YouTube/Facebook Embed Watch URL.'
            );
        }

        // Stop any existing session for this room first
        $existing = Cache::get($this->roomCacheKey($roomId));
        if (is_array($existing) && !empty($existing['sessionId'])) {
            $this->stopSession($roomId, (string) $existing['sessionId']);
        }

        $sessionId = 'rtmp_' . $this->safeRoomId($roomId) . '_' . time() . '_' . Str::lower(Str::random(6));
        $dir = $this->sessionDir($sessionId);
        $chunksDir = $dir . DIRECTORY_SEPARATOR . 'chunks';
        if (!is_dir($chunksDir)) {
            @mkdir($chunksDir, 0775, true);
        }

        $config = [
            'sessionId' => $sessionId,
            'roomId' => $roomId,
            'platforms' => $platforms,
            'targets' => $targets,
        ];
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'config.json', json_encode($config));

        $status = [
            'sessionId' => $sessionId,
            'roomId' => $roomId,
            'status' => 'starting',
            'platforms' => $platforms,
            'chunksSent' => 0,
            'bytesSent' => 0,
            'error' => '',
            'youtubeWatchUrl' => trim((string) ($input['youtube_watch_url'] ?? '')),
            'facebookWatchUrl' => trim((string) ($input['facebook_watch_url'] ?? '')),
            'startedAt' => now()->timestamp,
            'updatedAt' => now()->timestamp,
        ];
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'status.json', json_encode($status));
        Cache::put($this->roomCacheKey($roomId), $status, self::SESSION_TTL_SECONDS);

        $script = base_path('scripts/rtmp_relay.py');
        $pythonBin = escapeshellarg((string) $caps['python_path']);
        $scriptArg = escapeshellarg($script);
        $dirArg = escapeshellarg($dir);

        if (DIRECTORY_SEPARATOR === '\\') {
            $cmd = "start /B \"\" {$pythonBin} {$scriptArg} --session-dir {$dirArg} > NUL 2>&1";
            @pclose(@popen($cmd, 'r'));
        } else {
            $logArg = escapeshellarg($dir . '/worker.log');
            $cmd = "nohup {$pythonBin} {$scriptArg} --session-dir {$dirArg} </dev/null >{$logArg} 2>&1 &";
            @exec($cmd);
        }

        return $status;
    }

    /**
     * Queue a sequential WebM media chunk for the active RTMP relay worker.
     */
    public function appendChunk(string $roomId, string $sessionId, int $seq, string $binaryData): array
    {
        if ($seq <= 0 || $binaryData === '') {
            throw new \InvalidArgumentException('Invalid chunk sequence or empty payload.');
        }

        $dir = $this->sessionDir($sessionId);
        $chunksDir = $dir . DIRECTORY_SEPARATOR . 'chunks';
        if (!is_dir($chunksDir)) {
            throw new \RuntimeException('RTMP broadcast session not found or already stopped.');
        }

        if (file_exists($dir . DIRECTORY_SEPARATOR . 'stop.flag')) {
            throw new \RuntimeException('RTMP broadcast session is stopping.');
        }

        $chunkName = sprintf('%06d.bin', $seq);
        $tmpFile = $chunksDir . DIRECTORY_SEPARATOR . $chunkName . '.tmp';
        $finalFile = $chunksDir . DIRECTORY_SEPARATOR . $chunkName;

        file_put_contents($tmpFile, $binaryData);
        @rename($tmpFile, $finalFile);

        return $this->getStatus($roomId, $sessionId);
    }

    /**
     * Stop an active RTMP relay session cleanly.
     */
    public function stopSession(string $roomId, ?string $sessionId = null): array
    {
        $cached = Cache::get($this->roomCacheKey($roomId));
        $targetSession = $sessionId ?: (is_array($cached) ? (string) ($cached['sessionId'] ?? '') : '');

        if ($targetSession !== '') {
            $dir = $this->sessionDir($targetSession);
            if (is_dir($dir)) {
                @file_put_contents($dir . DIRECTORY_SEPARATOR . 'stop.flag', '1');
            }
        }

        $stopped = [
            'sessionId' => $targetSession,
            'roomId' => $roomId,
            'status' => 'stopped',
            'platforms' => is_array($cached) ? ($cached['platforms'] ?? []) : [],
            'chunksSent' => is_array($cached) ? (int) ($cached['chunksSent'] ?? 0) : 0,
            'bytesSent' => is_array($cached) ? (int) ($cached['bytesSent'] ?? 0) : 0,
            'error' => '',
            'updatedAt' => now()->timestamp,
        ];
        Cache::forget($this->roomCacheKey($roomId));

        return $stopped;
    }

    /**
     * Read current relay status without exposing any secret stream keys.
     */
    public function getStatus(string $roomId, ?string $sessionId = null): array
    {
        $cached = Cache::get($this->roomCacheKey($roomId));
        $sid = $sessionId ?: (is_array($cached) ? (string) ($cached['sessionId'] ?? '') : '');

        if ($sid !== '') {
            $statusFile = $this->sessionDir($sid) . DIRECTORY_SEPARATOR . 'status.json';
            if (is_file($statusFile)) {
                $decoded = json_decode((string) @file_get_contents($statusFile), true);
                if (is_array($decoded)) {
                    $merged = array_merge(is_array($cached) ? $cached : [], $decoded);
                    Cache::put($this->roomCacheKey($roomId), $merged, self::SESSION_TTL_SECONDS);
                    return $merged;
                }
            }
        }

        return is_array($cached) ? $cached : [
            'sessionId' => '',
            'roomId' => $roomId,
            'status' => 'idle',
            'platforms' => [],
            'chunksSent' => 0,
            'bytesSent' => 0,
            'error' => '',
        ];
    }
}
