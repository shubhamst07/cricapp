<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\MatchPost;
use App\Models\User;
use App\Services\CommunityCreatorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display a user's Instagram-style profile.
     */
    public function show(Request $request, string|int|null $id = null): View|RedirectResponse
    {
        $viewer = Auth::user();

        if ($id === null) {
            if (!$viewer) {
                return redirect()->guest(route('login'));
            }
            $user = $viewer;
        } else {
            if (is_numeric($id)) {
                $user = User::where('id', (int) $id)->first();
            } else {
                $decoded = html_entity_decode(trim(urldecode((string) $id)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $cleanUsername = ltrim($decoded, '@');
                $slugCandidate = CommunityCreatorService::toUsernameSlug($decoded);

                $user = User::whereRaw('LOWER(username) = ?', [strtolower($cleanUsername)])
                    ->orWhereRaw('LOWER(name) = ?', [strtolower($decoded)])
                    ->orWhereRaw('LOWER(username) = ?', [$slugCandidate])
                    ->first();

                // Legacy community creator posts without user_id: auto-resolve into a real profile so Search Console & clicks never 404
                if (!$user && $decoded !== '') {
                    $legacyPost = MatchPost::whereRaw('LOWER(user_name) = ?', [strtolower($decoded)])->first();
                    if ($legacyPost) {
                        $user = CommunityCreatorService::resolveOrCreateForName($legacyPost->user_name, $legacyPost->team_tag);
                        MatchPost::whereNull('user_id')
                            ->whereRaw('LOWER(user_name) = ?', [strtolower($legacyPost->user_name)])
                            ->update(['user_id' => $user->id]);
                    }
                }
            }

            if (!$user) {
                return redirect()->route('feed', [], 301);
            }
        }

        // Load stats
        $user->loadCount(['posts', 'followers', 'following']);

        // Load user's posts (including legacy posts created before session user_id was attached)
        $posts = \App\Models\MatchPost::where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere(function ($q2) use ($user) {
                        $q2->whereNull('user_id')
                            ->whereRaw('LOWER(user_name) = ?', [strtolower($user->name)]);
                    });
            })
            ->withCount('comments')
            ->with(['comments' => function ($q) {
                $q->orderByDesc('is_pinned')->latest()->take(50);
            }])
            ->latest()
            ->get();

        $user->setAttribute('posts_count', $posts->count());

        $isOwner = $viewer && ($viewer->id === $user->id);
        $isFollowing = $viewer && !$isOwner ? $viewer->isFollowing($user->id) : false;

        // Suggested cricket creators/fans to follow
        $suggestedUsers = User::where('id', '!=', $user->id)
            ->when($viewer, fn($q) => $q->where('id', '!=', $viewer->id))
            ->withCount(['followers', 'posts'])
            ->take(5)
            ->get();

        $matchPerformances = $user->matchPerformances()
            ->whereHas('match')
            ->with(['match'])
            ->latest()
            ->take(10)
            ->get();

        $organizedMatches = collect();
        $organizedTournaments = collect();
        try {
            $organizedMatches = \App\Models\CricketMatch::where('user_id', $user->id)
                ->latest('match_date')
                ->latest('id')
                ->take(12)
                ->get();
        } catch (\Throwable $e) {}

        try {
            $organizedTournaments = \App\Models\Tournament::where('user_id', $user->id)
                ->withCount('fixtures')
                ->latest()
                ->take(6)
                ->get();
        } catch (\Throwable $e) {}

        return view('profile.show', [
            'user' => $user,
            'posts' => $posts,
            'matchPerformances' => $matchPerformances,
            'organizedMatches' => $organizedMatches,
            'organizedTournaments' => $organizedTournaments,
            'isOwner' => $isOwner,
            'isFollowing' => $isFollowing,
            'suggestedUsers' => $suggestedUsers,
        ]);
    }

    /**
     * Display the user's profile edit form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, \App\Services\ImageKitService $imageKit): RedirectResponse|JsonResponse
    {
        $user = $request->user() ?: Auth::user();
        if (!$user) {
            abort(401);
        }

        $validated = $request->validated();

        if ($request->filled('cropped_avatar')) {
            $b64 = $request->input('cropped_avatar');
            $cloudUrl = $imageKit->upload($b64, '/cricapp/avatars', 'avatar_' . $user->id . '_' . time() . '.png');
            $validated['avatar'] = $cloudUrl ?: $b64;
        } elseif ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            $cloudUrl = $imageKit->upload($file, '/cricapp/avatars');
            if ($cloudUrl) {
                $validated['avatar'] = $cloudUrl;
            } else {
                $uploadDir = public_path('uploads/avatars');
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $filename = 'avatar_' . $user->id . '_' . time() . '.' . $file->getClientOriginalExtension();
                $file->move($uploadDir, $filename);
                $validated['avatar'] = 'uploads/avatars/' . $filename;
            }
        }

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Profile updated successfully!',
                'user' => $user,
            ]);
        }

        return Redirect::route('profile.show', ['id' => $user->id])->with('status', 'profile-updated');
    }

    /**
     * Update cropped avatar directly.
     */
    public function updateAvatar(Request $request, \App\Services\ImageKitService $imageKit): JsonResponse
    {
        $user = $request->user() ?: Auth::user();
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized'], 401);
        }

        $avatarData = $request->input('avatar') ?: $request->input('cropped_avatar');

        if ($avatarData && str_starts_with($avatarData, 'data:image/')) {
            $cloudUrl = $imageKit->upload($avatarData, '/cricapp/avatars', 'avatar_' . $user->id . '_' . time() . '.png');
            $user->avatar = $cloudUrl ?: $avatarData;
            $user->save();

            return response()->json([
                'status' => 'success',
                'message' => 'Profile picture updated successfully! 📸',
                'avatar_url' => $user->avatar_url,
            ]);
        }

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            $cloudUrl = $imageKit->upload($file, '/cricapp/avatars');
            if ($cloudUrl) {
                $user->avatar = $cloudUrl;
            } else {
                $uploadDir = public_path('uploads/avatars');
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $filename = 'avatar_' . $user->id . '_' . time() . '.' . $file->getClientOriginalExtension();
                $file->move($uploadDir, $filename);
                $user->avatar = 'uploads/avatars/' . $filename;
            }
            $user->save();

            return response()->json([
                'status' => 'success',
                'message' => 'Profile picture updated successfully! 📸',
                'avatar_url' => $user->avatar_url,
            ]);
        }

        return response()->json(['status' => 'error', 'message' => 'No image data received.'], 422);
    }

    /**
     * Toggle follow / unfollow a user.
     */
    public function toggleFollow(Request $request, User $user): JsonResponse
    {
        $currentUser = Auth::user();
        if (!$currentUser) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please login to follow creators.'
            ], 401);
        }

        if ($currentUser->id === $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'You cannot follow yourself.'
            ], 422);
        }

        $alreadyFollowing = $currentUser->isFollowing($user->id);

        if ($alreadyFollowing) {
            $currentUser->following()->detach($user->id);
            $isFollowing = false;
            $msg = "Unfollowed {$user->name}";
        } else {
            $currentUser->following()->attach($user->id);
            $isFollowing = true;
            $msg = "Now following {$user->name} 🎉";
        }

        $followersCount = $user->followers()->count();

        return response()->json([
            'status' => 'success',
            'following' => $isFollowing,
            'followers_count' => $followersCount,
            'message' => $msg,
        ]);
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
