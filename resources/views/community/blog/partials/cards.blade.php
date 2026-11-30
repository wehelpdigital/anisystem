{{-- One stretch of the blog: the article cards themselves and nothing else.

     Drawn by the page on first paint and by the search for every answer
     after it, so a card is described once and the two roads cannot drift.

     Expects: $posts. Optional $blogFrom: where the card was shown
     (?from=, App\Support\BackTo), so the article's Back returns there.
     Optional $feature: the first card is drawn large (the blog page's first
     page only; its look is in card-css, .is-feature). --}}
@php $blogFresh = now()->subDays(3); @endphp
@foreach ($posts as $post)
    @php
        $covers = $post->covers();
        $big = ($feature ?? false) && $loop->first;
        // A category keeps its colour on every card it is on.
        $hue = $post->category ? crc32(mb_strtolower((string) $post->category)) % 6 : 0;
        $isNew = $post->publishedAt && $post->publishedAt->gt($blogFresh);
    @endphp
    <a href="{{ route('community.blog.show', array_filter(['id' => $post->id, 'from' => $blogFrom ?? null])) }}" class="blog-card bl-hue-{{ $hue }}{{ $big ? ' is-feature' : '' }}">
        {{-- Every cover the story wears, stacked: the page drifts through
             them on its own clock and a thumb can slide them left or right
             (blog-covers JS on the page). No dots, no arrows: the drift
             itself says there is more. --}}
        <div class="blog-cover" @if (count($covers) > 1) data-covers @endif>
            @forelse ($covers as $i => $c)
                <img src="{{ $c['url'] }}" alt="" loading="{{ $big ? 'eager' : 'lazy' }}"
                    class="bc-img {{ $i === 0 ? 'is-on' : '' }}"
                    data-cover @if ($c['mother']) data-cover-alt="{{ $c['mother'] }}" @endif
                    onload="this.classList.add('is-loaded')">
            @empty
                <div class="blog-cover-fallback" aria-hidden="true">🌾</div>
            @endforelse
            @if ($big)<span class="blog-flag">Newest</span>@endif
        </div>
        <div class="blog-body">
            @if ($post->category || $isNew)
                <span class="blog-kicker">
                    @if ($post->category)<span>{{ $post->category }}</span>@endif
                    @if ($isNew && ! $big)<span class="blog-new">New</span>@endif
                </span>
            @endif
            <span class="blog-title">{{ $post->title }}</span>
            @if ($post->excerpt)<span class="blog-excerpt">{{ \Illuminate\Support\Str::limit($post->excerpt, 220) }}</span>@endif
            <span class="blog-meta">
                @if ($post->publishedAt)<span>{{ $post->publishedAt->format('M j, Y') }}</span>@endif
                <span>{{ $post->readMinutes() }} min read</span>
                @if ((int) ($post->comments_count ?? 0) > 0)
                    <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h8M8 14h5m-9 6 2.6-2.6A2 2 0 0 1 8 17h10a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2z"/></svg>{{ $post->comments_count }}</span>
                @endif
            </span>
        </div>
    </a>
@endforeach
