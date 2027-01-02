<x-app-layout>
    @section('title', 'Cricket Feed, Match Moments & Fan Buzz | CricApp.in')
    @section('meta_description', 'Scroll live cricket buzz, match highlights, fan banter, memes, and trending cricket updates on CricApp.in.')
    @section('canonical', route('feed'))
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-gradient-to-tr from-amber-500 via-rose-500 to-purple-600 p-0.5 shadow-md flex items-center justify-center">
                    <div class="w-full h-full bg-white dark:bg-slate-900 rounded-[14px] flex items-center justify-center text-slate-900 dark:text-white">
                        <svg class="w-5 h-5 text-rose-500 dark:text-rose-400" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M2 10.5a1.5 1.5 0 113 0v6a1.5 1.5 0 01-3 0v-6zM6 10.333v5.43a2 2 0 001.106 1.79l.05.025A4 4 0 008.943 18h5.416a2 2 0 001.962-1.608l1.2-6A2 2 0 0015.56 8H12V4a2 2 0 00-2-2 1 1 0 00-1 1v.667a4 4 0 01-.8 2.4L6.8 7.933a2 2 0 00-.8 2.4z"/>
                        </svg>
                    </div>
                </div>
                <div>
                    <h2 class="text-lg sm:text-xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                        <span>Cricket Buzz & Social Feed</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-500/10 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border border-rose-500/30 uppercase tracking-wider">LIVE FEED</span>
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Scroll trending match moments, memes, reels & fan banter</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <a href="{{ route('live-scores.index') }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-800 dark:text-white bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-white/10 transition shadow-sm">
                    <svg class="w-3.5 h-3.5 text-rose-500 dark:text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                    <span>Match Center</span>
                </a>
            </div>
        </div>
    </x-slot>

    <script>
        function cricketFeedApp() {
            return {
                activeSection: 'feed',
                feedFilter: 'all',
                selectedMatch: 'all',
                searchQuery: '',
                focusPostId: {{ (int) ($focusPostId ?? 0) }},
                init() {
                    const urlPost = parseInt(new URLSearchParams(window.location.search).get('post') || '0', 10);
                    const targetId = this.focusPostId || urlPost;
                    if (targetId > 0) {
                        this.focusPostId = targetId;
                        this.feedFilter = 'all';
                        this.selectedMatch = 'all';
                        this.openComments[targetId] = true;
                        this.$nextTick(() => {
                            const el = document.getElementById('post-' + targetId);
                            if (el) {
                                setTimeout(() => el.scrollIntoView({ behavior: 'smooth', block: 'center' }), 150);
                            }
                        });
                    }
                },
                showCreateModal: false,
                newMatchId: @json($cricbuzzMatches->first()['id'] ?? '147942'),
                newPostContent: '',
                newPostName: localStorage.getItem('cricket_fan_name') || @json(Auth::user()->name ?? ''),
                newPostInsta: '',
                newPostMedia: '',
                selectedFile: null,
                previewUrl: null,
                isPosting: false,
                toastMsg: null,
                showToast(msg) {
                    this.toastMsg = msg;
                    setTimeout(() => { this.toastMsg = null; }, 3000);
                },
                likedPosts: JSON.parse(localStorage.getItem('cricket_liked_posts') || '[]'),
                likedComments: JSON.parse(localStorage.getItem('cricket_liked_comments') || '[]'),
                savedPosts: JSON.parse(localStorage.getItem('cricket_saved_posts') || '[]'),
                openComments: {},
                newCommentText: {},
                submittingComment: {},
                toggleComments(postId) {
                    this.openComments[postId] = !this.openComments[postId];
                },
                toggleSave(postId) {
                    if (this.savedPosts.includes(postId)) {
                        this.savedPosts = this.savedPosts.filter(id => id !== postId);
                        this.showToast('Post removed from saved bookmarks');
                    } else {
                        this.savedPosts.push(postId);
                        this.showToast('Post saved to bookmarks! 🔖');
                    }
                    localStorage.setItem('cricket_saved_posts', JSON.stringify(this.savedPosts));
                },
                async likePost(id) {
                    if (this.likedPosts.includes(id)) return;
                    this.likedPosts.push(id);
                    localStorage.setItem('cricket_liked_posts', JSON.stringify(this.likedPosts));
                    try {
                        const res = await fetch('/feed/posts/' + id + '/like', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': @json(csrf_token())
                            },
                            credentials: 'same-origin'
                        });
                        if (res.ok) {
                            const data = await res.json();
                            const el = document.getElementById('like-count-' + id);
                            if (el) el.innerText = data.likes_count;
                        }
                    } catch(e) {}
                    this.showToast('Liked post! ❤️');
                },
                sharePost(id, matchName) {
                    const url = window.location.origin + '/live-scores/' + id + '?tab=buzz';
                    if (typeof window.gtag === 'function') window.gtag('event', 'share', { method: navigator.share ? 'native' : 'clipboard', content_type: 'match_post', item_id: String(id) });
                    if (navigator.share) {
                        navigator.share({
                            title: 'Cricket Buzz - ' + matchName,
                            text: 'Check out this cricket post on LiveCricket!',
                            url: url
                        }).catch(() => {});
                    } else {
                        navigator.clipboard.writeText(url);
                        this.showToast('Post link copied to clipboard! 📋');
                    }
                },
                async likeComment(commentId) {
                    if (this.likedComments.includes(commentId)) return;
                    this.likedComments.push(commentId);
                    localStorage.setItem('cricket_liked_comments', JSON.stringify(this.likedComments));
                    try {
                        const res = await fetch('/feed/comments/' + commentId + '/like', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': @json(csrf_token())
                            },
                            credentials: 'same-origin'
                        });
                        if (res.ok) {
                            const data = await res.json();
                            const el = document.getElementById('comment-like-count-' + commentId);
                            if (el) el.innerText = data.likes_count;
                        }
                    } catch (e) {}
                    this.showToast('Comment liked! ❤️');
                },
                async pinComment(commentId) {
                    try {
                        const res = await fetch('/feed/comments/' + commentId + '/pin', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': @json(csrf_token())
                            },
                            credentials: 'same-origin'
                        });
                        if (res.ok) {
                            const data = await res.json();
                            this.showToast(data.is_pinned ? 'Comment pinned to top! 📌' : 'Comment unpinned');
                            setTimeout(() => { window.location.href = @json(route('feed')) + '?refresh=true'; }, 350);
                        } else {
                            const data = await res.json().catch(() => ({}));
                            this.showToast(data.message || 'Could not pin comment');
                        }
                    } catch (e) {
                        this.showToast('Network error');
                    }
                },
                replyToComment(postId, userName) {
                    const cleanName = (userName || '').trim();
                    if (!cleanName) return;
                    this.openComments[postId] = true;
                    const current = (this.newCommentText[postId] || '').trim();
                    const mention = '@' + cleanName + ' ';
                    if (!current.startsWith(mention)) {
                        this.newCommentText[postId] = mention + current;
                    }
                    this.$nextTick(() => {
                        const input = document.getElementById('comment-input-' + postId);
                        if (input) {
                            input.focus();
                            const len = input.value.length;
                            input.setSelectionRange(len, len);
                        }
                    });
                },
                escapeHtml(str) {
                    return String(str ?? '')
                        .replace(/&/g, '&amp;')
                        .replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;')
                        .replace(/'/g, '&#39;');
                },
                async submitComment(postId) {
                    const text = (this.newCommentText[postId] || '').trim();
                    if (!text) return;

                    this.submittingComment[postId] = true;
                    try {
                        const author = (this.newPostName || '').trim() || 'Cricket Fan';
                        localStorage.setItem('cricket_fan_name', author);

                        const res = await fetch('/feed/posts/' + postId + '/comments', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': @json(csrf_token())
                            },
                            credentials: 'same-origin',
                            body: JSON.stringify({
                                comment: text,
                                user_name: author
                            })
                        });

                        if (res.ok) {
                            const resJson = await res.json();
                            if (resJson.status === 'success' && resJson.data) {
                                const listEl = document.getElementById('comments-list-' + postId);
                                if (listEl) {
                                    const cUser = resJson.data.user_name || 'Cricket Fan';
                                    const cProfileUrl = resJson.data.user_id
                                        ? '/profile/' + encodeURIComponent(resJson.data.user_id)
                                        : '#';
                                    const safeUser = this.escapeHtml(cUser);
                                    const safeComment = this.escapeHtml(resJson.data.comment);
                                    const newCommentHtml = `
                                        <div class="flex items-start gap-2.5 p-2.5 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200/60 dark:border-white/5 text-xs animate-in fade-in">
                                            <a href="${cProfileUrl}" class="w-7 h-7 rounded-lg bg-rose-600 text-white font-black text-[10px] flex items-center justify-center shrink-0 hover:opacity-85 transition">
                                                ${safeUser.charAt(0).toUpperCase()}
                                            </a>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center justify-between gap-2">
                                                    <a href="${cProfileUrl}" class="font-bold text-slate-900 dark:text-white hover:text-indigo-500 dark:hover:text-indigo-400 text-[11px] transition">${safeUser}</a>
                                                    <div class="flex items-center gap-2 shrink-0">
                                                        <button type="button" data-like-comment="${resJson.data.id}" class="text-[10px] font-bold text-slate-500 hover:text-rose-500 cursor-pointer flex items-center gap-0.5">
                                                            <span>🤍</span><span id="comment-like-count-${resJson.data.id}">0</span>
                                                        </button>
                                                        <button type="button" data-reply-post="${postId}" data-reply-user="${safeUser}" class="text-[10px] font-bold text-indigo-500 hover:text-indigo-400 cursor-pointer">Reply</button>
                                                        <span class="text-[10px] text-slate-500 dark:text-slate-400">Just now</span>
                                                    </div>
                                                </div>
                                                <p class="text-slate-700 dark:text-slate-200 mt-0.5 text-xs leading-relaxed">${safeComment}</p>
                                            </div>
                                        </div>
                                    `;
                                    listEl.insertAdjacentHTML('afterbegin', newCommentHtml);
                                    const newLikeBtn = listEl.querySelector(`[data-like-comment="${resJson.data.id}"]`);
                                    if (newLikeBtn) newLikeBtn.addEventListener('click', () => this.likeComment(resJson.data.id));
                                    const newReplyBtn = listEl.querySelector(`[data-reply-post="${postId}"][data-reply-user]`);
                                    if (newReplyBtn) newReplyBtn.addEventListener('click', () => this.replyToComment(postId, cUser));
                                }

                                const badgeEl = document.getElementById('comment-count-' + postId);
                                if (badgeEl) {
                                    badgeEl.innerText = resJson.comments_count;
                                }

                                this.newCommentText[postId] = '';
                                this.openComments[postId] = true;
                                this.showToast('Comment posted! 💬');
                            }
                        }
                    } catch (err) {
                        console.error(err);
                    } finally {
                        this.submittingComment[postId] = false;
                    }
                },
                handleFileChange(e) {
                    const file = e.target.files[0];
                    if (!file) return;
                    this.selectedFile = file;
                    this.isVideoSelected = file.type.startsWith('video/') || /\.(mp4|mov|webm)$/i.test(file.name);
                    this.previewUrl = URL.createObjectURL(file);
                    this.newPostMedia = '';
                },
                isVideoSelected: false,
                postError: '',
                removeFile() {
                    if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
                    this.selectedFile = null;
                    this.isVideoSelected = false;
                    this.previewUrl = null;
                    if (this.$refs.fileInput) this.$refs.fileInput.value = '';
                },
                async submitNewPost() {
                    if (!this.newPostContent.trim()) return;
                    this.isPosting = true;
                    this.postError = '';
                    try {
                        const author = this.newPostName.trim() || 'Cricket Fan';
                        localStorage.setItem('cricket_fan_name', author);

                        const formData = new FormData();
                        formData.append('content', this.newPostContent);
                        formData.append('user_name', author);
                        if (this.newPostInsta.trim()) formData.append('insta_url', this.newPostInsta.trim());
                        if (this.newPostMedia.trim()) formData.append('media_url', this.newPostMedia.trim());
                        if (this.selectedFile) {
                            formData.append('image', this.selectedFile);
                            formData.append('post_type', this.isVideoSelected ? 'video' : 'meme');
                        }

                        const res = await fetch('/feed/matches/' + this.newMatchId + '/posts', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': @json(csrf_token())
                            },
                            credentials: 'same-origin',
                            body: formData
                        });

                        const data = await res.json().catch(() => ({}));
                        if (res.ok) {
                            this.showToast('Your post is live in Cricket Feed! 🔥');
                            setTimeout(() => { window.location.href = @json(route('feed')) + '?refresh=true'; }, 500);
                        } else {
                            this.postError = data.message || 'Could not publish post. Please try again.';
                        }
                    } catch(e) {
                        console.error(e);
                        this.postError = 'Network error while uploading post.';
                    } finally {
                        this.isPosting = false;
                    }
                }
            };
        }
    </script>

    <div class="insta-feed-page"
         @feed-reply-comment.document="replyToComment($event.detail.postId, $event.detail.userName)"
         @feed-like-comment.document="likeComment($event.detail.commentId)"
         x-data="cricketFeedApp()">
        <style>
            .insta-feed-page {
                font-family: 'Figtree', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
                min-height: 100vh;
                background: #f8fafc;
                color: #0f172a;
                padding-bottom: 5rem;
                transition: background-color 0.2s ease, color 0.2s ease;
            }

            .dark .insta-feed-page {
                background: #090d16;
                color: #f8fafc;
            }

            .story-ring {
                background: linear-gradient(45deg, #f09433 0%, #e6683c 25%, #dc2743 50%, #cc2366 75%, #bc1888 100%);
            }

            .insta-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 20px;
                overflow: hidden;
                box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
                transition: transform 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
            }

            .dark .insta-card {
                background: #111827;
                border: 1px solid rgba(255, 255, 255, 0.08);
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
            }

            .insta-card:hover {
                border-color: #cbd5e1;
            }

            .dark .insta-card:hover {
                border-color: rgba(255, 255, 255, 0.15);
            }

            .heart-pop {
                animation: pop 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            }
            @keyframes pop {
                0% { transform: scale(1); }
                50% { transform: scale(1.3); }
                100% { transform: scale(1); }
            }

            /* Custom subtle scrollbar */
            .stories-scroll::-webkit-scrollbar {
                display: none;
            }
            .stories-scroll {
                -ms-overflow-style: none;
                scrollbar-width: none;
            }
        </style>

        <!-- Floating Toast Notification -->
        <div
            x-show="toastMsg"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-4"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-4"
            class="fixed bottom-6 right-6 z-50 px-4 py-2.5 bg-slate-900 border border-indigo-500/50 text-white text-xs font-bold rounded-2xl shadow-2xl flex items-center gap-2 backdrop-blur-md"
            style="display: none;"
        >
            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
            <span x-text="toastMsg"></span>
        </div>

        <div class="max-w-4xl mx-auto px-3 sm:px-6 pt-5 space-y-6">
            <!-- ==================== TOP SECTION: CRICKET STORIES / MATCH CAROUSEL ==================== -->
            <div class="bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-white/10 rounded-2xl p-4 backdrop-blur-md shadow-sm dark:shadow-xl">
                <div class="flex items-center justify-between mb-3 px-1">
                    <span class="text-xs font-black uppercase text-slate-500 dark:text-slate-400 tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-rose-500 animate-ping"></span>
                        Trending Match Stories
                    </span>
                    <span class="text-[11px] text-slate-500 dark:text-slate-400 font-bold">Tap to filter match feed</span>
                </div>

                <div class="flex items-center gap-4 overflow-x-auto stories-scroll pb-1">
                    <!-- 'All Matches' Story -->
                    <button
                        type="button"
                        @click="selectedMatch = 'all'"
                        class="flex flex-col items-center gap-1.5 shrink-0 group cursor-pointer focus:outline-none"
                    >
                        <div class="w-16 h-16 rounded-full p-0.5 transition group-hover:scale-105"
                             :class="selectedMatch === 'all' ? 'story-ring' : 'bg-slate-200 dark:bg-slate-700'">
                            <div class="w-full h-full rounded-full bg-white dark:bg-slate-900 flex items-center justify-center text-slate-900 dark:text-white text-xs font-black border-2 border-white dark:border-slate-900">
                                ALL 🏏
                            </div>
                        </div>
                        <span class="text-[11px] font-bold truncate max-w-[70px] text-center"
                              :class="selectedMatch === 'all' ? 'text-slate-900 dark:text-white' : 'text-slate-500 dark:text-slate-400'">
                            All Feed
                        </span>
                    </button>

                    <!-- Stories for Distinct Cricbuzz Matches -->
                    @php
                        $storyMatches = $cricbuzzMatches->take(12);
                    @endphp
                    @foreach($storyMatches as $sm)
                        @php
                            $teams = $sm['teams'] ?? [$sm['team1'] ?? 'Team A', $sm['team2'] ?? 'Team B'];
                            $abbr = count($teams) >= 2 ? strtoupper(substr($teams[0], 0, 3)) . 'v' . strtoupper(substr($teams[1], 0, 3)) : 'CRIC';
                            $isLive = strtolower($sm['status'] ?? '') === 'live';
                            $sName = $sm['name'] ?? $sm['title'] ?? 'Cricket Match';
                        @endphp
                        <button
                            type="button"
                            @click="selectedMatch = '{{ $sm['id'] }}'"
                            class="flex flex-col items-center gap-1.5 shrink-0 group cursor-pointer focus:outline-none"
                            title="{{ $sName }}"
                        >
                            <div class="w-16 h-16 rounded-full p-0.5 transition group-hover:scale-105 relative"
                                 :class="selectedMatch === '{{ $sm['id'] }}' ? 'story-ring' : 'bg-gradient-to-tr from-amber-500 via-rose-500 to-purple-600'">
                                <div class="w-full h-full rounded-full bg-white dark:bg-slate-900 flex items-center justify-center text-slate-900 dark:text-white text-[11px] font-black border-2 border-white dark:border-slate-900">
                                    {{ $abbr }}
                                </div>
                                @if($isLive)
                                    <span class="absolute -bottom-1 left-1/2 -translate-x-1/2 px-1.5 py-0.2 bg-rose-600 text-[9px] font-black rounded-md text-white border border-white dark:border-slate-900 shadow-sm">
                                        LIVE
                                    </span>
                                @endif
                            </div>
                            <span class="text-[11px] font-bold truncate max-w-[76px] text-center"
                                  :class="selectedMatch === '{{ $sm['id'] }}' ? 'text-rose-500 dark:text-rose-400 font-extrabold' : 'text-slate-500 dark:text-slate-400'">
                                {{ Str::limit($sName, 11, '') }}
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- ==================== INSTAGRAM-STYLE FEED CONTAINER (CENTERED) ==================== -->
            <div class="max-w-2xl mx-auto space-y-6">
                <!-- Feed Filter & Quick Creator Bar -->
                <div class="bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-white/10 rounded-2xl p-3.5 backdrop-blur-md shadow-sm dark:shadow-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-1 sm:pb-0 scrollbar-none">
                        <button
                            type="button"
                            @click="feedFilter = 'all'"
                            :class="feedFilter === 'all' ? 'bg-gradient-to-r from-rose-600 to-pink-600 text-white font-black shadow-md' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/5'"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0"
                        >
                            Explore All
                        </button>
                        <button
                            type="button"
                            @click="feedFilter = 'meme'"
                            :class="feedFilter === 'meme' ? 'bg-gradient-to-r from-rose-600 to-pink-600 text-white font-black shadow-md' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/5'"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0"
                        >
                            Memes & Pics 😂
                        </button>
                        <button
                            type="button"
                            @click="feedFilter = 'instagram'"
                            :class="feedFilter === 'instagram' ? 'bg-gradient-to-r from-rose-600 to-pink-600 text-white font-black shadow-md' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/5'"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0"
                        >
                            Reels 🎬
                        </button>
                        <button
                            type="button"
                            @click="feedFilter = 'text'"
                            :class="feedFilter === 'text' ? 'bg-gradient-to-r from-rose-600 to-pink-600 text-white font-black shadow-md' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/5'"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer shrink-0"
                        >
                            Fan Takes 💬
                        </button>
                    </div>

                    <button
                        type="button"
                        @click="showCreateModal = true"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-gradient-to-r from-indigo-600 to-purple-600 hover:from-indigo-500 hover:to-purple-500 text-white rounded-xl text-xs font-black shadow-md transition cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path></svg>
                        <span>Share Meme / Post</span>
                    </button>
                </div>

                <!-- Active Match Filter Reset Banner -->
                <div x-show="selectedMatch !== 'all'" class="p-3 bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200 dark:border-indigo-500/30 rounded-2xl flex items-center justify-between text-xs text-indigo-700 dark:text-indigo-200 animate-in fade-in">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                        <span>Filtering feed for selected match story</span>
                    </div>
                    <button type="button" @click="selectedMatch = 'all'" class="font-bold text-indigo-900 dark:text-white hover:underline cursor-pointer">
                        ✕ Clear Filter
                    </button>
                </div>

                <!-- ==================== THE MAIN SOCIAL POSTS STREAM ==================== -->
                @forelse($allPosts as $post)
                    @php
                        $avatarLetters = strtoupper(substr($post->user_name, 0, 1));
                        $isMeme = $post->post_type === 'meme' || !empty($post->media_url);
                        $isReel = $post->post_type === 'instagram' || !empty($post->insta_url);
                        $postSearchText = strtolower($post->content . ' ' . $post->user_name . ' ' . $post->match_name . ' ' . $post->series_name);
                        $canManagePost = auth()->check() && (
                            (int) auth()->id() === (int) $post->user_id ||
                            ($post->user_id === null && strcasecmp((string) auth()->user()->name, (string) $post->user_name) === 0) ||
                            (bool) (auth()->user()->is_admin ?? false)
                        );
                        $profileSlugOrId = null;
                        if ($post->relationLoaded('user') && $post->user) {
                            $profileSlugOrId = $post->user->username ?: $post->user->id;
                        } elseif ($post->user_id) {
                            $profileSlugOrId = $post->user_id;
                        } elseif (!empty($post->user_name) && $post->user_name !== 'Cricket Fan') {
                            $profileSlugOrId = \App\Services\CommunityCreatorService::toUsernameSlug($post->user_name);
                        }
                        $postProfileUrl = $profileSlugOrId ? route('profile.user', $profileSlugOrId) : null;
                    @endphp

                    <article
                        id="post-{{ $post->id }}"
                        x-data="{ editingPost: false, editContent: @js($post->content), editMediaUrl: @js($post->media_url ?? ''), editInstaUrl: @js($post->insta_url ?? ''), editMediaFile: null, savingEdit: false, postDeleted: false }"
                        x-show="!postDeleted && (feedFilter === 'all' || '{{ $post->post_type }}' === feedFilter || (feedFilter === 'meme' && '{{ $isMeme ? '1' : '0' }}' === '1') || (feedFilter === 'instagram' && '{{ $isReel ? '1' : '0' }}' === '1')) && (selectedMatch === 'all' || selectedMatch === '{{ $post->match_id }}')"
                        :class="focusPostId === {{ $post->id }} ? 'ring-2 ring-emerald-500 border-emerald-500/50' : ''"
                        class="insta-card group"
                    >
                        <!-- 1. Post Header: User, Verified Badge, Match Tag, Options -->
                        <div class="p-4 flex items-center justify-between border-b border-slate-100 dark:border-white/5">
                            @if($postProfileUrl)
                            <a href="{{ $postProfileUrl }}" class="flex items-center gap-3 hover:opacity-85 transition group/user">
                            @else
                            <div class="flex items-center gap-3">
                            @endif
                                <!-- Profile Story Ring -->
                                <div class="w-10 h-10 rounded-full p-0.5 story-ring shrink-0">
                                    <div class="w-full h-full rounded-full bg-white dark:bg-slate-900 flex items-center justify-center text-slate-900 dark:text-white font-black text-xs border border-white dark:border-slate-900">
                                        {{ $avatarLetters }}
                                    </div>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <h3 class="font-black text-slate-900 dark:text-white text-xs sm:text-sm truncate leading-none group-hover/user:text-blue-500 transition">
                                            {{ $post->user_name }}
                                        </h3>
                                        <span class="w-3.5 h-3.5 rounded-full bg-blue-500 text-white text-[9px] flex items-center justify-center font-bold shrink-0">✓</span>
                                    </div>
                                    <div class="flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                                        <span class="font-bold text-indigo-600 dark:text-indigo-400 truncate max-w-[200px]" title="{{ $post->match_name }}">
                                            🏏 {{ $post->match_name }}
                                        </span>
                                        <span>•</span>
                                        <span>{{ $post->created_at->diffForHumans() }}</span>
                                    </div>
                                </div>
                            @if($postProfileUrl)
                            </a>
                            @else
                            </div>
                            @endif

                            <!-- Post Options Menu (3 dots) -->
                            <div class="relative" x-data="{ menuOpen: false }" @click.outside="menuOpen = false">
                                <button
                                    type="button"
                                    @click="menuOpen = !menuOpen"
                                    class="p-2 rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/5 transition text-xs font-bold cursor-pointer"
                                    title="Post Options"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"></path></svg>
                                </button>
                                <div x-show="menuOpen" x-transition
                                     class="absolute right-0 mt-1 w-44 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-white/10 shadow-xl py-1 z-30 text-xs font-bold">
                                    @if(str_starts_with((string) $post->match_id, 'article_'))
                                    <a href="{{ route('articles.index') }}"
                                       class="block px-3.5 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5">
                                        📰 Cricket Articles
                                    </a>
                                    @else
                                    <a href="{{ $post->match_id === 'general' ? route('live-scores.index') : route('live-scores.show', $post->match_id) }}"
                                       class="block px-3.5 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5">
                                        🏏 Live Match Center
                                    </a>
                                    @endif
                                    <button type="button"
                                            @click="navigator.clipboard.writeText('{{ route('feed') }}'); menuOpen = false;"
                                            class="w-full text-left px-3.5 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5 cursor-pointer">
                                        🔗 Copy Feed Link
                                    </button>
                                    @if(!empty($post->media_url) && !preg_match('/\.(mp4|mov|webm)(\?|$)/i', (string) $post->media_url))
                                    <a href="{{ route('feed.posts.download-media', $post->id) }}"
                                       download
                                       class="block px-3.5 py-2 text-emerald-600 dark:text-emerald-400 hover:bg-slate-100 dark:hover:bg-white/5">
                                        ⬇️ Save Image
                                    </a>
                                    @endif
                                    @if($postProfileUrl)
                                    <a href="{{ $postProfileUrl }}"
                                       class="block px-3.5 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/5">
                                        👤 View Profile
                                    </a>
                                    @endif
                                    @if($canManagePost)
                                        <div class="my-1 border-t border-slate-200 dark:border-white/10"></div>
                                        <button type="button"
                                                @click="editingPost = true; menuOpen = false;"
                                                class="w-full text-left px-3.5 py-2 text-amber-600 dark:text-amber-400 hover:bg-slate-100 dark:hover:bg-white/5 cursor-pointer">
                                            ✏️ Edit Post
                                        </button>
                                        <button type="button"
                                                @click="if (confirm('Delete this post?')) { fetch('/feed/posts/{{ $post->id }}', { method: 'DELETE', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } }).then(r => { if (r.ok) { postDeleted = true; } else { alert('Delete failed (' + r.status + ')'); } }); } menuOpen = false;"
                                                class="w-full text-left px-3.5 py-2 text-rose-600 dark:text-rose-400 hover:bg-slate-100 dark:hover:bg-white/5 cursor-pointer">
                                            🗑️ Delete Post
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <!-- 2. Post Caption / Text (with inline edit for owner/admin) -->
                        <div x-show="editingPost" class="px-4 py-3 space-y-2.5">
                            <textarea x-model="editContent" rows="4"
                                      class="w-full px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-950 border border-slate-300 dark:border-white/15 text-xs sm:text-sm text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500"></textarea>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <input type="url" x-model="editMediaUrl" placeholder="Photo / Video URL (Optional)"
                                       class="w-full px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-950 border border-slate-300 dark:border-white/15 text-xs text-slate-900 dark:text-white" />
                                <input type="url" x-model="editInstaUrl" placeholder="Instagram Reel / YouTube URL (Optional)"
                                       class="w-full px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-950 border border-slate-300 dark:border-white/15 text-xs text-slate-900 dark:text-white" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-400 mb-1">Or Upload Photo / Video from Device:</label>
                                <input type="file" accept="image/*,video/mp4,video/webm,video/quicktime"
                                       @change="editMediaFile = $event.target.files[0] || null"
                                       class="w-full text-xs text-slate-400 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-amber-500/20 file:text-amber-300 cursor-pointer" />
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button"
                                        :disabled="savingEdit"
                                        @click="savingEdit = true; const fd = new FormData(); fd.append('_method', 'PUT'); fd.append('content', editContent); if (editMediaFile) { fd.append('media_file', editMediaFile); } else if (editMediaUrl) { fd.append('media_url', editMediaUrl); } if (editInstaUrl) { fd.append('insta_url', editInstaUrl); } fetch('/feed/posts/{{ $post->id }}', { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' }, body: fd }).then(async r => { const d = await r.json().catch(() => ({})); savingEdit = false; if (r.ok && d.status === 'success') { editingPost = false; window.location.href = '{{ route('feed') }}?refresh=true'; } else { alert(d.message || ('Save failed (' + r.status + ')')); } }).catch(() => { savingEdit = false; alert('Network error while saving.'); });"
                                        class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black cursor-pointer">
                                    <span x-text="savingEdit ? 'Saving...' : 'Save'"></span>
                                </button>
                                <button type="button" @click="editingPost = false"
                                        class="px-3 py-1.5 rounded-lg bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300 text-xs font-bold cursor-pointer">
                                    Cancel
                                </button>
                            </div>
                        </div>
                        @if(!empty($post->content))
                            <div x-show="!editingPost" class="px-4 py-3 text-xs sm:text-sm text-slate-800 dark:text-slate-200 leading-relaxed font-normal whitespace-pre-line">{!! preg_replace('#(https?://[^\s<]+)#i', '<a href="$1" target="_blank" rel="noopener noreferrer" class="text-amber-500 hover:underline font-semibold break-all">$1</a>', e($post->content)) !!}</div>
                        @endif

                        <!-- 3. Post Media: Big Photo / Meme / Video OR Embedded Short/Video Player -->
                        @php
                            $brokenIgMarkers = ['C8q1Xy-p-oM', 'C72xP8gIaK4', 'C6yN12kL8pq', 'C8rP5kLgT8a', 'C79mKl0P9xQ', 'C5sW8eFv0vY'];
                            $rawReelUrl = (string) ($post->insta_url ?? '');
                            $isDeadPlaceholderReel = false;
                            foreach ($brokenIgMarkers as $marker) {
                                if ($rawReelUrl !== '' && str_contains($rawReelUrl, $marker)) {
                                    $isDeadPlaceholderReel = true;
                                    break;
                                }
                            }
                            $effectiveInstaUrl = $isDeadPlaceholderReel ? null : ($post->insta_url ?: null);
                            $fallbackPool = \App\Http\Controllers\Api\MatchPostController::curatedCricketImagePool();
                            $fallbackImage = $fallbackPool[((int) $post->id) % count($fallbackPool)];
                            $resolvedPostMedia = $post->media_url ?: ($effectiveInstaUrl ? $fallbackImage : null);
                        @endphp
                        @if($resolvedPostMedia && empty($effectiveInstaUrl))
                            @php
                                $isVideoMedia = $post->post_type === 'video' || preg_match('/\.(mp4|mov|webm)(\?|$)/i', (string) $resolvedPostMedia);
                            @endphp
                            <div
                                class="bg-black/90 relative overflow-hidden flex items-center justify-center"
                                @dblclick="likePost({{ $post->id }})"
                            >
                                @if($isVideoMedia)
                                    <video src="{{ $resolvedPostMedia }}" controls playsinline class="w-full max-h-[500px] bg-black"></video>
                                @else
                                    <img
                                        src="{{ $resolvedPostMedia }}"
                                        alt="Cricket Post Media"
                                        class="w-full max-h-[500px] object-cover"
                                        loading="lazy"
                                        onerror="this.onerror=null; this.src='{{ $fallbackImage }}';"
                                    />
                                @endif
                                @if($post->post_type === 'meme')
                                    <div class="absolute top-3 left-3 px-2.5 py-1 bg-black/75 backdrop-blur-md rounded-lg text-[10px] font-bold text-amber-300 border border-amber-300/30">
                                        😂 Match Meme
                                    </div>
                                @elseif($post->post_type === 'instagram' || $post->post_type === 'highlight')
                                    <div class="absolute top-3 left-3 px-2.5 py-1 bg-black/75 backdrop-blur-md rounded-lg text-[10px] font-bold text-rose-300 border border-rose-400/30">
                                        🎬 Match Moment
                                    </div>
                                @endif
                                @if(!$isVideoMedia)
                                    <a href="{{ route('feed.posts.download-media', $post->id) }}"
                                       download
                                       @click.stop
                                       title="Download & Save Image"
                                       class="absolute top-3 right-3 px-2.5 py-1 bg-black/75 hover:bg-emerald-600 backdrop-blur-md rounded-lg text-[11px] font-bold text-white border border-white/20 transition flex items-center gap-1 shadow-lg">
                                        <span>⬇️</span>
                                        <span>Save</span>
                                    </a>
                                @endif
                            </div>
                        @elseif(!empty($effectiveInstaUrl))
                            @php
                                $embedVideoUrl = null;
                                $rawInsta = (string) $effectiveInstaUrl;
                                if (preg_match('/(?:youtube\.com\/(?:shorts\/|watch\?v=|embed\/|live\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/', $rawInsta, $ytm)) {
                                    $embedVideoUrl = 'https://www.youtube.com/embed/' . $ytm[1] . '?autoplay=1&playsinline=1&rel=0';
                                }
                            @endphp
                            <!-- Inline Reel / Short Player Card -->
                            <div x-data="{ playingInline: false }" class="p-4 bg-gradient-to-br from-pink-100/30 via-purple-100/30 to-slate-100 dark:from-pink-950/20 dark:via-purple-950/20 dark:to-slate-900 border-y border-slate-100 dark:border-white/5">
                                @if($embedVideoUrl)
                                    <template x-if="playingInline">
                                        <div class="rounded-2xl overflow-hidden aspect-[9/14] sm:aspect-video max-h-[540px] mx-auto bg-black shadow-xl relative">
                                            <iframe src="{{ $embedVideoUrl }}"
                                                    class="w-full h-full border-0"
                                                    allow="autoplay; encrypted-media; picture-in-picture; fullscreen"
                                                    allowfullscreen></iframe>
                                        </div>
                                    </template>
                                    <template x-if="!playingInline">
                                        <div @click="playingInline = true"
                                             class="block rounded-2xl overflow-hidden aspect-[9/10] sm:aspect-video bg-black/90 relative group/reel shadow-xl cursor-pointer">
                                            <img
                                                src="{{ $resolvedPostMedia ?: $fallbackImage }}"
                                                alt="Cricket Reel Cover"
                                                class="w-full h-full object-cover opacity-85 group-hover/reel:scale-105 transition duration-300"
                                            />
                                            <div class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/30 to-transparent flex flex-col justify-between p-4">
                                                <div class="flex items-center justify-between">
                                                    <span class="px-2.5 py-1 bg-black/70 backdrop-blur-md rounded-xl text-xs font-bold text-white flex items-center gap-1.5 border border-white/20">
                                                        <span class="w-2 h-2 rounded-full bg-rose-500 animate-ping"></span>
                                                        Watch Reel Here 🎬
                                                    </span>
                                                    <a href="{{ $effectiveInstaUrl }}" target="_blank" rel="noopener noreferrer" @click.stop
                                                       class="px-2.5 py-1 bg-white/20 backdrop-blur-md rounded-xl text-xs font-bold text-white hover:bg-rose-600 transition">
                                                        External ↗
                                                    </a>
                                                </div>

                                                <div class="self-center">
                                                    <div class="w-14 h-14 rounded-full bg-white/95 text-rose-600 shadow-2xl flex items-center justify-center group-hover/reel:scale-110 transition duration-200">
                                                        <svg class="w-6 h-6 fill-rose-600 ml-0.5" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                                    </div>
                                                </div>

                                                <div class="flex items-center justify-between text-xs text-white/90">
                                                    <span class="font-bold flex items-center gap-1">
                                                        <span>♫</span> Play Inside CricApp
                                                    </span>
                                                    <span class="text-pink-300 font-bold">
                                                        Tap to Play ▶
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                @else
                                    <a
                                        href="{{ $effectiveInstaUrl }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="block rounded-2xl overflow-hidden aspect-[9/10] sm:aspect-video bg-black/90 relative group/reel shadow-xl"
                                    >
                                        <img
                                            src="{{ $resolvedPostMedia ?: $fallbackImage }}"
                                            alt="Instagram Reel Cover"
                                            class="w-full h-full object-cover opacity-85 group-hover/reel:scale-105 transition duration-300"
                                        />
                                        <div class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/30 to-transparent flex flex-col justify-between p-4">
                                            <div class="flex items-center justify-between">
                                                <span class="px-2.5 py-1 bg-black/70 backdrop-blur-md rounded-xl text-xs font-bold text-white flex items-center gap-1.5 border border-white/20">
                                                    <span class="w-2 h-2 rounded-full bg-rose-500 animate-ping"></span>
                                                    Instagram Reel 🎬
                                                </span>
                                                <span class="px-2.5 py-1 bg-white/20 backdrop-blur-md rounded-xl text-xs font-bold text-white group-hover/reel:bg-rose-600 transition">
                                                    Watch on IG ↗
                                                </span>
                                            </div>

                                            <div class="self-center">
                                                <div class="w-14 h-14 rounded-full bg-white/95 text-rose-600 shadow-2xl flex items-center justify-center group-hover/reel:scale-110 transition duration-200">
                                                    <svg class="w-6 h-6 fill-rose-600 ml-0.5" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                                </div>
                                            </div>

                                            <div class="flex items-center justify-between text-xs text-white/90">
                                                <span class="font-bold flex items-center gap-1">
                                                    <span>♫</span> Original Audio • Trending
                                                </span>
                                                <span class="text-pink-300 font-bold group-hover/reel:underline">
                                                    Tap to Open Reel ↗
                                                </span>
                                            </div>
                                        </div>
                                    </a>
                                @endif
                            </div>
                        @endif

                        <!-- 4. Instagram Action Bar: Heart, Comment, Share, Bookmark -->
                        <div class="p-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-4">
                                    <!-- LIKE BUTTON (Heart) -->
                                    <button
                                        type="button"
                                        @click="likePost({{ $post->id }})"
                                        class="flex items-center gap-1.5 text-slate-500 dark:text-slate-300 hover:text-rose-500 dark:hover:text-rose-500 transition cursor-pointer group/like focus:outline-none"
                                        :class="likedPosts.includes({{ $post->id }}) ? 'text-rose-500 font-bold' : ''"
                                    >
                                        <svg
                                            class="w-6 h-6 transition-transform group-hover/like:scale-125"
                                            :class="likedPosts.includes({{ $post->id }}) ? 'fill-rose-500 text-rose-500 heart-pop' : 'fill-none stroke-current'"
                                            stroke-width="2"
                                            viewBox="0 0 24 24"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"></path>
                                        </svg>
                                        <span id="like-count-{{ $post->id }}" class="text-xs font-black">{{ $post->likes_count }}</span>
                                    </button>

                                    <!-- COMMENT BUTTON (Speech Bubble) -->
                                    <button
                                        type="button"
                                        @click="toggleComments({{ $post->id }})"
                                        class="flex items-center gap-1.5 text-slate-500 dark:text-slate-300 hover:text-indigo-500 dark:hover:text-indigo-400 transition cursor-pointer group/cmt focus:outline-none"
                                        :class="openComments[{{ $post->id }}] ? 'text-indigo-600 dark:text-indigo-400 font-bold' : ''"
                                    >
                                        <svg class="w-6 h-6 transition-transform group-hover/cmt:scale-125 fill-none stroke-current" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path>
                                        </svg>
                                        <span id="comment-count-{{ $post->id }}" class="text-xs font-black">{{ $post->comments_count ?? $post->comments->count() }}</span>
                                    </button>

                                    <!-- SHARE BUTTON (Paper Plane) -->
                                    <button
                                        type="button"
                                        @click="sharePost({{ $post->id }}, '{{ addslashes($post->match_name) }}')"
                                        class="text-slate-500 dark:text-slate-300 hover:text-emerald-500 dark:hover:text-emerald-400 transition cursor-pointer group/share focus:outline-none"
                                        title="Share this post"
                                    >
                                        <svg class="w-6 h-6 transition-transform group-hover/share:scale-125 fill-none stroke-current" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path>
                                        </svg>
                                    </button>

                                    @if(!empty($post->media_url) && !preg_match('/\.(mp4|mov|webm)(\?|$)/i', (string) $post->media_url))
                                    <a
                                        href="{{ route('feed.posts.download-media', $post->id) }}"
                                        download
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-500/15 dark:bg-white/5 dark:hover:bg-emerald-500/20 text-slate-600 hover:text-emerald-600 dark:text-slate-300 dark:hover:text-emerald-400 text-[11px] font-bold transition"
                                        title="Save image to device"
                                    >
                                        <svg class="w-4 h-4 fill-none stroke-current" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                        </svg>
                                        <span>Save</span>
                                    </a>
                                    @endif
                                </div>

                                <!-- BOOKMARK BUTTON -->
                                <button
                                    type="button"
                                    @click="toggleSave({{ $post->id }})"
                                    class="text-slate-400 hover:text-amber-500 dark:hover:text-amber-400 transition cursor-pointer focus:outline-none"
                                    :class="savedPosts.includes({{ $post->id }}) ? 'text-amber-500 dark:text-amber-400' : ''"
                                >
                                    <svg class="w-6 h-6" :class="savedPosts.includes({{ $post->id }}) ? 'fill-amber-500 dark:fill-amber-400 text-amber-500 dark:text-amber-400' : 'fill-none stroke-current'" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"></path>
                                    </svg>
                                </button>
                            </div>

                            <!-- Liked By Summary -->
                            <div class="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                                Liked by <span class="text-slate-900 dark:text-white font-black" id="like-summary-{{ $post->id }}">{{ $post->likes_count }}</span> cricket fans
                            </div>

                            <!-- ==================== 5. COMMENTS SECTION (INSTAGRAM STYLE) ==================== -->
                            <!-- Toggle Comments trigger text -->
                            <div class="pt-1">
                                <button
                                    type="button"
                                    @click="toggleComments({{ $post->id }})"
                                    class="text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition cursor-pointer"
                                >
                                    <span x-show="!openComments[{{ $post->id }}]">
                                        View all {{ $post->comments_count ?? $post->comments->count() }} comments...
                                    </span>
                                    <span x-show="openComments[{{ $post->id }}]">
                                        Hide comments ▲
                                    </span>
                                </button>
                            </div>

                            <!-- Comments Drawer & Add Comment Form -->
                            <div
                                x-show="openComments[{{ $post->id }}]"
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 -translate-y-2"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                class="space-y-3 pt-2"
                            >
                                <!-- Existing Comments List -->
                                <div id="comments-list-{{ $post->id }}" class="space-y-2 max-h-56 overflow-y-auto pr-1">
                                    @forelse($post->comments as $comment)
                                        @php
                                            $commentProfileUrl = $comment->user_id
                                                ? route('profile.user', $comment->user_id)
                                                : (($comment->user_name && $comment->user_name !== 'Cricket Fan')
                                                    ? route('profile.user', rawurlencode($comment->user_name))
                                                    : null);
                                        @endphp
                                        <div class="flex items-start gap-2.5 p-2 rounded-xl {{ $comment->is_pinned ? 'bg-amber-500/10 border border-amber-500/30' : 'bg-slate-50 dark:bg-white/5 border border-slate-200/60 dark:border-white/5' }} text-xs">
                                            @if($commentProfileUrl)
                                            <a href="{{ $commentProfileUrl }}" class="w-7 h-7 rounded-lg bg-indigo-600 text-white font-black text-[10px] flex items-center justify-center shrink-0 hover:opacity-85 transition">
                                                {{ strtoupper(substr($comment->user_name, 0, 1)) }}
                                            </a>
                                            @else
                                            <div class="w-7 h-7 rounded-lg bg-indigo-600 text-white font-black text-[10px] flex items-center justify-center shrink-0">
                                                {{ strtoupper(substr($comment->user_name, 0, 1)) }}
                                            </div>
                                            @endif
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center justify-between gap-2">
                                                    <div class="flex items-center gap-1.5 min-w-0">
                                                        @if($commentProfileUrl)
                                                        <a href="{{ $commentProfileUrl }}" class="font-bold text-slate-900 dark:text-white hover:text-indigo-500 dark:hover:text-indigo-400 text-[11px] truncate transition">{{ $comment->user_name }}</a>
                                                        @else
                                                        <span class="font-bold text-slate-900 dark:text-white text-[11px] truncate">{{ $comment->user_name }}</span>
                                                        @endif
                                                        @if($comment->is_pinned)
                                                        <span class="px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-600 dark:text-amber-300 text-[9px] font-black uppercase tracking-wider shrink-0">📌 Pinned</span>
                                                        @endif
                                                    </div>
                                                    <div class="flex items-center gap-2 shrink-0">
                                                        <button type="button"
                                                                @click="likeComment({{ $comment->id }})"
                                                                :class="likedComments.includes({{ $comment->id }}) ? 'text-rose-500' : 'text-slate-500 dark:text-slate-400 hover:text-rose-500'"
                                                                class="text-[10px] font-bold flex items-center gap-0.5 cursor-pointer transition"
                                                                title="Like Comment">
                                                            <span x-text="likedComments.includes({{ $comment->id }}) ? '❤️' : '🤍'"></span>
                                                            <span id="comment-like-count-{{ $comment->id }}">{{ (int) ($comment->likes_count ?? 0) }}</span>
                                                        </button>
                                                        <button type="button"
                                                                @click="replyToComment({{ $post->id }}, @js($comment->user_name))"
                                                                class="text-[10px] font-bold text-indigo-500 hover:text-indigo-400 cursor-pointer">
                                                            Reply
                                                        </button>
                                                        @if($canManagePost)
                                                        <button type="button"
                                                                @click="pinComment({{ $comment->id }})"
                                                                class="text-[10px] font-bold {{ $comment->is_pinned ? 'text-amber-500 hover:text-amber-400' : 'text-slate-400 hover:text-amber-400' }} cursor-pointer"
                                                                title="{{ $comment->is_pinned ? 'Unpin Comment' : 'Pin Comment' }}">
                                                            {{ $comment->is_pinned ? 'Unpin' : '📌 Pin' }}
                                                        </button>
                                                        @endif
                                                        <span class="text-[10px] text-slate-500 dark:text-slate-400">{{ $comment->created_at->diffForHumans() }}</span>
                                                    </div>
                                                </div>
                                                <p class="text-slate-700 dark:text-slate-200 mt-0.5 text-xs leading-relaxed">{{ $comment->comment }}</p>
                                            </div>
                                        </div>
                                    @empty
                                        <p class="text-center text-xs text-slate-500 dark:text-slate-400 py-2">No comments yet. Be the first to share your take!</p>
                                    @endforelse
                                </div>

                                <!-- Add Comment Input Box (Instagram style) -->
                                <form @submit.prevent="submitComment({{ $post->id }})" class="flex items-center gap-2 pt-2 border-t border-slate-200 dark:border-white/10">
                                    <div class="w-7 h-7 rounded-full bg-slate-200 dark:bg-slate-800 text-slate-800 dark:text-white font-bold text-[10px] flex items-center justify-center shrink-0 border border-slate-300 dark:border-white/10">
                                        {{ strtoupper(substr(Auth::user()->name ?? 'C', 0, 1)) }}
                                    </div>
                                    <input
                                        id="comment-input-{{ $post->id }}"
                                        type="text"
                                        placeholder="Add a comment on this match..."
                                        x-model="newCommentText[{{ $post->id }}]"
                                        class="flex-1 bg-slate-50 dark:bg-slate-800/80 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                        required
                                    />
                                    <button
                                        type="submit"
                                        :disabled="submittingComment[{{ $post->id }}] || !(newCommentText[{{ $post->id }}] || '').trim()"
                                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-black shadow-xs transition disabled:opacity-40 cursor-pointer"
                                    >
                                        <span x-text="submittingComment[{{ $post->id }}] ? '...' : 'Post'"></span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </article>

                    @if($loop->iteration % 3 === 0)
                        @include('articles.partials.ad-unit', [
                            'slot' => config('services.adsense.banner_slot'),
                            'placement' => 'feed-infeed',
                            'isFluid' => false,
                        ])
                    @endif
                @empty
                    <div class="bg-white dark:bg-slate-900/80 border border-slate-200 dark:border-white/10 rounded-2xl p-12 text-center text-slate-500 dark:text-slate-400 space-y-3 shadow-sm dark:shadow-xl">
                        <div class="w-16 h-16 rounded-full bg-slate-100 dark:bg-white/5 flex items-center justify-center text-3xl mx-auto">
                            🏏
                        </div>
                        <h4 class="text-base font-bold text-slate-900 dark:text-white">No cricket posts in this category yet</h4>
                        <p class="text-xs text-slate-500 dark:text-slate-400 max-w-sm mx-auto">Tap the button below to be the first to drop a match meme or thought!</p>
                        <button
                            type="button"
                            @click="showCreateModal = true"
                            class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer"
                        >
                            Post Meme / Update
                        </button>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- ==================== MODAL: CREATE POST / MEME ==================== -->
        <div
            x-show="showCreateModal"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50 overflow-y-auto bg-black/80 backdrop-blur-sm flex items-center justify-center p-4"
            style="display: none;"
        >
            <div
                @click.away="showCreateModal = false"
                class="bg-white dark:bg-[#111827] border border-slate-200 dark:border-white/10 rounded-3xl max-w-lg w-full overflow-hidden text-slate-900 dark:text-white shadow-2xl relative"
            >
                <div class="h-1.5 w-full bg-gradient-to-r from-amber-500 via-rose-500 to-indigo-500"></div>
                <div class="p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-white/10">
                    <div class="flex items-center gap-3">
                        <span class="w-10 h-10 rounded-2xl bg-gradient-to-tr from-amber-500 via-rose-500 to-purple-600 flex items-center justify-center text-white text-lg shadow-md">
                            🏏
                        </span>
                        <div>
                            <h3 class="font-black text-base text-slate-900 dark:text-white">Create Cricket Feed Post</h3>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Share match thoughts, photos, videos, or Reels</p>
                        </div>
                    </div>
                    <button type="button" @click="showCreateModal = false" class="w-8 h-8 rounded-xl bg-slate-100 dark:bg-white/5 text-slate-400 hover:text-slate-700 dark:hover:text-white flex items-center justify-center text-sm font-bold cursor-pointer">
                        ✕
                    </button>
                </div>

                <form @submit.prevent="submitNewPost" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <!-- Select Match -->
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Match / Topic</label>
                            <select
                                x-model="newMatchId"
                                class="w-full bg-slate-50 dark:bg-slate-800/90 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-amber-500 cursor-pointer"
                                required
                            >
                                @if(empty($cricbuzzMatches) || count($cricbuzzMatches) === 0)
                                    <option value="general">🏏 General Cricket / IPL</option>
                                @else
                                    @foreach($cricbuzzMatches as $cm)
                                        <option value="{{ $cm['id'] }}">
                                            {{ $cm['name'] }} ({{ $cm['series'] ?? 'Cricbuzz' }})
                                        </option>
                                    @endforeach
                                    <option value="general">🏏 General Cricket / IPL</option>
                                @endif
                            </select>
                        </div>

                        <!-- Author Name -->
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Your Name / Handle</label>
                            <input
                                type="text"
                                placeholder="e.g. Cricket Fanatic"
                                x-model="newPostName"
                                class="w-full bg-slate-50 dark:bg-slate-800/90 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2.5 text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-amber-500"
                            />
                        </div>
                    </div>

                    <!-- Caption -->
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Caption & Thoughts</label>
                            <span class="text-[10px] font-mono text-slate-400" x-text="(newPostContent || '').length + '/1000'"></span>
                        </div>
                        <textarea
                            rows="3"
                            maxlength="1000"
                            placeholder="What's happening in this match? Share your take, meme, or highlight..."
                            x-model="newPostContent"
                            class="w-full bg-slate-50 dark:bg-slate-800/90 border border-slate-200 dark:border-white/10 rounded-2xl px-3.5 py-2.5 text-xs sm:text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-amber-500 resize-none"
                            required
                        ></textarea>
                    </div>

                    <!-- Photo / Video Upload Dropzone -->
                    <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-900/80 border border-dashed border-slate-300 dark:border-white/15 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <label class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">📸 Photo or 🎬 Video (Max 30MB)</label>
                            <span class="text-[10px] text-emerald-500 font-bold">JPG, PNG, MP4, WebM</span>
                        </div>
                        <input
                            type="file"
                            accept="image/*,video/mp4,video/webm,video/quicktime"
                            x-ref="fileInput"
                            @change="handleFileChange"
                            class="hidden"
                            id="feed-photo-upload"
                        />

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="$refs.fileInput.click()"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-500 hover:to-blue-500 text-white rounded-xl text-xs font-black transition cursor-pointer shrink-0 shadow-sm"
                            >
                                <span>📁 Choose Photo / Video</span>
                            </button>
                            <span class="text-[11px] text-slate-400 font-bold">or</span>
                            <input
                                type="url"
                                placeholder="Paste image / video URL..."
                                x-model="newPostMedia"
                                :disabled="!!selectedFile"
                                class="flex-1 bg-white dark:bg-slate-950 border border-slate-200 dark:border-white/10 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-amber-500 disabled:opacity-50"
                            />
                        </div>

                        <!-- Preview Box (Image or Video) -->
                        <template x-if="previewUrl">
                            <div class="p-2.5 bg-white dark:bg-slate-950 border border-indigo-500/40 rounded-xl flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <template x-if="isVideoSelected">
                                        <video :src="previewUrl" class="w-16 h-16 rounded-lg object-cover bg-black shrink-0" muted playsinline></video>
                                    </template>
                                    <template x-if="!isVideoSelected">
                                        <img :src="previewUrl" class="w-14 h-14 rounded-lg object-cover border border-slate-200 dark:border-white/10 shrink-0" />
                                    </template>
                                    <div class="text-[11px] min-w-0">
                                        <p class="font-bold text-slate-900 dark:text-white truncate" x-text="selectedFile?.name"></p>
                                        <p class="text-slate-500 dark:text-slate-400" x-text="((selectedFile?.size || 0) / (1024 * 1024) >= 1 ? ((selectedFile?.size / (1024 * 1024)).toFixed(2) + ' MB') : ((selectedFile?.size / 1024).toFixed(1) + ' KB'))"></p>
                                    </div>
                                </div>
                                <button type="button" @click="removeFile" class="px-2 py-1 rounded-lg bg-rose-500/15 text-rose-500 hover:bg-rose-500/25 text-xs font-bold cursor-pointer">✕</button>
                            </div>
                        </template>
                    </div>

                    <!-- YouTube Short / Instagram Reel Link (Optional) -->
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">YouTube Short / Instagram Reel Link (Plays Inline)</label>
                        <input
                            type="url"
                            placeholder="https://youtube.com/shorts/... or https://instagram.com/reel/..."
                            x-model="newPostInsta"
                            class="w-full bg-slate-50 dark:bg-slate-800/90 border border-slate-200 dark:border-white/10 rounded-xl px-3.5 py-2 text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-pink-500"
                        />
                    </div>

                    <template x-if="postError">
                        <div class="p-2.5 rounded-xl bg-rose-500/15 border border-rose-500/30 text-rose-400 text-xs font-bold" x-text="postError"></div>
                    </template>

                    <!-- Submit Button -->
                    <div class="pt-3 border-t border-slate-200 dark:border-white/10 flex justify-end gap-2">
                        <button
                            type="button"
                            @click="showCreateModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white cursor-pointer transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="isPosting || !newPostContent.trim()"
                            class="px-6 py-2.5 bg-gradient-to-r from-amber-500 via-rose-500 to-pink-600 hover:from-amber-400 hover:to-pink-500 text-white rounded-xl text-xs font-black uppercase tracking-wider shadow-lg shadow-rose-500/25 transition disabled:opacity-50 cursor-pointer"
                        >
                            <span x-text="isPosting ? 'Uploading & Publishing...' : '🚀 Share Post'"></span>
                        </button>
                    </div>
                </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
