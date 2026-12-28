@extends('layouts.app')

@section('title', 'Post Studio: ' . $article->title . ' | CricApp.in')

@section('header')
    <div class="flex items-center gap-3">
        <a href="{{ route('articles.show', $article->slug) }}"
           class="p-2 rounded-xl bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/20 transition">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" />
            </svg>
        </a>
        <div class="min-w-0">
            <div class="text-xs font-bold text-amber-500 uppercase tracking-wider">1-Click Social Post Studio</div>
            <h2 class="font-black text-lg text-slate-900 dark:text-white truncate">{{ $article->title }}</h2>
        </div>
    </div>
@endsection

@section('content')
<div class="py-6 sm:py-8 bg-slate-50 dark:bg-[#080d1a] min-h-screen text-slate-900 dark:text-slate-100"
     x-data="{
        caption: @js($autoCaption),
        defaultCaption: @js($autoCaption),
        imageUrl: @js($article->cover_image_url),
        previewUrl: @js($article->cover_image_url),
        imageFile: null,
        postInstagram: {{ $igConnected ? 'true' : 'false' }},
        postFacebook: {{ $fbConnected ? 'true' : 'false' }},
        publishing: false,
        statusMsg: '',
        statusOk: false,
        results: null,
        onFileSelected(event) {
            const file = event.target.files[0];
            if (!file) return;
            this.imageFile = file;
            this.previewUrl = URL.createObjectURL(file);
        },
        resetCaption() {
            this.caption = this.defaultCaption;
        },
        async publishPost() {
            if (!this.postInstagram && !this.postFacebook) {
                this.statusOk = false;
                this.statusMsg = 'Select at least Instagram or Facebook.';
                return;
            }
            this.publishing = true;
            this.statusMsg = '';
            this.results = null;
            try {
                const formData = new FormData();
                formData.append('caption', this.caption);
                formData.append('post_instagram', this.postInstagram ? '1' : '0');
                formData.append('post_facebook', this.postFacebook ? '1' : '0');
                if (this.imageFile) {
                    formData.append('image_file', this.imageFile);
                } else if (this.imageUrl) {
                    formData.append('image_url', this.imageUrl);
                }
                const res = await fetch('{{ route('articles.post.publish', $article) }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json'
                    },
                    body: formData
                });
                const data = await res.json();
                this.statusOk = !!data.ok;
                this.results = data.results || null;
                this.statusMsg = data.ok ? 'Post published!' : (data.message || 'Failed to publish post.');
            } catch (e) {
                this.statusOk = false;
                this.statusMsg = e.message || 'Network error';
            } finally {
                this.publishing = false;
            }
        }
     }">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Left: Image Preview -->
        <div class="p-5 rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 shadow-sm space-y-4">
            <h3 class="font-black text-sm uppercase tracking-wider text-slate-700 dark:text-slate-300">📸 Post Image Preview</h3>
            <div class="aspect-square rounded-2xl overflow-hidden bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-white/10">
                <img :src="previewUrl || imageUrl" alt="Post preview" class="w-full h-full object-cover" />
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Upload Photo from Device</label>
                <input type="file" accept="image/*" @change="onFileSelected($event)"
                       class="w-full text-xs text-slate-500 dark:text-slate-400 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-pink-500/15 dark:file:bg-pink-500/20 file:text-pink-700 dark:file:text-pink-300 hover:file:bg-pink-500/25 dark:hover:file:bg-pink-500/30 cursor-pointer" />
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">Or Image URL (Auto-filled from article)</label>
                <input type="url" x-model="imageUrl" @input="imageFile = null; previewUrl = imageUrl"
                       class="w-full px-3 py-2 rounded-xl bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-white/10 text-xs font-mono" />
            </div>
        </div>

        <!-- Right: Caption & Publish -->
        <div class="p-5 rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="font-black text-sm uppercase tracking-wider text-slate-700 dark:text-slate-300">✍️ Caption & Hashtags</h3>
                <button type="button" @click="resetCaption()"
                        class="px-2.5 py-1 rounded-lg bg-amber-500/15 hover:bg-amber-500/25 text-amber-500 text-xs font-bold transition cursor-pointer">
                    🔄 Auto-Generate
                </button>
            </div>

            <textarea x-model="caption" rows="10"
                      class="w-full px-3.5 py-2.5 rounded-2xl bg-slate-100 dark:bg-slate-950 border border-slate-200 dark:border-white/10 text-xs sm:text-sm leading-relaxed focus:outline-none focus:ring-2 focus:ring-amber-500"></textarea>

            <div class="flex flex-wrap items-center gap-4 pt-1">
                <label class="inline-flex items-center gap-2 text-xs font-bold cursor-pointer">
                    <input type="checkbox" x-model="postInstagram" class="rounded text-pink-500 focus:ring-pink-500" />
                    <span>Instagram Feed</span>
                    @if(!$igConnected)
                        <span class="text-[10px] text-rose-400">(Not connected)</span>
                    @endif
                </label>

                <label class="inline-flex items-center gap-2 text-xs font-bold cursor-pointer">
                    <input type="checkbox" x-model="postFacebook" class="rounded text-blue-500 focus:ring-blue-500" />
                    <span>Facebook Page</span>
                    @if(!$fbConnected)
                        <span class="text-[10px] text-amber-400">(Set FACEBOOK_PAGE_ID)</span>
                    @endif
                </label>
            </div>

            <button type="button" @click="publishPost()" :disabled="publishing"
                    class="w-full py-3 rounded-2xl bg-gradient-to-r from-pink-500 via-rose-500 to-amber-500 hover:from-pink-400 hover:to-amber-400 disabled:opacity-50 text-white font-black text-sm uppercase tracking-wider shadow-lg transition cursor-pointer">
                <span x-text="publishing ? 'Publishing...' : '🚀 1-Click Publish Post'"></span>
            </button>

            <template x-if="statusMsg">
                <div class="p-3 rounded-xl text-xs font-bold border"
                     :class="statusOk ? 'bg-emerald-500/15 border-emerald-500/30 text-emerald-400' : 'bg-rose-500/15 border-rose-500/30 text-rose-400'">
                    <div x-text="statusMsg"></div>
                    <template x-if="results && results.instagram">
                        <div class="mt-1" x-text="'Instagram: ' + results.instagram.message"></div>
                    </template>
                    <template x-if="results && results.facebook">
                        <div class="mt-1" x-text="'Facebook: ' + results.facebook.message"></div>
                    </template>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection
