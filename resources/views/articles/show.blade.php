@extends('layouts.app')

@php
    $articleDesc = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($article->excerpt ?: $article->content))), 158);
    $articleUrl = route('articles.show', $article->slug);
    $safeAtomDate = static function ($value): ?string {
        if (!$value) {
            return null;
        }
        try {
            return ($value instanceof \Carbon\CarbonInterface ? $value : \Illuminate\Support\Carbon::parse($value))->toAtomString();
        } catch (\Throwable $e) {
            return null;
        }
    };
    $publishedAtom = $safeAtomDate($article->published_at ?? $article->created_at);
    $modifiedAtom = $safeAtomDate($article->updated_at ?? $article->published_at ?? $article->created_at);
@endphp

@section('title', mb_strlen($article->title) >= 48 ? $article->title : $article->title . ' | CricApp.in')
@section('meta_description', $articleDesc)
@section('canonical', $articleUrl)
@section('og_type', 'article')
@section('og_image', $article->cover_image_url)

@push('meta')
    @if($publishedAtom)
        <meta property="article:published_time" content="{{ $publishedAtom }}">
    @endif
    @if($modifiedAtom)
        <meta property="article:modified_time" content="{{ $modifiedAtom }}">
    @endif
    <meta property="article:section" content="{{ $article->category }}">
@endpush

@section('schema')
    @php
        $articleNode = array_filter([
            '@type' => 'NewsArticle',
            'headline' => $article->title,
            'description' => $articleDesc,
            'articleSection' => $article->category,
            'image' => [$article->cover_image_url],
            'datePublished' => $publishedAtom,
            'dateModified' => $modifiedAtom,
            'author' => [
                '@type' => 'Person',
                'name' => $article->author_name ?: 'CricApp Editorial Team',
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'CricApp.in',
                'url' => url('/'),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => url('/icons/icon-512x512.png'),
                ],
            ],
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $articleUrl,
            ],
        ]);

        $breadcrumbNode = [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Home',
                    'item' => url('/'),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => 'Cricket Articles',
                    'item' => route('articles.index'),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 3,
                    'name' => $article->category ?: 'News',
                    'item' => route('articles.index', ['category' => $article->category]),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 4,
                    'name' => $article->title,
                    'item' => $articleUrl,
                ],
            ],
        ];
        $faqEntities = [];
        $rawContent = str_replace(["\r\n", "\r"], "\n", (string) $article->content);
        if (preg_match('/^\s*#{2,3}\s+.*?(?:Frequently Asked Questions|FAQ)[^\n]*\n(.*?)(?=\n\s*#{1,2}\s|\z)/ims', $rawContent, $faqMatch)) {
            $faqBlock = trim($faqMatch[1]);
            $faqLines = explode("\n", $faqBlock);
            $pendingQ = null;
            foreach ($faqLines as $fLine) {
                $fTrim = trim($fLine);
                if ($fTrim === '') {
                    continue;
                }
                if (preg_match('/^-\s+\*\*([^*]+\?)\*\*\s*(.+)$/u', $fTrim, $m)) {
                    $faqEntities[] = [
                        '@type' => 'Question',
                        'name' => trim($m[1]),
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => trim(strip_tags(preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $m[2])))],
                    ];
                    $pendingQ = null;
                } elseif (preg_match('/^#{3,4}\s+(.+\?)\s*$/u', $fTrim, $m)) {
                    $pendingQ = trim(str_replace('**', '', $m[1]));
                } elseif ($pendingQ !== null) {
                    $ansText = ltrim($fTrim, '- ');
                    $ansText = trim(strip_tags(preg_replace(['/\[([^\]]+)\]\([^)]+\)/', '/\*\*([^*]+)\*\*/'], ['$1', '$1'], $ansText)));
                    if ($ansText !== '') {
                        $faqEntities[] = [
                            '@type' => 'Question',
                            'name' => $pendingQ,
                            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $ansText],
                        ];
                    }
                    $pendingQ = null;
                }
            }
        }

        $graphNodes = [$articleNode, $breadcrumbNode];
        if (!empty($faqEntities)) {
            $graphNodes[] = [
                '@type' => 'FAQPage',
                'mainEntity' => $faqEntities,
            ];
        }
    @endphp
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => $graphNodes,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@section('header')
    <div class="flex items-center gap-3">
        <a href="{{ route('articles.index') }}"
           class="p-2 rounded-xl bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-slate-200 dark:hover:bg-white/20 transition">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" />
            </svg>
        </a>
        <div class="min-w-0">
            <div class="flex items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400">
                <a href="{{ route('articles.index') }}" class="hover:text-amber-500 dark:hover:text-amber-400 transition">Articles</a>
                <span>›</span>
                <a href="{{ route('articles.index', ['category' => $article->category]) }}" class="text-amber-500 dark:text-amber-400 truncate hover:underline">{{ $article->category }}</a>
            </div>
            <h2 class="font-black text-lg sm:text-xl text-slate-900 dark:text-white truncate mt-0.5">
                {{ $article->title }}
            </h2>
        </div>
    </div>
