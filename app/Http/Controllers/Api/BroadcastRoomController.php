<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CricketMatch;
use App\Services\AgoraTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BroadcastRoomController extends Controller
{
    private const ROOM_TTL_SECONDS = 21600; // 6 hours
    private const CAMERA_STALE_SECONDS = 25;
    private const VIEWER_STALE_SECONDS = 30;

    protected function roomCacheKey(string $roomId): string
    {
        return 'broadcast_room_v2_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $roomId);
    }

    protected function signalQueueKey(string $roomId, string $peerId): string
    {
        $safeRoom = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $roomId);
        $safePeer = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $peerId);
        return "broadcast_signals_{$safeRoom}_{$safePeer}";
    }

    protected function defaultRoom(string $roomId): array
    {
        $scoreboard = [
            'team1' => ['name' => 'Team A', 'runs' => 0, 'wickets' => 0, 'overs' => '0.0'],
            'team2' => ['name' => 'Team B', 'runs' => 0, 'wickets' => 0, 'overs' => '0.0'],
            'activeInning' => 1,
            'striker' => null,
            'nonStriker' => null,
            'bowler' => null,
            'thisOver' => [],
            'commentary' => [],
            'matchStatus' => 'live',
            'matchResult' => '',
            'venue' => 'Stadium',
        ];

        // Auto-hydrate scoreboard from CricketMatch if roomId looks like match-6 or match_6
        if (preg_match('/^match[-_](\d+)$/i', $roomId, $m)) {
            try {
                $matchModel = CricketMatch::with('scores')->find((int) $m[1]);
                if ($matchModel) {
                    $s1 = $matchModel->getScoreForTeam($matchModel->team1_name);
                    $s2 = $matchModel->getScoreForTeam($matchModel->team2_name);
                    $state = $matchModel->live_state ?: [];
                    $scoreboard['team1'] = [
                        'name' => $matchModel->team1_name,
                        'runs' => (int) ($s1->runs ?? 0),
                        'wickets' => (int) ($s1->wickets ?? 0),
                        'overs' => (string) ($s1->overs ?? '0.0'),
                    ];
                    $scoreboard['team2'] = [
                        'name' => $matchModel->team2_name,
                        'runs' => (int) ($s2->runs ?? 0),
                        'wickets' => (int) ($s2->wickets ?? 0),
                        'overs' => (string) ($s2->overs ?? '0.0'),
                    ];
                    $scoreboard['activeInning'] = (int) ($state['batting_team_number'] ?? 1);
                    $scoreboard['matchStatus'] = (string) ($matchModel->status ?? 'live');
                    $scoreboard['matchResult'] = (string) ($matchModel->match_result ?? '');
                    $scoreboard['venue'] = (string) ($matchModel->venue ?? 'Stadium');
                }
            } catch (\Throwable $e) {
                // Keep defaults if DB unavailable
            }
        }

        return [
            'id' => $roomId,
            'cameras' => [],
            'activeCameraId' => null,
            'activeCameraUid' => null,
            'directorId' => null,
            'viewers' => [],
            'scoreboard' => $scoreboard,
            'graphics' => [
                'eventBanner' => ['type' => '', 'text' => '', 'visible' => false, 'expiresAt' => 0],
                'sponsorLogo' => ['url' => '', 'visible' => false],
                'replayMode' => false,
                'replayCameraId' => null,
                'replaySpeed' => 1.0,
            ],
            'updatedAt' => now()->timestamp,
        ];
    }

    protected function getRoom(string $roomId): array
    {
        $key = $this->roomCacheKey($roomId);
        $room = Cache::get($key);
        if (!is_array($room)) {
            $room = $this->defaultRoom($roomId);
            Cache::put($key, $room, self::ROOM_TTL_SECONDS);
        }

        $now = now()->timestamp;
        $changed = false;

        // Prune stale cameras
        foreach (($room['cameras'] ?? []) as $camId => $cam) {
            if (($now - (int) ($cam['lastSeen'] ?? 0)) > self::CAMERA_STALE_SECONDS) {
                unset($room['cameras'][$camId]);
                $changed = true;
            }
        }

        // Prune stale viewers
        foreach (($room['viewers'] ?? []) as $vId => $lastSeen) {
            if (($now - (int) $lastSeen) > self::VIEWER_STALE_SECONDS) {
                unset($room['viewers'][$vId]);
                $changed = true;
            }
        }

        // Ensure activeCameraId still exists or pick first broadcasting camera
        if (!empty($room['activeCameraId']) && !isset($room['cameras'][$room['activeCameraId']])) {
            $room['activeCameraId'] = null;
            $room['activeCameraUid'] = null;
            $changed = true;
        }
        if (empty($room['activeCameraId']) && !empty($room['cameras'])) {
            foreach ($room['cameras'] as $cam) {
                if (!empty($cam['isBroadcasting'])) {
                    $room['activeCameraId'] = $cam['id'];
                    $room['activeCameraUid'] = $cam['uid'];
                    $room['cameras'][$cam['id']]['isActive'] = true;
                    $changed = true;
                    break;
                }
            }
        }

        // Auto-expire temporary event banners
        if (!empty($room['graphics']['eventBanner']['visible']) && !empty($room['graphics']['eventBanner']['expiresAt']) && $now >= (int) $room['graphics']['eventBanner']['expiresAt']) {
            $room['graphics']['eventBanner']['visible'] = false;
            $changed = true;
        }

        if ($changed) {
            $this->saveRoom($roomId, $room);
        }

        return $room;
    }

    protected function saveRoom(string $roomId, array $room): void
    {
        $room['updatedAt'] = now()->timestamp;
        Cache::put($this->roomCacheKey($roomId), $room, self::ROOM_TTL_SECONDS);
    }

    protected function publicCamerasList(array $room): array
    {
        return array_values(array_map(function ($c) use ($room) {
            return [
                'id' => $c['id'],
                'uid' => $c['uid'],
                'label' => $c['label'],
                'isActive' => ($room['activeCameraId'] ?? null) === $c['id'],
                'isBroadcasting' => !empty($c['isBroadcasting']),
                'metadata' => $c['metadata'] ?? [],
            ];
        }, $room['cameras'] ?? []));
    }

    protected function agoraChannelFor(string $roomId): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $roomId);
        return substr('cric_room_' . $clean, 0, 64);
    }

    protected function buildAgoraConfig(string $roomId, int $uid, bool $isPublisher): array
    {
        $appId = (string) config('services.agora.app_id', '');
        $cert = (string) config('services.agora.app_certificate', '');
        $channel = $this->agoraChannelFor($roomId);
        $token = null;

        if ($appId !== '' && $cert !== '') {
            $tokenService = app(AgoraTokenService::class);
            $role = $isPublisher ? AgoraTokenService::ROLE_PUBLISHER : AgoraTokenService::ROLE_SUBSCRIBER;
            $token = $tokenService->buildToken($channel, $uid, $role, 14400);
        }

        return [
            'enabled' => ($appId !== '' && $token !== null),
            'appId' => $appId,
            'channel' => $channel,
            'token' => $token,
            'uid' => $uid,
        ];
    }

    public function join(string $roomId, Request $request): JsonResponse
    {
        $role = $request->input('role', 'viewer');
        $room = $this->getRoom($roomId);
        $now = now()->timestamp;

        if ($role === 'camera') {
            $uid = random_int(100000, 9999999);
            while (isset($room['cameras']["cam_{$uid}"])) {
                $uid = random_int(100000, 9999999);
            }
            $cameraId = "cam_{$uid}";
            $label = trim((string) $request->input('cameraLabel', '')) ?: ('Camera ' . (count($room['cameras']) + 1));

            $isFirst = empty($room['activeCameraId']);
            $room['cameras'][$cameraId] = [
                'id' => $cameraId,
                'uid' => $uid,
                'label' => $label,
                'isActive' => $isFirst,
                'isBroadcasting' => false,
                'lastSeen' => $now,
                'metadata' => is_array($request->input('cameraMetadata')) ? $request->input('cameraMetadata') : [],
            ];
            if ($isFirst) {
                $room['activeCameraId'] = $cameraId;
                $room['activeCameraUid'] = $uid;
            }
            $this->saveRoom($roomId, $room);

            return response()->json([
                'success' => true,
                'peerId' => $cameraId,
                'cameraId' => $cameraId,
                'uid' => $uid,
                'roomId' => $roomId,
                'isActive' => $isFirst,
                'activeCameraId' => $room['activeCameraId'],
                'activeCameraUid' => $room['activeCameraUid'],
                'cameras' => $this->publicCamerasList($room),
                'scoreboard' => $room['scoreboard'],
                'graphics' => $room['graphics'],
                'viewerCount' => count($room['viewers'] ?? []),
                'agora' => $this->buildAgoraConfig($roomId, $uid, true),
            ]);
        }

        if ($role === 'director') {
            $peerId = 'dir_' . Str::random(10);
            $room['directorId'] = $peerId;
            $this->saveRoom($roomId, $room);

            return response()->json([
                'success' => true,
                'peerId' => $peerId,
                'roomId' => $roomId,
                'cameras' => $this->publicCamerasList($room),
                'activeCameraId' => $room['activeCameraId'],
                'activeCameraUid' => $room['activeCameraUid'],
                'scoreboard' => $room['scoreboard'],
                'graphics' => $room['graphics'],
                'viewerCount' => count($room['viewers'] ?? []),
                'agora' => $this->buildAgoraConfig($roomId, 0, false),
            ]);
        }

        $peerId = 'viewer_' . Str::random(10);
        $room['viewers'][$peerId] = $now;
        $this->saveRoom($roomId, $room);

        return response()->json([
            'success' => true,
            'peerId' => $peerId,
            'roomId' => $roomId,
            'cameras' => $this->publicCamerasList($room),
            'activeCameraId' => $room['activeCameraId'],
            'activeCameraUid' => $room['activeCameraUid'],
            'scoreboard' => $room['scoreboard'],
            'graphics' => $room['graphics'],
            'viewerCount' => count($room['viewers'] ?? []),
            'agora' => $this->buildAgoraConfig($roomId, 0, false),
        ]);
    }

    public function state(string $roomId, Request $request): JsonResponse
    {
        $room = $this->getRoom($roomId);
        $peerId = (string) $request->query('peerId', '');
        $role = (string) $request->query('role', '');
        $now = now()->timestamp;
        $dirty = false;

        if ($peerId !== '') {
            if ($role === 'camera' && isset($room['cameras'][$peerId])) {
                $room['cameras'][$peerId]['lastSeen'] = $now;
                $dirty = true;
            } elseif ($role === 'viewer') {
                $room['viewers'][$peerId] = $now;
                $dirty = true;
            }
        }

        if ($dirty) {
            $this->saveRoom($roomId, $room);
        }

        $signals = [];
        if ($peerId !== '') {
            $qKey = $this->signalQueueKey($roomId, $peerId);
            $signals = Cache::pull($qKey, []);
            if (!is_array($signals)) {
                $signals = [];
            }
        }

        return response()->json([
            'success' => true,
            'roomId' => $roomId,
            'directorOnline' => !empty($room['directorId']),
            'directorId' => $room['directorId'],
            'cameras' => $this->publicCamerasList($room),
            'activeCameraId' => $room['activeCameraId'],
            'activeCameraUid' => $room['activeCameraUid'],
            'scoreboard' => $room['scoreboard'],
            'graphics' => $room['graphics'],
            'viewerCount' => count($room['viewers'] ?? []),
            'signals' => $signals,
        ]);
    }

    public function cameraReady(string $roomId, Request $request): JsonResponse
    {
        $cameraId = (string) $request->input('cameraId', '');
        $room = $this->getRoom($roomId);

        if (!isset($room['cameras'][$cameraId])) {
            return response()->json(['success' => false, 'error' => 'Camera not registered'], 404);
        }

        $room['cameras'][$cameraId]['isBroadcasting'] = true;
        $room['cameras'][$cameraId]['lastSeen'] = now()->timestamp;
        if ($request->filled('label')) {
            $room['cameras'][$cameraId]['label'] = substr(trim((string) $request->input('label')), 0, 40);
        }

        if (empty($room['activeCameraId']) || empty($room['cameras'][$room['activeCameraId']]['isBroadcasting'])) {
            foreach ($room['cameras'] as $id => $cam) {
                $room['cameras'][$id]['isActive'] = ($id === $cameraId);
            }
            $room['activeCameraId'] = $cameraId;
            $room['activeCameraUid'] = $room['cameras'][$cameraId]['uid'];
        }

        $this->saveRoom($roomId, $room);

        return response()->json([
            'success' => true,
            'cameras' => $this->publicCamerasList($room),
            'activeCameraId' => $room['activeCameraId'],
            'activeCameraUid' => $room['activeCameraUid'],
            'isActive' => $room['activeCameraId'] === $cameraId,
        ]);
    }

    public function cameraStop(string $roomId, Request $request): JsonResponse
    {
        $cameraId = (string) $request->input('cameraId', '');
        $remove = (bool) $request->boolean('remove', false);
        $room = $this->getRoom($roomId);

        if (isset($room['cameras'][$cameraId])) {
            if ($remove) {
                unset($room['cameras'][$cameraId]);
            } else {
                $room['cameras'][$cameraId]['isBroadcasting'] = false;
                $room['cameras'][$cameraId]['isActive'] = false;
            }

            if ($room['activeCameraId'] === $cameraId) {
                $room['activeCameraId'] = null;
                $room['activeCameraUid'] = null;
                foreach ($room['cameras'] as $id => $cam) {
                    if (!empty($cam['isBroadcasting'])) {
                        $room['cameras'][$id]['isActive'] = true;
                        $room['activeCameraId'] = $id;
                        $room['activeCameraUid'] = $cam['uid'];
                        break;
                    }
                }
            }

            $this->saveRoom($roomId, $room);
        }

        return response()->json([
            'success' => true,
            'cameras' => $this->publicCamerasList($room),
            'activeCameraId' => $room['activeCameraId'],
            'activeCameraUid' => $room['activeCameraUid'],
        ]);
    }

    public function switchCamera(string $roomId, Request $request): JsonResponse
    {
        $cameraId = (string) $request->input('cameraId', '');
        $room = $this->getRoom($roomId);

        if (!isset($room['cameras'][$cameraId])) {
            return response()->json(['success' => false, 'error' => 'Camera not found'], 404);
        }

        foreach ($room['cameras'] as $id => $cam) {
            $room['cameras'][$id]['isActive'] = ($id === $cameraId);
        }
        $room['activeCameraId'] = $cameraId;
        $room['activeCameraUid'] = $room['cameras'][$cameraId]['uid'];
        $this->saveRoom($roomId, $room);

        return response()->json([
            'success' => true,
            'activeCameraId' => $room['activeCameraId'],
            'activeCameraUid' => $room['activeCameraUid'],
            'cameras' => $this->publicCamerasList($room),
        ]);
    }

    public function updateCameraLabel(string $roomId, Request $request): JsonResponse
    {
        $cameraId = (string) $request->input('cameraId', '');
        $label = substr(trim((string) $request->input('label', '')), 0, 40);
        $room = $this->getRoom($roomId);

        if (isset($room['cameras'][$cameraId]) && $label !== '') {
            $room['cameras'][$cameraId]['label'] = $label;
            $this->saveRoom($roomId, $room);
        }

        return response()->json([
            'success' => true,
            'cameras' => $this->publicCamerasList($room),
        ]);
    }

    public function updateScoreboard(string $roomId, Request $request): JsonResponse
    {
        $room = $this->getRoom($roomId);
        $incoming = $request->all();
        if (is_array($incoming)) {
            $room['scoreboard'] = array_merge($room['scoreboard'], $incoming);
            $this->saveRoom($roomId, $room);
        }

        return response()->json(['success' => true, 'scoreboard' => $room['scoreboard']]);
    }

    public function updateGraphics(string $roomId, Request $request): JsonResponse
    {
        $room = $this->getRoom($roomId);
        $incoming = $request->all();
        if (is_array($incoming)) {
            if (isset($incoming['eventBanner']) && is_array($incoming['eventBanner'])) {
                $banner = $incoming['eventBanner'];
                $duration = (int) ($banner['duration'] ?? 3000);
                $banner['expiresAt'] = !empty($banner['visible']) ? (now()->timestamp + max(2, intdiv($duration, 1000))) : 0;
                $room['graphics']['eventBanner'] = $banner;
                unset($incoming['eventBanner']);
            }
            $room['graphics'] = array_merge($room['graphics'], $incoming);
            $this->saveRoom($roomId, $room);
        }

        return response()->json(['success' => true, 'graphics' => $room['graphics']]);
    }

    public function relaySignal(string $roomId, Request $request): JsonResponse
    {
        $targetId = (string) $request->input('targetId', '');
        $fromId = (string) $request->input('fromId', '');
        $type = (string) $request->input('type', '');
        $payload = $request->input('payload');

        if ($targetId === '' || $fromId === '' || $type === '') {
            return response()->json(['success' => false, 'error' => 'Invalid signal parameters'], 422);
        }

        $qKey = $this->signalQueueKey($roomId, $targetId);
        $queue = Cache::get($qKey, []);
        if (!is_array($queue)) {
            $queue = [];
        }
        $queue[] = [
            'fromId' => $fromId,
            'type' => $type,
            'payload' => $payload,
            'ts' => now()->timestamp,
        ];
        // Keep last 40 signals to bound cache size
        if (count($queue) > 40) {
            $queue = array_slice($queue, -40);
        }
        Cache::put($qKey, $queue, 120);

        return response()->json(['success' => true]);
    }
}
