<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CricketMatch;
use App\Services\RtmpBroadcastService;
use App\Services\SocialPublishService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BroadcastRoomController extends Controller
{
    private const ROOM_TTL_SECONDS = 21600; // 6 hours
    private const CAMERA_STALE_SECONDS = 45;
    private const DIRECTOR_STALE_SECONDS = 30;
    private const VIEWER_STALE_SECONDS = 30;
    public const BROADCAST_UI_VERSION = '20270102_1';

    public static function directorToken(string $roomId): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', trim($roomId));
        return hash_hmac('sha256', 'director:' . $safe, (string) config('app.key', 'cricapp-broadcast-secret'));
    }

    public static function cameraInviteKey(string $roomId): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', trim($roomId));
        return substr(hash_hmac('sha256', 'camera:' . $safe, (string) config('app.key', 'cricapp-broadcast-secret')), 0, 24);
    }

    public static function isValidDirectorToken(string $roomId, ?string $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals(self::directorToken($roomId), trim($token));
    }

    public static function isValidCameraKey(string $roomId, ?string $key): bool
    {
        return is_string($key) && $key !== '' && hash_equals(self::cameraInviteKey($roomId), trim($key));
    }

    public static function canUserControlRoom(?\App\Models\User $user, ?string $roomId): bool
    {
        if (!$user) {
            return false;
        }
        if ((bool) ($user->is_admin ?? false)) {
            return true;
        }
        $room = trim((string) $roomId);
        if (preg_match('/^match-(\d+)$/', $room, $m)) {
            $match = CricketMatch::find((int) $m[1]);
            return (bool) ($match && (int) $match->user_id === (int) $user->id);
        }
        return false;
    }

    protected function extractToken(Request $request): string
    {
        return trim((string) ($request->header('X-Broadcast-Token') ?: $request->input('token', $request->query('token', ''))));
    }

    protected function safeRoomId(string $roomId): string
    {
        return preg_replace('/[^a-zA-Z0-9_\-]/', '_', $roomId);
    }

    protected function roomCacheKey(string $roomId): string
    {
        return 'broadcast_room_v2_' . $this->safeRoomId($roomId);
    }

    protected function signalQueueKey(string $roomId, string $peerId): string
    {
        $safeRoom = $this->safeRoomId($roomId);
        $safePeer = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $peerId);
        return "broadcast_signals_{$safeRoom}_{$safePeer}";
    }

    protected function withLock(string $lockName, callable $callback)
    {
        try {
            return Cache::lock($lockName, 5)->block(3, $callback);
        } catch (\Throwable $e) {
            return $callback();
        }
    }

    protected function iceServers(): array
    {
        $servers = [
            ['urls' => 'stun:stun.l.google.com:19302'],
            ['urls' => 'stun:stun1.l.google.com:19302'],
            ['urls' => 'stun:stun2.l.google.com:19302'],
            ['urls' => 'stun:stun.cloudflare.com:3478'],
        ];

        $turnUrls = trim((string) config('services.signaling.turn_urls', ''));
        if ($turnUrls !== '') {
            $username = (string) config('services.signaling.turn_username', '');
            $credential = (string) config('services.signaling.turn_password', '');
            foreach (array_filter(array_map('trim', explode(',', $turnUrls))) as $url) {
                $entry = ['urls' => $url];
                if ($username !== '') {
                    $entry['username'] = $username;
                }
                if ($credential !== '') {
                    $entry['credential'] = $credential;
                }
                $servers[] = $entry;
            }
        }

        return $servers;
    }

    protected function hydrateScoreboardFromMatch(string $roomId, ?array $existing = null): ?array
    {
        if (!preg_match('/^match[-_](\d+)$/i', $roomId, $m)) {
            return null;
        }
        try {
            $matchModel = CricketMatch::with(['scores', 'players'])->find((int) $m[1]);
            if (!$matchModel) {
                return null;
            }
            $s1 = $matchModel->getScoreForTeam($matchModel->team1_name);
            $s2 = $matchModel->getScoreForTeam($matchModel->team2_name);
            $state = $matchModel->live_state ?: [];
            $formatPlayer = function ($player) {
                if (!$player) {
                    return null;
                }
                return [
                    'id' => (int) $player->id,
                    'player_name' => (string) ($player->player_name ?? ''),
                    'team_number' => (int) ($player->team_number ?? 1),
                    'player_role' => (string) ($player->player_role ?? ''),
                    'runs_scored' => (int) ($player->runs_scored ?? 0),
                    'balls_faced' => (int) ($player->balls_faced ?? 0),
                    'fours' => (int) ($player->fours ?? 0),
                    'sixes' => (int) ($player->sixes ?? 0),
                    'overs_bowled' => (string) ($player->overs_bowled ?? '0.0'),
                    'maidens' => (int) ($player->maidens ?? 0),
                    'runs_conceded' => (int) ($player->runs_conceded ?? 0),
                    'wickets_taken' => (int) ($player->wickets_taken ?? 0),
                    'dismissal' => (string) ($player->dismissal ?? ''),
                ];
            };

            $base = $existing ?? [
                'team1' => ['name' => 'Team A', 'runs' => 0, 'wickets' => 0, 'overs' => '0.0'],
                'team2' => ['name' => 'Team B', 'runs' => 0, 'wickets' => 0, 'overs' => '0.0'],
                'activeInning' => 1,
                'striker' => null,
                'nonStriker' => null,
                'bowler' => null,
                'thisOver' => [],
                'commentary' => [],
                'squad' => [],
                'totalOvers' => 20,
                'target' => 0,
                'matchStatus' => 'live',
                'matchResult' => '',
                'venue' => 'Stadium',
            ];
            $t1Runs = (int) ($s1->runs ?? 0);
            $activeInn = (int) ($state['batting_team_number'] ?? 1);
            $base['team1'] = [
                'name' => $matchModel->team1_name,
                'runs' => $t1Runs,
                'wickets' => (int) ($s1->wickets ?? 0),
                'overs' => (string) ($s1->overs ?? '0.0'),
            ];
            $base['team2'] = [
                'name' => $matchModel->team2_name,
                'runs' => (int) ($s2->runs ?? 0),
                'wickets' => (int) ($s2->wickets ?? 0),
                'overs' => (string) ($s2->overs ?? '0.0'),
            ];
            $playersById = $matchModel->players->keyBy('id');
            $strikerModel = !empty($state['striker_id']) ? $playersById->get((int) $state['striker_id']) : null;
            $nonStrikerModel = !empty($state['non_striker_id']) ? $playersById->get((int) $state['non_striker_id']) : null;
            $bowlerModel = !empty($state['bowler_id']) ? $playersById->get((int) $state['bowler_id']) : null;

            $base['striker'] = $formatPlayer($strikerModel);
            $base['nonStriker'] = $formatPlayer($nonStrikerModel);
            $base['bowler'] = $formatPlayer($bowlerModel);
            $thisOver = array_values(is_array($state['this_over'] ?? null) ? $state['this_over'] : []);
            if (empty($thisOver) && !empty($state['commentary']) && is_array($state['commentary'])) {
                $activeTeamOvers = $activeInn === 2 ? (string) ($s2->overs ?? '0.0') : (string) ($s1->overs ?? '0.0');
                if ($activeTeamOvers !== '0.0' && $activeTeamOvers !== '0') {
                    $ovParts = explode('.', $activeTeamOvers);
                    $ovInt = (int) ($ovParts[0] ?? 0);
                    $ovBalls = (int) ($ovParts[1] ?? 0);
                    $targetPrefix = (string) (($ovBalls === 0 && $ovInt > 0) ? ($ovInt - 1) : $ovInt);
                    $extracted = [];
                    foreach ($state['commentary'] as $cItem) {
                        if (!is_array($cItem)) continue;
                        $bNum = (string) ($cItem['ball'] ?? '');
                        $badge = (string) ($cItem['badge'] ?? '');
                        if ($badge === '' || $bNum === '') continue;
                        $bPrefix = explode('.', $bNum)[0];
                        if ($bPrefix === $targetPrefix) {
                            array_unshift($extracted, $badge);
                        } elseif (!empty($extracted)) {
                            break;
                        }
                    }
                    $thisOver = array_slice($extracted, -8);
                }
            }
            $base['thisOver'] = $thisOver;
            $commentaryItems = array_values(array_slice(array_filter(
                is_array($state['commentary'] ?? null) ? $state['commentary'] : [],
                'is_array'
            ), 0, 30));
            $base['commentary'] = $commentaryItems;
            $base['recentBalls'] = array_values(array_slice(array_map(function ($c) {
                return [
                    'ball' => (string) ($c['ball'] ?? ''),
                    'badge' => (string) ($c['badge'] ?? ''),
                    'badge_type' => (string) ($c['badge_type'] ?? 'run'),
                    'striker' => (string) ($c['striker'] ?? ''),
                    'bowler' => (string) ($c['bowler'] ?? ''),
                    'shot' => (string) ($c['shot'] ?? ''),
                    'shot_zone' => (string) ($c['shot_zone'] ?? ''),
                    'text' => (string) ($c['text'] ?? ''),
                ];
            }, $commentaryItems), 0, 24));
            $wagonItems = is_array($state['wagon_wheel'] ?? null) ? $state['wagon_wheel'] : [];
            if (empty($wagonItems) && !empty($state['commentary']) && is_array($state['commentary'])) {
                foreach ($state['commentary'] as $c) {
                    if (!is_array($c) || empty($c['shot_zone'])) {
                        continue;
                    }
                    $wagonItems[] = [
                        'id' => (string) ($c['id'] ?? ''),
                        'ball' => (string) ($c['ball'] ?? ''),
                        'inning' => (int) ($c['inning'] ?? $activeInn),
                        'striker_id' => $c['striker_id'] ?? null,
                        'striker' => (string) ($c['striker'] ?? ''),
                        'runs' => (int) ($c['bat_runs'] ?? $c['runs'] ?? 0),
                        'badge' => (string) ($c['badge'] ?? '0'),
                        'badge_type' => (string) ($c['badge_type'] ?? 'run'),
                        'shot_zone' => (string) ($c['shot_zone'] ?? ''),
                        'shot' => (string) ($c['shot'] ?? ''),
                        'shot_angle' => $c['shot_angle'] ?? null,
                        'shot_distance' => $c['shot_distance'] ?? null,
                        'batting_hand' => (string) ($c['batting_hand'] ?? 'RHB'),
                    ];
                }
            }
            $base['wagonWheel'] = array_values(array_slice($wagonItems, 0, 250));
            $base['squad'] = $matchModel->players->map($formatPlayer)->filter()->values()->all();
            $base['totalOvers'] = (int) ($matchModel->total_overs ?? 20);
            $base['target'] = $activeInn === 2 ? ($t1Runs + 1) : 0;
            $base['activeInning'] = $activeInn;
            $base['matchStatus'] = (string) ($matchModel->status ?? 'live');
            $base['matchResult'] = (string) ($matchModel->match_result ?? '');
            $base['venue'] = (string) ($matchModel->venue ?? 'Stadium');
            $base['needsNewBowler'] = !empty($state['needs_new_bowler']);
            return $base;
        } catch (\Throwable $e) {
            return null;
        }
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
            'wagonWheel' => [],
            'squad' => [],
            'totalOvers' => 20,
            'target' => 0,
            'matchStatus' => 'live',
            'matchResult' => '',
            'venue' => 'Stadium',
        ];

        $hydrated = $this->hydrateScoreboardFromMatch($roomId, $scoreboard);
        if (is_array($hydrated)) {
            $scoreboard = $hydrated;
        }

        return [
            'id' => $roomId,
            'cameras' => [],
            'activeCameraId' => null,
            'activeCameraUid' => null,
            'directorId' => null,
            'directorLastSeen' => 0,
            'directors' => [],
            'viewers' => [],
            'scoreboard' => $scoreboard,
            'scoreboardEditedAt' => 0,
            'scoreboardDbSyncAt' => now()->timestamp,
            'graphics' => [
                'eventBanner' => ['type' => '', 'text' => '', 'visible' => false, 'expiresAt' => 0],
                'sponsorLogo' => ['url' => '', 'visible' => false],
                'overlayPanel' => '',
                'externalStream' => ['url' => '', 'embedUrl' => '', 'platform' => '', 'active' => false],
                'rtmpLive' => ['active' => false, 'platforms' => [], 'youtubeWatchUrl' => '', 'facebookWatchUrl' => ''],
                'replayMode' => false,
                'replayDualMode' => false,
                'replayCameraId' => null,
                'replayCameraLabel' => '',
                'replayPaused' => false,
                'replayZoom' => 1.0,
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

        // Prune stale directors
        if (!isset($room['directors']) || !is_array($room['directors'])) {
            $room['directors'] = [];
            if (!empty($room['directorId'])) {
                $room['directors'][$room['directorId']] = (int) ($room['directorLastSeen'] ?: $now);
            }
        }
        foreach ($room['directors'] as $dId => $dLastSeen) {
            if (($now - (int) $dLastSeen) > self::DIRECTOR_STALE_SECONDS) {
                unset($room['directors'][$dId]);
                $changed = true;
            }
        }
        if (!empty($room['directorId']) && !isset($room['directors'][$room['directorId']])) {
            $keys = array_keys($room['directors']);
            $room['directorId'] = !empty($keys) ? end($keys) : null;
            $room['directorLastSeen'] = $room['directorId'] ? $room['directors'][$room['directorId']] : 0;
            $changed = true;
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
        if ((empty($room['activeCameraId']) || empty($room['cameras'][$room['activeCameraId']]['isBroadcasting'])) && !empty($room['cameras'])) {
            foreach ($room['cameras'] as $cam) {
                if (!empty($cam['isBroadcasting'])) {
                    foreach ($room['cameras'] as $id => $c) {
                        $room['cameras'][$id]['isActive'] = ($id === $cam['id']);
                    }
                    $room['activeCameraId'] = $cam['id'];
                    $room['activeCameraUid'] = $cam['uid'];
                    $changed = true;
                    break;
                }
            }
        }

        // Auto-clear stale replay state if no Director is currently online
        if (empty($room['directors']) && !empty($room['graphics']['replayMode'])) {
            $room['graphics']['replayMode'] = false;
            $room['graphics']['replayDualMode'] = false;
            $room['graphics']['replayPaused'] = false;
            $room['graphics']['replayCameraId'] = null;
            $room['graphics']['replayCameraLabel'] = '';
            $changed = true;
        }

        // Auto-expire temporary event banners
        if (!empty($room['graphics']['eventBanner']['visible']) && !empty($room['graphics']['eventBanner']['expiresAt']) && $now >= (int) $room['graphics']['eventBanner']['expiresAt']) {
            $room['graphics']['eventBanner']['visible'] = false;
            $changed = true;
        }

        // Periodically auto-sync DB scores if Director has not manually overridden them
        if (empty($room['scoreboardEditedAt']) && ($now - (int) ($room['scoreboardDbSyncAt'] ?? 0)) >= 6) {
            $hydrated = $this->hydrateScoreboardFromMatch($roomId, $room['scoreboard'] ?? null);
            $room['scoreboardDbSyncAt'] = $now;
            if (is_array($hydrated)) {
                $room['scoreboard'] = $hydrated;
            }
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

    protected function pushSignal(string $roomId, string $targetId, array $signal): void
    {
        if ($targetId === '') {
            return;
        }
        $qKey = $this->signalQueueKey($roomId, $targetId);
        $this->withLock("lock_{$qKey}", function () use ($qKey, $signal) {
            $queue = Cache::get($qKey, []);
            if (!is_array($queue)) {
                $queue = [];
            }
            $queue[] = $signal;
            if (count($queue) > 60) {
                $queue = array_slice($queue, -60);
            }
            Cache::put($qKey, $queue, 120);
        });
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

    public function join(string $roomId, Request $request): JsonResponse
    {
        $role = (string) $request->input('role', 'viewer');
        $token = $this->extractToken($request);

        if ($role === 'director' && !self::isValidDirectorToken($roomId, $token)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director authorization required.'], 403);
        }
        if ($role === 'camera' && !self::isValidCameraKey($roomId, $token) && !self::isValidDirectorToken($roomId, $token)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Valid camera invite key required.'], 403);
        }

        return $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $role, $request) {
            $room = $this->getRoom($roomId);
            $now = now()->timestamp;

            if ($role === 'camera') {
                $deviceId = trim((string) $request->input('deviceId', ''));
                if ($deviceId !== '') {
                    foreach (($room['cameras'] ?? []) as $existingId => $existingCam) {
                        if (($existingCam['deviceId'] ?? '') === $deviceId) {
                            unset($room['cameras'][$existingId]);
                            if (($room['activeCameraId'] ?? null) === $existingId) {
                                $room['activeCameraId'] = null;
                                $room['activeCameraUid'] = null;
                            }
                        }
                    }
                }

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
                    'deviceId' => $deviceId,
                    'label' => substr($label, 0, 40),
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
                    'directorOnline' => !empty($room['directors']) || !empty($room['directorId']),
                    'directorId' => $room['directorId'],
                    'directorIds' => array_keys($room['directors'] ?? []),
                    'isActive' => $isFirst,
                    'activeCameraId' => $room['activeCameraId'],
                    'activeCameraUid' => $room['activeCameraUid'],
                    'cameras' => $this->publicCamerasList($room),
                    'scoreboard' => $room['scoreboard'],
                    'graphics' => $room['graphics'],
                    'viewerCount' => count($room['viewers'] ?? []),
                    'viewerIds' => array_keys($room['viewers'] ?? []),
                    'iceServers' => $this->iceServers(),
                ]);
            }

            if ($role === 'director') {
                $peerId = 'dir_' . Str::random(10);
                if (!isset($room['directors']) || !is_array($room['directors'])) {
                    $room['directors'] = [];
                }
                $room['directors'][$peerId] = $now;
                $room['directorId'] = $peerId;
                $room['directorLastSeen'] = $now;
                // Fresh/reloaded Director session always starts in LIVE mode so stale replay never sticks for viewers
                $room['graphics']['replayMode'] = false;
                $room['graphics']['replayDualMode'] = false;
                $room['graphics']['replayPaused'] = false;
                $room['graphics']['replayCameraId'] = null;
                $room['graphics']['replayCameraLabel'] = '';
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
                    'viewerIds' => array_keys($room['viewers'] ?? []),
                    'iceServers' => $this->iceServers(),
                ]);
            }

            $peerId = 'viewer_' . Str::random(10);
            $room['viewers'][$peerId] = $now;
            $this->saveRoom($roomId, $room);

            return response()->json([
                'success' => true,
                'uiVersion' => self::BROADCAST_UI_VERSION,
                'peerId' => $peerId,
                'roomId' => $roomId,
                'cameras' => $this->publicCamerasList($room),
                'activeCameraId' => $room['activeCameraId'],
                'activeCameraUid' => $room['activeCameraUid'],
                'scoreboard' => $room['scoreboard'],
                'graphics' => $room['graphics'],
                'viewerCount' => count($room['viewers'] ?? []),
                'iceServers' => $this->iceServers(),
            ]);
        });
    }

    public function state(string $roomId, Request $request): JsonResponse
    {
        $peerId = (string) $request->query('peerId', '');
        $role = (string) $request->query('role', '');
        $broadcastingParam = $request->query('broadcasting');
        $token = $this->extractToken($request);

        if ($role === 'director' && !self::isValidDirectorToken($roomId, $token)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director authorization required.'], 403);
        }
        if ($role === 'camera' && !self::isValidCameraKey($roomId, $token) && !self::isValidDirectorToken($roomId, $token)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Valid camera invite key required.'], 403);
        }

        $room = $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $peerId, $role, $broadcastingParam) {
            $room = $this->getRoom($roomId);
            $now = now()->timestamp;
            $dirty = false;

            if ($peerId !== '') {
                if ($role === 'camera' && isset($room['cameras'][$peerId])) {
                    $room['cameras'][$peerId]['lastSeen'] = $now;
                    if ($broadcastingParam === '1' && empty($room['cameras'][$peerId]['isBroadcasting'])) {
                        $room['cameras'][$peerId]['isBroadcasting'] = true;
                        if (empty($room['activeCameraId']) || empty($room['cameras'][$room['activeCameraId']]['isBroadcasting'])) {
                            foreach ($room['cameras'] as $id => $cam) {
                                $room['cameras'][$id]['isActive'] = ($id === $peerId);
                            }
                            $room['activeCameraId'] = $peerId;
                            $room['activeCameraUid'] = $room['cameras'][$peerId]['uid'];
                        }
                    }
                    $dirty = true;
                } elseif ($role === 'director') {
                    if (!isset($room['directors']) || !is_array($room['directors'])) {
                        $room['directors'] = [];
                    }
                    $room['directors'][$peerId] = $now;
                    $room['directorId'] = $peerId;
                    $room['directorLastSeen'] = $now;
                    $dirty = true;
                } elseif ($role === 'viewer') {
                    $room['viewers'][$peerId] = $now;
                    $dirty = true;
                }
            }

            if ($dirty) {
                $this->saveRoom($roomId, $room);
            }

            return $room;
        });

        $signals = [];
        if ($peerId !== '') {
            $qKey = $this->signalQueueKey($roomId, $peerId);
            $signals = $this->withLock("lock_{$qKey}", function () use ($qKey) {
                $pulled = Cache::pull($qKey, []);
                return is_array($pulled) ? $pulled : [];
            });
        }

        return response()->json([
            'success' => true,
            'uiVersion' => self::BROADCAST_UI_VERSION,
            'roomId' => $roomId,
            'directorOnline' => !empty($room['directors']) || !empty($room['directorId']),
            'directorId' => $room['directorId'],
            'directorIds' => array_keys($room['directors'] ?? []),
            'cameras' => $this->publicCamerasList($room),
            'activeCameraId' => $room['activeCameraId'],
            'activeCameraUid' => $room['activeCameraUid'],
            'scoreboard' => $room['scoreboard'],
            'graphics' => $room['graphics'],
            'viewerCount' => count($room['viewers'] ?? []),
            'viewerIds' => $role === 'director' ? array_keys($room['viewers'] ?? []) : [],
            'signals' => $signals,
        ]);
    }

    public function cameraReady(string $roomId, Request $request): JsonResponse
    {
        $token = $this->extractToken($request);
        if (!self::isValidCameraKey($roomId, $token) && !self::isValidDirectorToken($roomId, $token)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized camera signal.'], 403);
        }
        $cameraId = trim((string) $request->input('cameraId', ''));
        if ($cameraId === '') {
            return response()->json(['success' => false, 'error' => 'Camera ID required'], 422);
        }

        return $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $cameraId, $request) {
            $room = $this->getRoom($roomId);
            $now = now()->timestamp;

            // Auto-re-register if room cache was cleared (container restart / mobile tab sleep)
            if (!isset($room['cameras'][$cameraId])) {
                $deviceId = trim((string) $request->input('deviceId', ''));
                if ($deviceId !== '') {
                    foreach (($room['cameras'] ?? []) as $existingId => $existingCam) {
                        if (($existingCam['deviceId'] ?? '') === $deviceId && $existingId !== $cameraId) {
                            unset($room['cameras'][$existingId]);
                        }
                    }
                }
                $uid = (int) $request->input('uid', 0);
                if ($uid <= 0) {
                    $uid = preg_match('/^cam_(\d+)$/', $cameraId, $m) ? (int) $m[1] : random_int(100000, 9999999);
                }
                $label = trim((string) $request->input('label', '')) ?: ('Camera ' . (count($room['cameras']) + 1));
                $room['cameras'][$cameraId] = [
                    'id' => $cameraId,
                    'uid' => $uid,
                    'deviceId' => $deviceId,
                    'label' => substr($label, 0, 40),
                    'isActive' => false,
                    'isBroadcasting' => true,
                    'lastSeen' => $now,
                    'metadata' => [],
                ];
            } else {
                $room['cameras'][$cameraId]['isBroadcasting'] = true;
                $room['cameras'][$cameraId]['lastSeen'] = $now;
                if ($request->filled('label')) {
                    $room['cameras'][$cameraId]['label'] = substr(trim((string) $request->input('label')), 0, 40);
                }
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
        });
    }

    public function cameraStop(string $roomId, Request $request): JsonResponse
    {
        $token = $this->extractToken($request);
        if (!self::isValidCameraKey($roomId, $token) && !self::isValidDirectorToken($roomId, $token)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized camera signal.'], 403);
        }
        $cameraId = (string) $request->input('cameraId', '');
        $remove = (bool) $request->boolean('remove', false);

        return $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $cameraId, $remove) {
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
        });
    }

    public function leave(string $roomId, Request $request): JsonResponse
    {
        $peerId = (string) $request->input('peerId', '');
        $role = (string) $request->input('role', '');
        $token = $this->extractToken($request);
        if ($role === 'director' && !self::isValidDirectorToken($roomId, $token)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }
        if ($role === 'camera' && !self::isValidCameraKey($roomId, $token) && !self::isValidDirectorToken($roomId, $token)) {
            return response()->json(['success' => false, 'error' => 'Unauthorized'], 403);
        }

        return $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $peerId, $role) {
            $room = $this->getRoom($roomId);
            if ($peerId !== '') {
                if ($role === 'camera' && isset($room['cameras'][$peerId])) {
                    unset($room['cameras'][$peerId]);
                    if ($room['activeCameraId'] === $peerId) {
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
                } elseif ($role === 'director') {
                    if (isset($room['directors'][$peerId])) {
                        unset($room['directors'][$peerId]);
                    }
                    if ($room['directorId'] === $peerId) {
                        $keys = array_keys($room['directors'] ?? []);
                        $room['directorId'] = !empty($keys) ? end($keys) : null;
                        $room['directorLastSeen'] = $room['directorId'] ? ($room['directors'][$room['directorId']] ?? 0) : 0;
                    }
                } elseif ($role === 'viewer') {
                    unset($room['viewers'][$peerId]);
                }
                $this->saveRoom($roomId, $room);
                Cache::forget($this->signalQueueKey($roomId, $peerId));
            }
            return response()->json(['success' => true]);
        });
    }

    public function switchCamera(string $roomId, Request $request): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }
        $cameraId = (string) $request->input('cameraId', '');

        return $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $cameraId) {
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

            // Immediately notify viewers of active camera switch
            foreach (array_keys($room['viewers'] ?? []) as $viewerId) {
                $this->pushSignal($roomId, $viewerId, [
                    'fromId' => $room['directorId'] ?? 'director',
                    'type' => 'switch-camera',
                    'payload' => [
                        'activeCameraId' => $room['activeCameraId'],
                        'activeCameraUid' => $room['activeCameraUid'],
                    ],
                    'ts' => now()->timestamp,
                ]);
            }

            return response()->json([
                'success' => true,
                'activeCameraId' => $room['activeCameraId'],
                'activeCameraUid' => $room['activeCameraUid'],
                'cameras' => $this->publicCamerasList($room),
            ]);
        });
    }

    public function updateCameraLabel(string $roomId, Request $request): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }
        $cameraId = (string) $request->input('cameraId', '');
        $label = substr(trim((string) $request->input('label', '')), 0, 40);

        return $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $cameraId, $label) {
            $room = $this->getRoom($roomId);

            if (isset($room['cameras'][$cameraId]) && $label !== '') {
                $room['cameras'][$cameraId]['label'] = $label;
                $this->saveRoom($roomId, $room);
            }

            return response()->json([
                'success' => true,
                'cameras' => $this->publicCamerasList($room),
            ]);
        });
    }

    public function updateScoreboard(string $roomId, Request $request): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }
        return $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $request) {
            $room = $this->getRoom($roomId);
            if ($request->boolean('syncDb', false)) {
                $hydrated = $this->hydrateScoreboardFromMatch($roomId, $room['scoreboard'] ?? null);
                if (is_array($hydrated)) {
                    $room['scoreboard'] = $hydrated;
                    $room['scoreboardEditedAt'] = 0;
                    $room['scoreboardDbSyncAt'] = now()->timestamp;
                    $this->saveRoom($roomId, $room);
                }
                return response()->json(['success' => true, 'scoreboard' => $room['scoreboard']]);
            }

            $incoming = $request->all();
            if (is_array($incoming)) {
                unset($incoming['syncDb']);
                $room['scoreboard'] = array_merge($room['scoreboard'], $incoming);
                $room['scoreboardEditedAt'] = now()->timestamp;
                $this->saveRoom($roomId, $room);
            }

            return response()->json(['success' => true, 'scoreboard' => $room['scoreboard']]);
        });
    }

    public function updateGraphics(string $roomId, Request $request): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }
        return $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $request) {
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
                if (isset($incoming['externalStream']) && is_array($incoming['externalStream'])) {
                    $ext = $incoming['externalStream'];
                    $rawUrl = trim((string) ($ext['url'] ?? ''));
                    $parsed = self::parseExternalStreamEmbed($rawUrl);
                    $room['graphics']['externalStream'] = [
                        'url' => $rawUrl,
                        'embedUrl' => $parsed['embedUrl'],
                        'platform' => $parsed['platform'],
                        'active' => !empty($ext['active']) && $parsed['embedUrl'] !== '',
                    ];
                    // Also persist watch URL on linked DB match if organizer cleared/set it
                    if (preg_match('/^match[-_](\d+)$/i', $roomId, $m)) {
                        try {
                            CricketMatch::where('id', (int) $m[1])->update([
                                'stream_url' => $rawUrl !== '' ? $rawUrl : null,
                            ]);
                            CricketMatch::forgetLocalCenterCache((int) $m[1]);
                        } catch (\Throwable $e) {}
                    }
                    unset($incoming['externalStream']);
                }
                $room['graphics'] = array_merge($room['graphics'], $incoming);
                $this->saveRoom($roomId, $room);
            }

            return response()->json(['success' => true, 'graphics' => $room['graphics']]);
        });
    }

    public static function parseExternalStreamEmbed(?string $url): array
    {
        $clean = trim((string) $url);
        if ($clean === '') {
            return ['embedUrl' => '', 'platform' => ''];
        }
        if (preg_match('/(?:youtube\.com\/(?:watch\?.*v=|live\/|embed\/|shorts\/|v\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i', $clean, $m)) {
            return [
                'embedUrl' => "https://www.youtube-nocookie.com/embed/{$m[1]}?autoplay=1&mute=1&playsinline=1&rel=0&fs=0&modestbranding=1",
                'platform' => 'youtube',
            ];
        }
        if (str_contains(strtolower($clean), 'facebook.com') || str_contains(strtolower($clean), 'fb.watch')) {
            return [
                'embedUrl' => 'https://www.facebook.com/plugins/video.php?href=' . urlencode($clean) . '&show_text=false&autoplay=true',
                'platform' => 'facebook',
            ];
        }
        if (preg_match('/twitch\.tv\/([a-zA-Z0-9_]+)/i', $clean, $m)) {
            $host = request()->getHost() ?: 'localhost';
            return [
                'embedUrl' => "https://player.twitch.tv/?channel={$m[1]}&parent={$host}",
                'platform' => 'twitch',
            ];
        }
        return ['embedUrl' => '', 'platform' => ''];
    }

    public function rtmpAutoCreate(string $roomId, Request $request, SocialPublishService $social): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }

        $platform = strtolower(trim((string) $request->input('platform', 'youtube')));
        $title = trim((string) $request->input('title', 'CricApp Live Cricket Match'));
        $description = trim((string) $request->input('description', 'Watch live cricket scores & commentary on CricApp.in'));
        $privacy = trim((string) $request->input('privacy', 'public'));

        try {
            $result = match ($platform) {
                'youtube' => $social->createYouTubeLiveBroadcast($title, $description, $privacy),
                'facebook' => $social->createFacebookLiveVideo($title, $description),
                default => throw new \InvalidArgumentException('Unsupported platform: ' . $platform),
            };
            return response()->json(['success' => true, 'data' => $result]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function rtmpStart(string $roomId, Request $request, RtmpBroadcastService $rtmp): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }

        try {
            $status = $rtmp->startSession($roomId, $request->all());
            $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId, $status) {
                $room = $this->getRoom($roomId);
                $room['graphics']['rtmpLive'] = [
                    'active' => true,
                    'platforms' => $status['platforms'] ?? [],
                    'youtubeWatchUrl' => $status['youtubeWatchUrl'] ?? '',
                    'facebookWatchUrl' => $status['facebookWatchUrl'] ?? '',
                ];
                $this->saveRoom($roomId, $room);
            });
            return response()->json(['success' => true, 'status' => $status]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function rtmpChunk(string $roomId, Request $request, RtmpBroadcastService $rtmp): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }

        $sessionId = trim((string) ($request->header('X-Rtmp-Session') ?: $request->input('sessionId', '')));
        $seq = (int) ($request->header('X-Rtmp-Seq') ?: $request->input('seq', 0));
        $binary = $request->hasFile('chunk')
            ? (string) file_get_contents($request->file('chunk')->getRealPath())
            : (string) $request->getContent();

        try {
            $status = $rtmp->appendChunk($roomId, $sessionId, $seq, $binary);
            return response()->json(['success' => true, 'status' => $status]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function rtmpStop(string $roomId, Request $request, RtmpBroadcastService $rtmp): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }

        $sessionId = trim((string) $request->input('sessionId', ''));
        $status = $rtmp->stopSession($roomId, $sessionId !== '' ? $sessionId : null);

        $this->withLock('lock_room_' . $this->safeRoomId($roomId), function () use ($roomId) {
            $room = $this->getRoom($roomId);
            $room['graphics']['rtmpLive'] = [
                'active' => false,
                'platforms' => [],
                'youtubeWatchUrl' => '',
                'facebookWatchUrl' => '',
            ];
            $this->saveRoom($roomId, $room);
        });

        return response()->json(['success' => true, 'status' => $status]);
    }

    public function rtmpStatus(string $roomId, Request $request, RtmpBroadcastService $rtmp): JsonResponse
    {
        if (!self::isValidDirectorToken($roomId, $this->extractToken($request))) {
            return response()->json(['success' => false, 'error' => 'Unauthorized: Director only.'], 403);
        }

        $sessionId = trim((string) $request->query('sessionId', ''));
        return response()->json([
            'success' => true,
            'capabilities' => $rtmp->checkCapabilities(),
            'status' => $rtmp->getStatus($roomId, $sessionId !== '' ? $sessionId : null),
        ]);
    }

    public function relaySignal(string $roomId, Request $request): JsonResponse
    {
        // Decode raw JSON to bypass TrimStrings/ConvertEmptyStringsToNull which strip CRLF from WebRTC SDP
        $raw = json_decode((string) $request->getContent(), true);
        if (!is_array($raw)) {
            $raw = [];
        }

        $targetId = trim((string) ($raw['targetId'] ?? $request->input('targetId', '')));
        $fromId = trim((string) ($raw['fromId'] ?? $request->input('fromId', '')));
        $type = trim((string) ($raw['type'] ?? $request->input('type', '')));
        $payload = array_key_exists('payload', $raw) ? $raw['payload'] : $request->input('payload');

        if ($targetId === '' || $fromId === '' || $type === '') {
            return response()->json(['success' => false, 'error' => 'Invalid signal parameters'], 422);
        }

        $token = $this->extractToken($request);
        $directorOnlySignals = ['director-commentary', 'replay-start', 'replay-end', 'drs-control', 'audio-mixer', 'switch-camera'];
        if (str_starts_with($fromId, 'dir_') || $fromId === 'director' || in_array($type, $directorOnlySignals, true)) {
            if (!self::isValidDirectorToken($roomId, $token)) {
                return response()->json(['success' => false, 'error' => 'Unauthorized director signal.'], 403);
            }
        } elseif (str_starts_with($fromId, 'cam_')) {
            if (!self::isValidCameraKey($roomId, $token) && !self::isValidDirectorToken($roomId, $token)) {
                return response()->json(['success' => false, 'error' => 'Unauthorized camera signal.'], 403);
            }
        }

        if (is_array($payload) && isset($payload['sdp']) && is_string($payload['sdp'])) {
            $sdp = preg_replace('/\r?\n/', "\r\n", $payload['sdp']);
            $payload['sdp'] = rtrim($sdp, "\r\n") . "\r\n";
        }

        $this->pushSignal($roomId, $targetId, [
            'fromId' => $fromId,
            'type' => $type,
            'payload' => $payload,
            'ts' => now()->timestamp,
        ]);

        return response()->json(['success' => true]);
    }
}