@endsection

@section('content')
@php
    $formatInline = function (string $raw): string {
        $escaped = e($raw);
        $placeholders = [];

        // Replace Markdown links [text](url) first using placeholders so **bold** never touches URLs
        $escaped = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) use (&$placeholders) {
            $label = $m[1];
            $decodedUrl = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!preg_match('#^(https?://|/)#i', $decodedUrl)) {
                return $m[0];
            }
            $safeUrl = e($decodedUrl);
            $isExternal = preg_match('#^https?://#i', $decodedUrl) && !preg_match('#^https?://(www\.)?cricapp\.in(/|$)#i', $decodedUrl);
            $extra = $isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';
            $key = '%%CRIC_LINK_' . count($placeholders) . '%%';
            $placeholders[$key] = '<a href="' . $safeUrl . '"' . $extra . ' class="text-amber-600 dark:text-amber-400 font-bold underline decoration-amber-500/40 hover:decoration-amber-400 transition">' . $label . '</a>';
            return $key;
        }, $escaped) ?? $escaped;

        $escaped = preg_replace('/\*\*([^*]+)\*\*/', '<strong class="font-bold text-slate-900 dark:text-white">$1</strong>', $escaped) ?? $escaped;

        if (!empty($placeholders)) {
            $escaped = strtr($escaped, $placeholders);
        }

        return $escaped;
    };

    $inArticleAdHtml = trim(view('articles.partials.ad-unit', [
        'slot' => config('services.adsense.article_in_slot'),
        'placement' => 'in-article',
        'isFluid' => config('services.adsense.article_in_is_fluid', false),
    ])->render());

    $bottomAdHtml = trim(view('articles.partials.ad-unit', [
        'slot' => config('services.adsense.article_bottom_slot'),
        'placement' => 'pre-faq',
        'isFluid' => false,
    ])->render());

    $bottomAdInserted = false;

    $renderMarkdown = function($contentStr) use ($formatInline, $inArticleAdHtml, $bottomAdHtml, &$bottomAdInserted) {
        $lines = explode("\n", (string) $contentStr);
        $isFaqHeading = static fn (string $trimmed): bool => (bool) preg_match('/^#{2,3}\s+.*?(?:Frequently Asked Questions|FAQ)/i', $trimmed);
        $isHeading = static fn (string $trimmed): bool => str_starts_with($trimmed, '### ') || str_starts_with($trimmed, '## ') || str_starts_with($trimmed, '# ');
        $isTableRow = static fn (string $trimmed): bool => str_starts_with($trimmed, '|') && str_ends_with($trimmed, '|') && substr_count($trimmed, '|') >= 2;
        $isTableSeparator = static fn (string $trimmed): bool => (bool) preg_match('/^\|(?:\s*:?-{2,}:?\s*\|)+$/', $trimmed);
        $parseTableCells = static function (string $row): array {
            $inner = trim($row);
            $inner = trim($inner, '|');
            return array_map(static fn (string $cell): string => trim($cell), explode('|', $inner));
        };

        $totalNonFaqHeadings = 0;
        $totalParagraphs = 0;
        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '' || $isTableRow($t)) {
                continue;
            }
            if ($isHeading($t)) {
                if (!$isFaqHeading($t)) {
                    $totalNonFaqHeadings++;
                }
            } elseif (!str_starts_with($t, '- ')) {
                $totalParagraphs++;
            }
        }

        // Target heading index for in-article ad: before 3rd heading (between 2nd & 3rd), or before 2nd if only 2 headings exist
        $targetHeadingIndex = $totalNonFaqHeadings >= 3 ? 3 : ($totalNonFaqHeadings === 2 ? 2 : 0);
        $targetParagraphFallback = $targetHeadingIndex === 0 ? max(1, (int) ceil($totalParagraphs / 2)) : 0;

        $html = '';
        $headingCount = 0;
        $paragraphCount = 0;
        $inAdInserted = false;
        $lineCount = count($lines);

        for ($i = 0; $i < $lineCount; $i++) {
            $trimmed = trim($lines[$i]);
            if ($trimmed === '') {
                continue;
            }

            // Render Markdown pipe tables into responsive styled HTML tables
            if ($isTableRow($trimmed)) {
                $tableRows = [];
                while ($i < $lineCount && $isTableRow(trim($lines[$i]))) {
                    $tableRows[] = trim($lines[$i]);
                    $i++;
                }
                $i--; // rewind one since for-loop increments

                if (count($tableRows) >= 2 && $isTableSeparator($tableRows[1])) {
                    $headerCells = $parseTableCells($tableRows[0]);
                    $bodyRows = array_slice($tableRows, 2);

                    $html .= '<div class="my-5 overflow-x-auto rounded-2xl border border-slate-200 dark:border-white/10 shadow-sm">';
                    $html .= '<table class="w-full min-w-[420px] border-collapse text-left text-xs sm:text-sm">';
                    $html .= '<thead class="bg-slate-100 dark:bg-white/5 text-slate-900 dark:text-amber-300 border-b border-slate-200 dark:border-white/10"><tr>';
                    foreach ($headerCells as $cell) {
                        $html .= '<th class="px-4 py-3 font-black uppercase tracking-wider text-[11px] sm:text-xs">' . $formatInline($cell) . '</th>';
                    }
                    $html .= '</tr></thead>';
                    $html .= '<tbody class="divide-y divide-slate-200 dark:divide-white/10 bg-white dark:bg-[#0d1424]">';
                    foreach ($bodyRows as $rowIdx => $bodyRow) {
                        $cells = $parseTableCells($bodyRow);
                        $rowBg = ($rowIdx % 2 === 1) ? ' bg-slate-50/70 dark:bg-white/[0.02]' : '';
                        $html .= '<tr class="hover:bg-amber-50/50 dark:hover:bg-white/[0.04] transition-colors' . $rowBg . '">';
                        foreach ($cells as $colIdx => $cell) {
                            $colClass = $colIdx === 0 ? 'font-bold text-slate-900 dark:text-white whitespace-nowrap' : 'text-slate-700 dark:text-slate-300';
                            $html .= '<td class="px-4 py-3 leading-relaxed ' . $colClass . '">' . $formatInline($cell) . '</td>';
                        }
                        $html .= '</tr>';
                    }
                    $html .= '</tbody></table></div>';
                    continue;
                }

                // Not a valid header+separator table, fall back to plain lines
                foreach ($tableRows as $rawRow) {
                    $paragraphCount++;
                    $html .= '<p class="text-slate-700 dark:text-slate-300 leading-relaxed text-sm sm:text-base">' . nl2br($formatInline($rawRow)) . '</p>';
                }
                continue;
            }

            if ($isHeading($trimmed)) {
                if ($isFaqHeading($trimmed)) {
                    if (!$bottomAdInserted && $bottomAdHtml !== '') {
                        $html .= $bottomAdHtml;
                        $bottomAdInserted = true;
                    }
                } else {
                    $headingCount++;
                    if (!$inAdInserted && $targetHeadingIndex > 0 && $headingCount === $targetHeadingIndex && $inArticleAdHtml !== '') {
                        $html .= $inArticleAdHtml;
                        $inAdInserted = true;
                    }
                }
            }

            if (str_starts_with($trimmed, '### ')) {
                $html .= '<h3 class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white pt-5 pb-1.5 border-b border-slate-200 dark:border-white/10 flex items-center gap-2"><span>🏏</span><span>' . $formatInline(substr($trimmed, 4)) . '</span></h3>';
            } elseif (str_starts_with($trimmed, '## ')) {
                $html .= '<h2 class="text-2xl sm:text-3xl font-black text-amber-500 dark:text-amber-400 pt-6 pb-2">' . $formatInline(substr($trimmed, 3)) . '</h2>';
            } elseif (str_starts_with($trimmed, '# ')) {
                $html .= '<h1 class="text-3xl sm:text-4xl font-black text-slate-900 dark:text-white pt-7 pb-3">' . $formatInline(substr($trimmed, 2)) . '</h1>';
            } elseif (str_starts_with($trimmed, '- ')) {
                $html .= '<li class="ml-5 list-disc text-slate-700 dark:text-slate-300 leading-relaxed">' . $formatInline(substr($trimmed, 2)) . '</li>';
            } else {
                $paragraphCount++;
                $html .= '<p class="text-slate-700 dark:text-slate-300 leading-relaxed text-sm sm:text-base">' . nl2br($formatInline($trimmed)) . '</p>';
                if (!$inAdInserted && $targetParagraphFallback > 0 && $paragraphCount === $targetParagraphFallback && $inArticleAdHtml !== '') {
                    $html .= $inArticleAdHtml;
                    $inAdInserted = true;
                }
            }
        }
        return $html;
    };
@endphp

<div class="py-6 sm:py-8 bg-slate-50 dark:bg-[#080d1a] min-h-screen text-slate-900 dark:text-slate-100 font-sans transition-colors duration-200" 
     x-data="{ copied: false }">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">

        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-500/15 border border-emerald-500/30 text-emerald-600 dark:text-emerald-300 text-xs sm:text-sm font-bold flex items-center gap-2.5 shadow-sm dark:shadow-lg">
                <span class="text-lg">✅</span>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        <!-- ============================================================== -->
        <!-- ARTICLE HEADER CARD -->
        <!-- ============================================================== -->
        <article class="p-5 sm:p-8 rounded-3xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 shadow-sm dark:shadow-2xl space-y-6 transition-colors">
            <!-- Badges Row & Admin Actions -->
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-white/10 pb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-wider border {{ $article->category_color }}">
                        {{ $article->category }}
                    </span>
                    @if($article->is_featured)
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-500/30">
                            ⭐ Featured
                        </span>
                    @endif
                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        ⏱️ {{ $article->estimated_read_time }} min read
                    </span>
                    <span class="text-slate-300 dark:text-slate-600">•</span>
                    <span class="text-xs text-slate-500 dark:text-slate-400">
                        👁️ {{ $article->views_count }} views
                    </span>
                </div>

                <!-- Admin Action Controls -->
                @if($isAdmin)
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('articles.reel', $article) }}" 
                           class="px-3 py-1.5 rounded-xl bg-amber-500/15 hover:bg-amber-500/25 border border-amber-500/30 text-amber-600 dark:text-amber-300 text-xs font-bold transition flex items-center gap-1.5">
                            <span>🎬 Make Reel</span>
                        </a>
                        <a href="{{ route('articles.post', $article) }}" 
                           class="px-3 py-1.5 rounded-xl bg-pink-500/15 hover:bg-pink-500/25 border border-pink-500/30 text-pink-600 dark:text-pink-300 text-xs font-bold transition flex items-center gap-1.5">
                            <span>📸 Make Post</span>
                        </a>
                        <form action="{{ route('articles.generate-feed-posts', $article) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit"
                                    class="px-3 py-1.5 rounded-xl bg-emerald-500/15 hover:bg-emerald-500/25 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 text-xs font-bold transition flex items-center gap-1.5 cursor-pointer">
                                <span>🔥 Generate 5 Feed Posts</span>
                            </button>
                        </form>
                        <a href="{{ route('articles.edit', $article) }}" 
                           class="px-3 py-1.5 rounded-xl bg-blue-500/10 hover:bg-blue-500/20 border border-blue-500/20 text-blue-600 dark:text-blue-300 text-xs font-bold transition flex items-center gap-1.5">
                            <span>✏️ Edit</span>
                        </a>
                        <form action="{{ route('articles.destroy', $article) }}" method="POST" 
                               onsubmit="return confirm('Are you sure you want to delete this article?');" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" 
                                    class="px-3 py-1.5 rounded-xl bg-rose-500/10 hover:bg-rose-500/20 border border-rose-500/20 text-rose-600 dark:text-rose-300 text-xs font-bold transition flex items-center gap-1.5">
                                <span>🗑️ Delete</span>
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            <!-- Title & Excerpt -->
            <div class="space-y-3">
                <h1 class="text-2xl sm:text-4xl font-black text-slate-900 dark:text-white leading-tight">
                    {{ $article->title }}
                </h1>
                
                <p class="text-sm sm:text-base text-slate-600 dark:text-slate-300 leading-relaxed italic border-l-4 border-amber-500 pl-4 py-1">
                    {{ $article->excerpt }}
                </p>
            </div>

            <!-- Author & Date Ribbon -->
            <div class="flex items-center justify-between border-y border-slate-200 dark:border-white/10 py-3.5 flex-wrap gap-3">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-amber-500 to-orange-500 text-slate-950 font-black text-sm flex items-center justify-center shrink-0 shadow-md">
                        {{ strtoupper(substr($article->author_name ?: 'A', 0, 1)) }}
                    </div>
                    <div>
                        <div class="font-bold text-sm text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span>{{ $article->author_name ?: 'LiveCricket Staff' }}</span>
                            <span class="w-3.5 h-3.5 rounded-full bg-blue-500 text-white text-[9px] flex items-center justify-center font-bold">✓</span>
                        </div>
                        <div class="text-xs text-slate-500 dark:text-slate-400">
                            Published on {{ $article->formatted_date }}
                        </div>
                    </div>
                </div>

                <!-- 1-Tap Social Share Bar -->
                @php
                    $shareText = urlencode("🏏 Read: {$article->title}\n\n" . route('articles.show', $article->slug));
                @endphp
                <div class="flex items-center gap-2">
                    <a href="https://api.whatsapp.com/send?text={{ $shareText }}" target="_blank"
                       class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition flex items-center gap-1.5 shadow-sm">
                        <span>💬 WhatsApp</span>
                    </a>
                    <a href="https://twitter.com/intent/tweet?text={{ $shareText }}" target="_blank"
                       class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-white text-xs font-bold transition flex items-center gap-1 shadow-sm">
                        <span>𝕏 Post</span>
                    </a>
                    <button type="button" 
                            @click="navigator.clipboard.writeText('{{ route('articles.show', $article->slug) }}'); copied = true; setTimeout(() => copied = false, 2500)"
                            class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/5 dark:hover:bg-white/10 text-slate-700 dark:text-slate-300 text-xs font-bold transition flex items-center gap-1 border border-slate-200 dark:border-transparent">
                        <span x-text="copied ? '✅ Copied!' : '🔗 Copy'"></span>
                    </button>
                </div>
            </div>

            <!-- Featured Image (16:9) with Fallback onerror -->
            <div class="relative w-full aspect-video rounded-2xl overflow-hidden border border-slate-200 dark:border-white/10 shadow-md dark:shadow-xl bg-slate-100 dark:bg-slate-900">
                <img src="{{ $article->cover_image_url }}" 
                     alt="{{ $article->title }}" 
                     width="1200"
                     height="675"
                     loading="eager"
                     fetchpriority="high"
                     decoding="async"
                     onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80';"
                     class="absolute inset-0 w-full h-full object-cover" />
            </div>

            <!-- Ad Placement 1: Above the fold (below title & featured image) -->
            <!-- Live Scores Funnel Strip (converts article readers into repeat live score users) -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-gradient-to-r from-rose-500/10 via-amber-500/10 to-indigo-500/10 border border-rose-500/25 px-4 py-3">
                <div class="flex items-center gap-2.5 text-xs sm:text-sm font-bold text-slate-900 dark:text-white">
                    <span class="relative flex h-2.5 w-2.5 shrink-0">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-rose-500"></span>
                    </span>
                    <span>Watch Live Cricket Scores, Ball-by-Ball Commentary &amp; Full Scorecards</span>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('live-scores.index') }}"
                       class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-xs transition shadow-sm whitespace-nowrap">
                        Live Scores →
                    </a>
                </div>
            </div>

            @include('articles.partials.ad-unit', [
                'slot' => config('services.adsense.article_top_slot'),
                'placement' => 'above-the-fold',
                'isFluid' => false,
            ])

            <!-- Article Formatted Content (includes In-Article & Pre-FAQ Ad Placements) -->
            <div class="max-w-none text-slate-800 dark:text-slate-200 leading-relaxed space-y-5 pt-2" id="article-content">
                {!! $renderMarkdown($article->content) !!}
            </div>

            <!-- Ad Placement 3 Fallback: End of article (when no FAQ heading is present) -->
            @if(!$bottomAdInserted && $bottomAdHtml !== '')
                {!! $bottomAdHtml !!}
            @endif

            <!-- Clickable SEO Tags Section -->
            @if($article->tags)
                <div class="pt-6 border-t border-slate-200 dark:border-white/10 flex items-center gap-2 flex-wrap text-xs">
                    <span class="text-slate-500 dark:text-slate-400 font-bold">🏷️ Tags:</span>
                    @foreach(explode(',', $article->tags) as $tag)
                        @php $cleanTag = trim($tag); @endphp
                        @if($cleanTag !== '')
                            <a href="{{ route('articles.index', ['q' => $cleanTag]) }}"
                               class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-amber-500/15 dark:bg-white/5 dark:hover:bg-amber-500/15 text-slate-700 hover:text-amber-600 dark:text-slate-300 dark:hover:text-amber-300 border border-slate-200 dark:border-white/5 hover:border-amber-500/30 font-mono transition">
                                #{{ $cleanTag }}
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif

            <!-- Bottom Share & Live Scores CTA -->
            <div class="p-5 rounded-2xl bg-gradient-to-r from-amber-500/10 via-orange-500/10 to-amber-600/10 border border-amber-500/30 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h4 class="font-black text-sm text-slate-900 dark:text-white">Loved this cricket story?</h4>
                    <p class="text-xs text-slate-600 dark:text-slate-400">Track live ball-by-ball scores &amp; share with your cricket circle!</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('live-scores.index') }}"
                       class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-black text-xs transition shadow-sm">
                        <span>🔴 Open Live Scores →</span>
                    </a>
                    <a href="https://api.whatsapp.com/send?text={{ $shareText }}" target="_blank"
                       class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs transition flex items-center gap-2 shadow-sm">
                        <span>💬 Share on WhatsApp</span>
                    </a>
                </div>
            </div>
        </article>

        <!-- ============================================================== -->
        <!-- RELATED STORIES -->
        <!-- ============================================================== -->
        @if($relatedArticles->isNotEmpty())
            <div class="space-y-4 pt-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-lg sm:text-xl font-black text-slate-900 dark:text-white flex items-center gap-2">
                        <span>🔥</span>
                        <span>More Cricket Stories & News</span>
                    </h3>
                    <a href="{{ route('articles.index') }}" 
                       class="text-xs font-bold text-amber-500 hover:text-amber-400 flex items-center gap-1 transition">
                        <span>View All</span>
                        <span>→</span>
                    </a>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                    @foreach($relatedArticles as $rel)
                        <article class="group rounded-2xl bg-white dark:bg-[#131b2e] border border-slate-200 dark:border-white/10 hover:border-amber-500/40 transition duration-300 overflow-hidden shadow-sm dark:shadow-md hover:shadow-lg flex flex-col justify-between">
                            <div>
                                <div class="relative w-full aspect-video overflow-hidden bg-slate-950">
                                    <img src="{{ $rel->cover_image_url }}" 
                                         alt="{{ $rel->title }}" 
                                         width="640"
                                         height="360"
                                         loading="lazy"
                                         decoding="async"
                                         onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1540747913346-19e32dc3e97e?auto=format&fit=crop&w=1200&q=80';"
                                         class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition duration-500" />
                                    <div class="absolute top-2.5 left-2.5">
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-slate-950/80 backdrop-blur-md text-amber-400 border border-white/10">
                                            {{ $rel->category }}
                                        </span>
                                    </div>
                                </div>
                                <div class="p-4 space-y-2">
                                    <h4 class="text-xs sm:text-sm font-black text-slate-900 dark:text-white group-hover:text-amber-500 dark:group-hover:text-amber-400 transition line-clamp-2 leading-snug">
                                        <a href="{{ route('articles.show', $rel->slug) }}">
                                            {{ $rel->title }}
                                        </a>
                                    </h4>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2 leading-relaxed">
                                        {{ $rel->excerpt }}
                                    </p>
                                </div>
                            </div>
                            <div class="px-4 pb-4 pt-1 flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400 border-t border-slate-100 dark:border-white/5">
                                <span>⏱️ {{ $rel->estimated_read_time }} min read</span>
                                <a href="{{ route('articles.show', $rel->slug) }}" 
                                   class="text-amber-500 font-bold hover:text-amber-400 inline-flex items-center gap-1">
                                    <span>Read</span>
                                    <span>→</span>
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        @endif

    </div>
</div>
@endsection
