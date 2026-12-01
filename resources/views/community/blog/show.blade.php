@extends('layouts.app')

@section('title', $post->title . ' · Blog')
@section('body-class', 'plaza-ground')
@section('page-title', 'Technician\'s Blog')
@section('page-subtitle', \Illuminate\Support\Str::limit($post->title, 40))
@section('back', \App\Support\BackTo::url(route('community.blog')))

{{-- THE READING PAGE (rebuilt 2026-10-23, the owner: "fix how each blog looks
     when you read it. i don't like it. make it better").

     The words used to sit straight on the plaza's green ground at the full
     width of the column, links looked like plain text, wide tables were cut
     off on a phone and the end of an article just stopped. Now an article is
     a sheet of paper: the cover across its top, the category, the headline,
     the line under it and how long it takes to read; an "In this article" list
     for the long guides; type set for reading (a measure of about 70
     characters, real links, sections with an accent, tables that turn into
     cards on a phone, questions that open); a reading bar under the app bar;
     sharing (the public page when there is one, so a farmer with no account
     can read it); then more from the same category and the comments. --}}
@php
    $catUrl = $post->category ? route('community.blog', ['cat' => $post->category]) : route('community.blog');
    $shareUrl = $publicUrl ?: route('community.blog.show', ['id' => $post->id]);
@endphp

@push('head')
@include('community.partials.plaza-css')
@include('community.blog.partials.card-css')
<style>
    :root { --rd-ease: cubic-bezier(.22,1,.36,1); }

    /* ---- the reading bar, just under the app bar ---- */
    .rd-progress { position:fixed; left:0; right:0; top:var(--app-head, 64px); height:3px; z-index:35; pointer-events:none; }
    .rd-progress i { display:block; height:100%; width:100%; transform-origin:0 50%; transform:scaleX(0);
        background:linear-gradient(90deg, var(--color-brand-500, #6b9f3d), #f5c518); transition:transform .12s linear; }

    /* ---- the sheet ---- */
    .rd { position:relative; background:var(--color-white); box-shadow:var(--shadow-card);
        border-top:1px solid var(--color-gray-100); border-bottom:1px solid var(--color-gray-100);
        margin-left:calc(var(--plaza-gutter, 1rem) * -1); margin-right:calc(var(--plaza-gutter, 1rem) * -1);
        animation:rdIn .5s var(--rd-ease) both; }
    @keyframes rdIn { from { opacity:0; transform:translateY(10px); } }
    @media (min-width:1024px) {
        .rd { margin-left:0; margin-right:0; border-radius:1.25rem; border:1px solid var(--color-gray-200); }
        .rd-cover { border-radius:calc(1.25rem - 1px) calc(1.25rem - 1px) 0 0; }
        html.dark .rd { border-color:#2b3a1c; }
    }

    /* ---- the head: cover, kicker, headline, the line under it, the facts ---- */
    .rd-cover { position:relative; margin:0; aspect-ratio:16/8; max-height:24rem; overflow:hidden; background:var(--color-brand-50); }
    .rd-cover img { width:100%; height:100%; object-fit:cover; display:block; opacity:0; transform:scale(1.03);
        transition:opacity .5s var(--rd-ease), transform 1.2s var(--rd-ease); }
    .rd-cover img.is-loaded { opacity:1; transform:none; }
    .rd-cover::after { content:''; position:absolute; inset:auto 0 0 0; height:35%; pointer-events:none;
        background:linear-gradient(180deg, transparent, rgb(0 0 0 / .18)); }
    .rd-cover:not(:has(img.is-loaded))::before { content:''; position:absolute; inset:0; pointer-events:none;
        background:linear-gradient(100deg, rgba(255,255,255,0) 20%, rgba(255,255,255,.5) 50%, rgba(255,255,255,0) 80%);
        background-size:220% 100%; animation:rdShimmer 1.15s linear infinite; }
    @keyframes rdShimmer { from { background-position:220% 0; } to { background-position:-220% 0; } }
    .rd-head-in, .rd-toc, .rd-body, .rd-end { max-width:43rem; margin-left:auto; margin-right:auto; }
    .rd-head-in { padding:1.3rem 1.15rem 0; }
    @media (min-width:640px) { .rd-head-in { padding:1.9rem 2rem 0; } }
    .rd-kicks { display:flex; flex-wrap:wrap; align-items:center; gap:.45rem; font-size:.74rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; }
    .rd-kicks a { text-decoration:none; transition:color .28s var(--rd-ease), background-color .28s var(--rd-ease); }
    .rd-crumb { color:var(--color-gray-500); }
    .rd-crumb:hover { color:var(--color-brand-700); }
    .rd-dot { width:.3rem; height:.3rem; border-radius:999px; background:var(--color-gray-300); }
    .rd-cat { padding:.3rem .65rem; border-radius:999px; color:var(--color-brand-700); background:var(--color-brand-50); border:1px solid var(--color-brand-100); }
    .rd-cat:hover { background:var(--color-brand-100); }
    html.dark .rd-cat { color:#bfe19a; background:rgb(61 104 35 / .25); border-color:#3f5626; }
    .rd-title { margin-top:.8rem; font-family:var(--font-heading); font-weight:800; letter-spacing:-.015em; line-height:1.16;
        font-size:clamp(1.6rem, 4.6vw, 2.25rem); color:var(--color-gray-900); text-wrap:balance; }
    .rd-dek { margin-top:.85rem; padding-left:.95rem; border-left:3px solid var(--color-brand-200); font-size:clamp(.98rem, 2.2vw, 1.1rem); line-height:1.6;
        color:var(--color-gray-600); text-wrap:pretty; }
    html.dark .rd-dek { border-left-color:#3f5626; }
    .rd-meta { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem 1.1rem; margin-top:1.15rem; padding:.9rem 0 1.1rem;
        border-top:1px solid var(--color-gray-100); font-size:.8rem; font-weight:700; color:var(--color-gray-500); }
    html.dark .rd-meta { border-top-color:rgb(255 255 255 / .08); }
    .rd-meta > span { display:inline-flex; align-items:center; gap:.35rem; }
    .rd-meta svg { width:1rem; height:1rem; color:var(--color-brand-600); flex:none; }
    .rd-share { display:inline-flex; align-items:center; gap:.4rem; margin-left:auto; min-height:2.3rem; padding:.4rem .9rem; border-radius:999px;
        font-size:.8rem; font-weight:800; color:var(--color-brand-700); background:var(--color-brand-50); border:1px solid var(--color-brand-100);
        cursor:pointer; transition:background-color .28s var(--rd-ease), transform .28s var(--rd-ease); }
    .rd-share:hover { background:var(--color-brand-100); }
    .rd-share:active { transform:scale(.96); }
    .rd-share svg { width:1rem; height:1rem; color:currentColor; }
    html.dark .rd-share { color:#bfe19a; background:rgb(61 104 35 / .25); border-color:#3f5626; }

    /* ---- "In this article" (built from the sections when there are three or more) ---- */
    .rd-toc { margin-top:.2rem; margin-bottom:.4rem; padding:0 1.15rem; }
    @media (min-width:640px) { .rd-toc { padding:0 2rem; } }
    .rd-toc-box { border-radius:1rem; background:var(--color-gray-50); border:1px solid var(--color-gray-100); overflow:hidden; }
    html.dark .rd-toc-box { background:rgb(255 255 255 / .03); border-color:rgb(255 255 255 / .07); }
    .rd-toc summary { display:flex; align-items:center; gap:.6rem; padding:.85rem 1rem; cursor:pointer; list-style:none;
        font-size:.86rem; font-weight:800; color:var(--color-gray-800); }
    .rd-toc summary::-webkit-details-marker { display:none; }
    .rd-toc summary small { font-size:.74rem; font-weight:700; color:var(--color-gray-400); }
    .rd-toc summary svg.rd-toc-ico { width:1.05rem; height:1.05rem; color:var(--color-brand-600); flex:none; }
    .rd-toc-chev { margin-left:auto; width:1rem; height:1rem; color:var(--color-gray-400); transition:transform .28s var(--rd-ease); }
    .rd-toc details[open] .rd-toc-chev { transform:rotate(180deg); }
    .rd-toc ol { list-style:none; margin:0; padding:0 .55rem .7rem; counter-reset:rdToc; }
    .rd-toc details[open] ol { animation:rdOpen .32s var(--rd-ease); }
    @keyframes rdOpen { from { opacity:0; transform:translateY(-4px); } }
    .rd-toc li { counter-increment:rdToc; }
    .rd-toc a { display:flex; gap:.6rem; padding:.45rem .5rem; border-radius:.65rem; font-size:.88rem; font-weight:600; line-height:1.35;
        color:var(--color-gray-700); text-decoration:none; transition:background-color .28s var(--rd-ease), color .28s var(--rd-ease); }
    .rd-toc a::before { content:counter(rdToc); flex:none; display:grid; place-items:center; width:1.45rem; height:1.45rem; border-radius:999px;
        font-size:.7rem; font-weight:800; color:var(--color-brand-700); background:var(--color-brand-100); transition:background-color .28s var(--rd-ease), color .28s var(--rd-ease); }
    .rd-toc a:hover { background:var(--color-white); color:var(--color-gray-900); }
    .rd-toc a.is-here { color:var(--color-brand-800); background:var(--color-white); }
    .rd-toc a.is-here::before { color:#fff; background:var(--color-brand-600); }
    html.dark .rd-toc a:hover, html.dark .rd-toc a.is-here { background:rgb(255 255 255 / .05); }

    /* ---- the words ---- */
    .rd-body { padding:1rem 1.15rem 1.5rem; font-size:1.02rem; line-height:1.78; color:var(--color-gray-800); overflow-wrap:break-word; }
    @media (min-width:640px) { .rd-body { padding:1.3rem 2rem 1.8rem; font-size:1.07rem; } }
    .rd-body > p:first-child { font-size:1.08em; color:var(--color-gray-700); }
    .rd-body p { margin:0 0 1.05rem; }
    .rd-body a:not(.a-btn):not(.a-outlet) { color:var(--color-brand-700); font-weight:600; text-decoration:underline;
        text-decoration-color:var(--color-brand-300); text-decoration-thickness:2px; text-underline-offset:3px;
        transition:text-decoration-color .28s var(--rd-ease), color .28s var(--rd-ease); }
    .rd-body a:not(.a-btn):not(.a-outlet):hover { text-decoration-color:var(--color-brand-600); }
    html.dark .rd-body a:not(.a-btn):not(.a-outlet) { color:#bfe19a; text-decoration-color:rgb(191 225 154 / .4); }
    .rd-body b, .rd-body strong { color:var(--color-gray-900); font-weight:800; }
    .rd-body h2 { position:relative; margin:2.3rem 0 .8rem; padding-top:.9rem; font-family:var(--font-heading); font-weight:800;
        font-size:clamp(1.3rem, 3vw, 1.5rem); line-height:1.25; letter-spacing:-.01em; color:var(--color-gray-900); scroll-margin-top:calc(var(--app-head, 64px) + 1rem); }
    .rd-body h2::before { content:''; position:absolute; left:0; top:0; width:2.4rem; height:4px; border-radius:4px;
        background:linear-gradient(90deg, var(--color-brand-600, #4a7c2a), #f5c518); }
    .rd-body h3 { margin:1.8rem 0 .6rem; font-family:var(--font-heading); font-weight:800; font-size:1.17rem; line-height:1.3; color:var(--color-gray-900);
        scroll-margin-top:calc(var(--app-head, 64px) + 1rem); }
    .rd-body h4 { margin:1.4rem 0 .45rem; font-family:var(--font-heading); font-weight:800; font-size:1.02rem; color:var(--color-gray-900); }
    /* Lists (2026-12-01): the app's reset had taken every bullet and every number away, so a list of steps read as
       loose lines. Drawn again: a small green dot for a list, a numbered round for steps. A list that writes its own
       numbers ("1. Choose a variety") keeps them and gets no second one (.is-own, set by the script). */
    .rd-body ul, .rd-body ol { margin:0 0 1.15rem; padding-left:0; list-style:none; }
    .rd-body li { position:relative; margin:.5rem 0; padding-left:1.55rem; }
    .rd-body ul > li::before { content:''; position:absolute; left:.3rem; top:.66em; width:.44rem; height:.44rem; border-radius:999px;
        background:var(--color-brand-500, #6b9f3d); box-shadow:0 0 0 3px var(--color-brand-100); }
    .rd-body ol { counter-reset:rdOl; }
    .rd-body ol > li { counter-increment:rdOl; padding-left:2.2rem; }
    .rd-body ol > li::before { content:counter(rdOl); position:absolute; left:0; top:.17em; width:1.55rem; height:1.55rem; border-radius:999px;
        display:grid; place-items:center; font-size:.78rem; font-weight:800; line-height:1; color:var(--color-brand-800, #2d5016); background:var(--color-brand-100); }
    .rd-body ol.is-own > li { padding-left:.15rem; }
    .rd-body ol.is-own > li::before { display:none; }
    .rd-body li > ul, .rd-body li > ol { margin:.4rem 0 .2rem; }
    html.dark .rd-body ul > li::before { box-shadow:0 0 0 3px rgb(107 159 61 / .25); }
    html.dark .rd-body ol > li::before { color:#cfe6b8; background:rgb(61 104 35 / .35); }
    .rd-body blockquote { position:relative; margin:1.6rem 0; padding:1rem 1.2rem 1rem 3rem; border-radius:1rem; font-size:1.06em; font-style:italic;
        color:var(--color-gray-700); background:var(--color-gray-50); }
    .rd-body blockquote::before { content:'\201C'; position:absolute; left:.8rem; top:.2rem; font-family:Georgia, serif; font-size:3rem; line-height:1;
        font-style:normal; color:var(--color-brand-400, #86b556); }
    .rd-body blockquote cite { display:block; margin-top:.5rem; font-size:.84rem; font-style:normal; font-weight:700; color:var(--color-gray-500); }
    html.dark .rd-body blockquote { background:rgb(255 255 255 / .04); }
    /* Between two stories: one hairline with the same room above and below it (2026-12-02, the owner: "the spacing
       and the dividers are weird"). The three floating dots are gone, and none is drawn where a part starts. */
    .rd-body hr { border:0; height:1px; margin:2rem 0; background:var(--color-gray-200); }
    html.dark .rd-body hr { background:rgb(255 255 255 / .09); }
    .rd-body hr + h3, .rd-body hr + h2, .rd-body hr + p { margin-top:0; }
    /* A heading straight after another sits close under it; a picture straight after a title too. */
    .rd-body h2 + h3 { margin-top:1.1rem; }
    .rd-body h3 + .a-fig, .rd-body h2 + .a-fig { margin-top:.85rem; }
    .rd-body > :first-child { margin-top:0; }
    .rd-body > :last-child { margin-bottom:0; }
    .rd-body .a-fig { margin:1.3rem 0; }
    .rd-body .a-fig img, .rd-body > img { width:100%; height:auto; display:block; border-radius:1rem; box-shadow:0 14px 30px -22px rgb(0 0 0 / .6); }
    .rd-body .a-cap { margin-top:.5rem; text-align:center; font-size:.82rem; line-height:1.45; color:var(--color-gray-500); }
    .rd-body .a-gallery { display:grid; grid-template-columns:repeat(auto-fit, minmax(9rem, 1fr)); gap:.5rem; margin:1.4rem 0; }
    .rd-body .a-gallery img { width:100%; height:100%; aspect-ratio:4/3; object-fit:cover; border-radius:.8rem; }
    .rd-body .a-embed { position:relative; padding-top:56.25%; margin:1.4rem 0; border-radius:1rem; overflow:hidden; }
    .rd-body .a-embed iframe { position:absolute; inset:0; width:100%; height:100%; border:0; }

    /* A note the writer wants read: a card with an accent down its side. */
    .rd-body .a-note { position:relative; margin:1.3rem 0; padding:1rem 1.1rem 1rem 1.25rem; border-radius:1rem; font-size:.97em; line-height:1.65;
        background:var(--color-brand-50); border:1px solid var(--color-brand-100); }
    .rd-body .a-note::before { content:''; position:absolute; left:0; top:.9rem; bottom:.9rem; width:4px; border-radius:0 4px 4px 0; background:var(--color-brand-500, #6b9f3d); }
    .rd-body .a-note > b:first-child { display:block; margin-bottom:.3rem; font-family:var(--font-heading); font-size:1.02em; color:var(--color-gray-900); }
    .rd-body .a-note ul { margin:.35rem 0 0; }
    .rd-body .a-note p:last-child { margin-bottom:0; }
    .rd-body .a-note.is-warn { background:#fff8ec; border-color:#f3dcae; }
    .rd-body .a-note.is-warn::before { background:#e9a80b; }
    html.dark .rd-body .a-note { background:rgb(61 104 35 / .16); border-color:#2f4420; }
    html.dark .rd-body .a-note.is-warn { background:#241d10; border-color:#5c4a24; }
    .rd-body .a-note.lt { --lt-track:var(--color-white); --lt-line:var(--color-brand-200); --lt-on:var(--color-brand-600); --lt-ink:var(--color-brand-800); --lt-on-ink:#fff; }

    /* Buttons and newsroom chips (news roundups). */
    .rd-body .a-btn { display:inline-flex; align-items:center; gap:.45rem; margin:.3rem 0; padding:.6rem 1.15rem; border-radius:999px; font-weight:800; font-size:.92rem;
        color:#fff !important; background:var(--color-brand-600); text-decoration:none; transition:transform .28s var(--rd-ease), background-color .28s var(--rd-ease); }
    .rd-body .a-btn:hover { transform:translateY(-1px); }
    .rd-body .a-btn.a-out::after { content:''; flex:none; width:.95rem; height:.95rem; background:currentColor;
        -webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5'/%3E%3C/svg%3E") center / contain no-repeat;
        mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5'/%3E%3C/svg%3E") center / contain no-repeat; }
    .rd-body .a-outlets { display:flex; flex-wrap:wrap; gap:.45rem; margin:.2rem 0 1.1rem; }
    .rd-body .a-outlet { display:inline-flex; align-items:center; gap:.45rem; min-height:2.5rem; padding:.35rem .85rem .35rem .5rem; border-radius:999px;
        border:1.5px solid var(--color-gray-200); background:var(--color-white); color:var(--color-gray-800) !important; font-size:.86rem; font-weight:700; text-decoration:none;
        transition:border-color .28s var(--rd-ease); }
    .rd-body .a-outlet:hover { border-color:var(--color-brand-500, #6b9f3d); }
    .rd-body .a-outlet img { flex:none; width:1.15rem; height:1.15rem; margin:0; border-radius:.3rem; background:#fff; object-fit:contain; }
    html.dark .rd-body .a-outlet { border-color:#2b3a1c; background:#151b12; color:#e8efe1 !important; }

    /* Tables: a rounded card with a tinted head; on a phone, every row a card of its own. */
    .rd-body .a-table { margin:1.5rem 0 .4rem; border-radius:1rem; border:1px solid var(--color-gray-200); overflow-x:auto; -webkit-overflow-scrolling:touch; }
    .rd-body table { width:100%; border-collapse:collapse; font-size:.9rem; line-height:1.5; }
    .rd-body .a-table table { margin:0; }
    .rd-body th, .rd-body td { padding:.65rem .8rem; text-align:left; vertical-align:top; border-bottom:1px solid var(--color-gray-100); }
    .rd-body th { font-size:.74rem; font-weight:800; letter-spacing:.05em; text-transform:uppercase; color:var(--color-brand-800); background:var(--color-brand-50); }
    .rd-body tbody tr:nth-child(even) td { background:var(--color-gray-50); }
    .rd-body tbody tr:last-child td { border-bottom:0; }
    .rd-body td:first-child { font-weight:700; color:var(--color-gray-900); }
    html.dark .rd-body .a-table { border-color:#2b3a1c; }
    html.dark .rd-body th { color:#bfe19a; background:rgb(61 104 35 / .2); }
    html.dark .rd-body tbody tr:nth-child(even) td { background:rgb(255 255 255 / .025); }
    html.dark .rd-body th, html.dark .rd-body td { border-bottom-color:rgb(255 255 255 / .06); }
    @media (max-width:639.98px) {
        .rd-body .a-table.is-stack { border:0; border-radius:0; overflow:visible; }
        .rd-body .is-stack table, .rd-body .is-stack tbody, .rd-body .is-stack tr, .rd-body .is-stack td { display:block; width:100%; }
        .rd-body .is-stack thead { display:none; }
        .rd-body .is-stack tr { margin-bottom:.65rem; border-radius:1rem; border:1px solid var(--color-gray-200); overflow:hidden; background:var(--color-white); }
        .rd-body .is-stack tbody tr:nth-child(even) td { background:transparent; }
        .rd-body .is-stack td { display:grid; grid-template-columns:minmax(6.5rem, 38%) 1fr; gap:.6rem; padding:.55rem .85rem; border-bottom:1px solid var(--color-gray-100); }
        .rd-body .is-stack td::before { content:attr(data-label); font-size:.7rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; color:var(--color-gray-500); padding-top:.15rem; }
        .rd-body .is-stack td:first-child { display:block; font-family:var(--font-heading); font-size:1rem; color:var(--color-gray-900); background:var(--color-brand-50) !important; }
        .rd-body .is-stack td:first-child::before { display:none; }
        .rd-body .is-stack td:last-child { border-bottom:0; }
        html.dark .rd-body .is-stack tr { border-color:#2b3a1c; }
        html.dark .rd-body .is-stack td:first-child { background:rgb(61 104 35 / .2) !important; }
    }

    /* Questions and answers (a FAQ section): each opens on a tap. */
    .rd-body .rd-qa { margin:.55rem 0; border-radius:1rem; border:1px solid var(--color-gray-200); background:var(--color-white); overflow:hidden;
        transition:border-color .28s var(--rd-ease), box-shadow .28s var(--rd-ease); }
    .rd-body .rd-qa[open] { border-color:var(--color-brand-200); box-shadow:0 12px 26px -22px rgb(20 33 12 / .6); }
    .rd-body .rd-qa summary { display:flex; align-items:center; gap:.75rem; padding:.85rem 1rem; cursor:pointer; list-style:none;
        font-family:var(--font-heading); font-weight:800; font-size:.98rem; line-height:1.35; color:var(--color-gray-900); }
    .rd-body .rd-qa summary::-webkit-details-marker { display:none; }
    .rd-body .rd-qa summary i { position:relative; flex:none; margin-left:auto; width:1.7rem; height:1.7rem; border-radius:999px; background:var(--color-brand-50);
        transition:background-color .28s var(--rd-ease), transform .28s var(--rd-ease); }
    .rd-body .rd-qa summary i::before, .rd-body .rd-qa summary i::after { content:''; position:absolute; left:50%; top:50%; width:.7rem; height:2px; margin:-1px 0 0 -.35rem;
        border-radius:2px; background:var(--color-brand-700); transition:transform .28s var(--rd-ease); }
    .rd-body .rd-qa summary i::after { transform:rotate(90deg); }
    .rd-body .rd-qa[open] summary i { background:#f5c518; }
    .rd-body .rd-qa[open] summary i::after { transform:rotate(0deg); }
    .rd-body .rd-qa > div { padding:0 1rem .95rem; font-size:.96em; color:var(--color-gray-700); }
    .rd-body .rd-qa[open] > div { animation:rdOpen .32s var(--rd-ease); }
    .rd-body .rd-qa > div p:last-child { margin-bottom:0; }
    html.dark .rd-body .rd-qa { border-color:#2b3a1c; }

    /* ---- the end of the article ---- */
    .rd-end { padding:0 1.15rem 1.4rem; }
    @media (min-width:640px) { .rd-end { padding:0 2rem 2rem; } }
    .rd-end-in { display:flex; flex-wrap:wrap; align-items:center; gap:.65rem; padding-top:1.1rem; border-top:1px solid var(--color-gray-100); }
    html.dark .rd-end-in { border-top-color:rgb(255 255 255 / .08); }
    .rd-end-cat { display:inline-flex; align-items:center; gap:.4rem; min-height:2.3rem; padding:.4rem .9rem; border-radius:999px; font-size:.82rem; font-weight:800;
        text-decoration:none; color:var(--color-gray-700); border:1px solid var(--color-gray-200); transition:border-color .28s var(--rd-ease), color .28s var(--rd-ease); }
    .rd-end-cat:hover { border-color:var(--color-brand-300); color:var(--color-brand-700); }
    .rd-end-cat svg { width:1rem; height:1rem; }
    .rd-end .rd-share { margin-left:0; }
    .rd-end-note { width:100%; margin-top:.2rem; font-size:.78rem; line-height:1.5; color:var(--color-gray-400); }

    /* ---- read next, and the talk ---- */
    .rd-sec-head { display:flex; align-items:baseline; justify-content:space-between; gap:1rem; margin:2rem 0 .85rem; }
    .rd-sec-head h2 { font-family:var(--font-heading); font-size:1.2rem; font-weight:800; color:var(--color-gray-900); }
    .rd-sec-head a { font-size:.82rem; font-weight:800; color:var(--color-brand-700); text-decoration:none; }
    .rd-sec-head a:hover { text-decoration:underline; }
    .rd-talk-n { display:inline-grid; place-items:center; min-width:1.6rem; height:1.6rem; margin-left:.45rem; padding:0 .45rem; border-radius:999px;
        font-size:.78rem; font-weight:800; vertical-align:.15em; color:var(--color-brand-700); background:var(--color-brand-50); }
    html.dark .rd-talk-n { color:#bfe19a; background:rgb(61 104 35 / .25); }
    .rd-compose { padding:.85rem; border-radius:1.1rem; }

    /* On a narrow phone Share is a round button, so the facts keep to one line. */
    @media (max-width:479.98px) {
        .rd-meta .rd-share { width:2.3rem; padding:0; justify-content:center; }
        .rd-meta .rd-share-l { display:none; }
    }

    /* ---- the side card: sharing and the way around, on a desk only ---- */
    .rd-side-card { display:none; }
    .rd-side-h { font-family:var(--font-heading); font-size:.92rem; font-weight:800; color:var(--color-gray-900); }
    .rd-side-card p { font-size:.78rem; line-height:1.5; color:var(--color-gray-500); }
    .rd-side-card .rd-share { margin-left:0; justify-content:center; }
    .rd-side-card .rd-end-cat { justify-content:center; }
    .rd-side-all { display:inline-flex; align-items:center; justify-content:center; gap:.35rem; padding:.2rem; font-size:.78rem; font-weight:800;
        color:var(--color-gray-500); text-decoration:none; transition:color .28s var(--rd-ease); }
    .rd-side-all:hover { color:var(--color-brand-700); }
    .rd-side-all svg { width:.9rem; height:.9rem; transition:transform .28s var(--rd-ease); }
    .rd-side-all:hover svg { transform:translateX(-2px); }

    /* ---- A WIDE SCREEN with no rail beside the page (the Community is closed): the article takes the whole width,
       a wider cover across its top, the headline over the full sheet, and the words in a reading column with the
       sections list and the side card standing beside them as you scroll. ---- */
    @media (min-width:1024px) { .plaza-shell.is-solo { grid-template-columns:minmax(0, 1fr); } }
    @media (min-width:1100px) {
        /* A fixed height, not a ratio with a ceiling: the ceiling would narrow the picture and leave a strip beside it. */
        .is-solo .rd-cover { aspect-ratio:auto; max-height:none; height:clamp(16rem, 30vw, 26rem); }
        .is-solo .rd-head-in { max-width:none; padding:2.3rem 2.75rem 0; }
        .is-solo .rd-title { max-width:50rem; font-size:2.55rem; }
        .is-solo .rd-dek { max-width:46rem; }
        .is-solo .rd-meta { margin-top:1.4rem; }
        .is-solo .rd-main { display:grid; grid-template-columns:minmax(0, 1fr) 17rem; column-gap:3.25rem; padding:0 2.75rem; }
        .is-solo .rd-side { grid-column:2; grid-row:1 / span 2; align-self:start; position:sticky; top:calc(var(--app-head, 64px) + 1.25rem);
            display:flex; flex-direction:column; gap:.9rem; padding:1.4rem 0 2rem; }
        .is-solo .rd-body { grid-column:1; grid-row:1; max-width:44rem; margin:0; padding:1.4rem 0 1.8rem; }
        .is-solo .rd-end { grid-column:1; grid-row:2; max-width:44rem; margin:0; padding:0 0 2.3rem; }
        .is-solo .rd-toc { max-width:none; margin:0; padding:0; }
        .is-solo .rd-toc summary { pointer-events:none; }
        .is-solo .rd-toc-chev { display:none; }
        .is-solo .rd-toc ol { max-height:calc(100vh - var(--app-head, 64px) - 19rem); overflow-y:auto; overscroll-behavior:contain; scrollbar-width:thin; }
        .is-solo .rd-side-card { display:flex; flex-direction:column; gap:.55rem; padding:1rem; border-radius:1rem;
            background:linear-gradient(160deg, var(--color-brand-50), var(--color-white) 70%); border:1px solid var(--color-brand-100); }
        html.dark .is-solo .rd-side-card { background:rgb(61 104 35 / .12); border-color:#2f4420; }
        .is-solo #blogComments { max-width:48rem; }
        .is-solo .rd-next .blog-grid { grid-template-columns:repeat(3, minmax(0, 1fr)); }
    }

    /* ---- ON A PHONE (2026-12-02, the owner: "when reading a technician blog item or article can you make it look
       better for mobile as well"). ---- */
    /* Each part of a long article says which part it is, above its heading (set by the script with the list). */
    .rd-body h2[data-part] { padding-top:0; }
    .rd-body h2[data-part]::before { content:attr(data-part); position:static; display:block; width:fit-content; height:auto; margin-bottom:.55rem;
        padding:.22rem .6rem; border-radius:999px; font-family:var(--font-sans); font-size:.66rem; font-weight:800; line-height:1.3;
        letter-spacing:.08em; text-transform:uppercase; color:var(--color-brand-700); background:var(--color-brand-50); border:1px solid var(--color-brand-100); }
    html.dark .rd-body h2[data-part]::before { color:#bfe19a; background:rgb(61 104 35 / .22); border-color:#3f5626; }
    /* A news story's source and its link: one quiet card, the newsroom and date beside a calm button, instead of a
       bold line over a solid green pill nine times down the page. */
    .rd-body p.rd-src { display:flex; flex-wrap:wrap; align-items:center; gap:.6rem .9rem; margin:1rem 0 1.3rem; padding:.75rem .8rem .75rem .95rem;
        border-radius:1rem; background:var(--color-gray-50); border:1px solid var(--color-gray-100); line-height:1.35; }
    .rd-body p.rd-src br { display:none; }
    .rd-body p.rd-src > strong, .rd-body p.rd-src > b { flex:1 1 12rem; min-width:0; display:flex; align-items:center; gap:.5rem;
        font-size:.82rem; font-weight:700; color:var(--color-gray-600); }
    .rd-body p.rd-src > strong::before, .rd-body p.rd-src > b::before { content:''; flex:none; width:1.9rem; height:1.9rem; border-radius:.6rem;
        background:var(--color-brand-600) center / 1rem no-repeat;
        background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M4 5h13v13a2 2 0 002 2H6a2 2 0 01-2-2z'/%3E%3Cpath d='M17 9h3v9a2 2 0 01-2 2M8 9h5M8 13h5M8 17h3'/%3E%3C/svg%3E"); }
    .rd-body p.rd-src .a-btn { margin:0; padding:.55rem 1rem; font-size:.84rem; color:var(--color-brand-700) !important; background:var(--color-white);
        border:1.5px solid var(--color-brand-200); transition:transform .28s var(--rd-ease), border-color .28s var(--rd-ease); }
    .rd-body p.rd-src .a-btn:hover { border-color:var(--color-brand-500, #6b9f3d); }
    html.dark .rd-body p.rd-src { background:rgb(255 255 255 / .03); border-color:rgb(255 255 255 / .07); }
    html.dark .rd-body p.rd-src > strong, html.dark .rd-body p.rd-src > b { color:#cdd8c0; }
    html.dark .rd-body p.rd-src .a-btn { color:#bfe19a !important; background:#151b12; border-color:#2f4420; }
    /* The sources at the foot: under a line, smaller and grey, numbered in small grey rounds. */
    .rd-body p.rd-sources-h { margin:2.2rem 0 .6rem; padding-top:1.6rem; border-top:1px solid var(--color-gray-200);
        font-size:.72rem; letter-spacing:.08em; text-transform:uppercase; }
    .rd-body p.rd-sources-h b, .rd-body p.rd-sources-h strong { color:var(--color-gray-500); font-weight:800; }
    .rd-body .rd-sources { font-size:.82rem; line-height:1.5; }
    .rd-body .rd-sources > li { margin:.4rem 0; padding-left:1.75rem; }
    .rd-body ol.rd-sources > li::before { top:.08em; width:1.25rem; height:1.25rem; font-size:.64rem; color:var(--color-gray-500); background:var(--color-gray-100); }
    .rd-body .rd-sources a:not(.a-btn) { color:var(--color-gray-600); font-weight:600; text-decoration-color:var(--color-gray-300); text-decoration-thickness:1px; }
    .rd-body .rd-sources a:not(.a-btn):hover { color:var(--color-brand-700); text-decoration-color:var(--color-brand-400, #86b556); }
    html.dark .rd-body p.rd-sources-h { border-top-color:rgb(255 255 255 / .09); }
    html.dark .rd-body p.rd-sources-h b, html.dark .rd-body p.rd-sources-h strong { color:#93a684; }
    html.dark .rd-body ol.rd-sources > li::before { color:#a8bd93; background:rgb(255 255 255 / .06); }
    html.dark .rd-body .rd-sources a:not(.a-btn) { color:#b7c9a3; text-decoration-color:rgb(255 255 255 / .2); }

    /* The part being read, as a small bar over the tab bar: it names the part and opens the list. A phone and a
       tablet only; a desk has the list beside the words. */
    .rd-dock { position:fixed; left:50%; z-index:29; bottom:calc(3.5rem + env(safe-area-inset-bottom, 0px) + .7rem);
        display:flex; align-items:center; gap:.6rem; width:min(24rem, calc(100% - 2rem)); padding:.45rem .55rem .45rem .45rem; border-radius:999px;
        text-align:left; color:var(--color-gray-800); background:rgb(255 255 255 / .94); border:1px solid var(--color-gray-200);
        box-shadow:0 16px 34px -18px rgb(16 24 8 / .55); -webkit-backdrop-filter:blur(10px); backdrop-filter:blur(10px);
        opacity:0; visibility:hidden; transform:translate(-50%, 1.2rem);
        transition:opacity .32s var(--rd-ease), transform .38s var(--rd-ease), visibility 0s linear .38s; }
    .rd-dock.is-on { opacity:1; visibility:visible; transform:translate(-50%, 0); transition:opacity .32s var(--rd-ease), transform .38s var(--rd-ease), visibility 0s; }
    .rd-dock-ico { flex:none; display:grid; place-items:center; width:2.2rem; height:2.2rem; border-radius:999px; color:#fff; background:var(--color-brand-600); }
    .rd-dock-ico svg { width:1.05rem; height:1.05rem; }
    .rd-dock-txt { min-width:0; flex:1 1 auto; display:grid; line-height:1.25; }
    .rd-dock-txt small { font-size:.62rem; font-weight:800; letter-spacing:.07em; text-transform:uppercase; color:var(--color-brand-700); }
    .rd-dock-txt b { font-size:.82rem; font-weight:800; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .rd-dock-txt b.is-swap { animation:rdSwap .35s var(--rd-ease); }
    @keyframes rdSwap { from { opacity:0; transform:translateY(4px); } }
    .rd-dock-up { flex:none; width:1.1rem; height:1.1rem; margin-right:.25rem; color:var(--color-gray-400); }
    html.dark .rd-dock { color:#e3ecd8; background:rgb(18 26 14 / .94); border-color:#2b3a1c; box-shadow:0 16px 34px -18px rgb(0 0 0 / .8); }
    html.dark .rd-dock-txt small { color:#bfe19a; }
    @media (min-width:1024px) { .rd-dock { display:none; } }
    /* The list in its window: the same numbered rounds as "In this article". */
    .rd-sheet-list { list-style:none; margin:0; padding:0 0 .5rem; counter-reset:rdToc; }
    .rd-sheet-list li { counter-increment:rdToc; }
    .rd-sheet-list a { display:flex; align-items:center; gap:.7rem; padding:.7rem .6rem; border-radius:.85rem; font-size:.92rem; font-weight:700; line-height:1.35;
        color:var(--color-gray-700); text-decoration:none; transition:background-color .28s var(--rd-ease), color .28s var(--rd-ease); }
    .rd-sheet-list a::before { content:counter(rdToc); flex:none; display:grid; place-items:center; width:1.7rem; height:1.7rem; border-radius:999px;
        font-size:.74rem; font-weight:800; color:var(--color-brand-700); background:var(--color-brand-100); transition:background-color .28s var(--rd-ease), color .28s var(--rd-ease); }
    .rd-sheet-list a.is-here { color:var(--color-brand-800); background:var(--color-brand-50); }
    .rd-sheet-list a.is-here::before { color:#fff; background:var(--color-brand-600); }
    html.dark .rd-sheet-list a { color:#cdd8c0; }
    html.dark .rd-sheet-list a.is-here { color:#e3ecd8; background:rgb(61 104 35 / .22); }

    @media (max-width:639.98px) {
        /* The cover a little taller, and the head a sheet that rises over its foot. */
        .rd-cover { aspect-ratio:16/10; }
        .rd-cover + .rd-head-in { position:relative; margin-top:-1.4rem; padding-top:1.3rem; border-radius:1.5rem 1.5rem 0 0; background:var(--color-white); }
        .rd-title { font-size:1.62rem; line-height:1.18; }
        .rd-dek { font-size:1rem; }
        .rd-body { font-size:1.03rem; line-height:1.72; }
        .rd-body h2 { margin-top:2.6rem; }
        .rd-body h3 { font-size:1.12rem; }
        .rd-body .a-note { padding:.95rem 1rem .95rem 1.15rem; }
        /* The source card: the newsroom on its line, the button the width of the card under it. */
        .rd-body p.rd-src { padding:.8rem; }
        .rd-body p.rd-src .a-btn { flex:1 1 100%; justify-content:center; min-height:2.6rem; }
        /* The end: "More in" and Share, each the width of the page, so neither is a stray pill. */
        .rd-end-in > .rd-end-cat, .rd-end-in > .rd-share { flex:1 1 100%; justify-content:center; min-height:2.75rem; }
        .rd-end-note { text-align:center; }
    }

    @media (prefers-reduced-motion: reduce) {
        .rd-dock, .rd-dock.is-on { transition:none; }
        .rd-dock-txt b.is-swap { animation:none; }
        .rd-body p.rd-src .a-btn, .rd-sheet-list a, .rd-sheet-list a::before { transition:none; }
        .rd-side-all, .rd-side-all svg { transition:none; }
        .rd, .rd-toc details[open] ol, .rd-body .rd-qa[open] > div { animation:none; }
        .rd-cover img { transform:none; transition:opacity .3s ease; }
        .rd-cover:not(:has(img.is-loaded))::before { animation:none; background:rgb(255 255 255 / .25); }
        .rd-progress i, .rd-share, .rd-toc a, .rd-toc a::before, .rd-toc-chev, .rd-body a, .rd-body .rd-qa, .rd-body .rd-qa summary i,
        .rd-body .rd-qa summary i::before, .rd-body .rd-qa summary i::after, .rd-end-cat, .rd-body .a-btn, .rd-body .a-outlet { transition:none; }
    }
</style>
@include('partials.lang-tabs')
@endpush

@section('content')
<div class="rd-progress" aria-hidden="true"><i id="rdBar"></i></div>

{{-- The part being read, over the tab bar on a phone: it names the part and opens the list of parts. Filled and
     shown by the script when the article has three parts or more. --}}
<button type="button" class="rd-dock" id="rdDock" data-sheet-open="rdTocSheet" aria-label="Parts of this article" hidden>
    <span class="rd-dock-ico" aria-hidden="true"><svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/></svg></span>
    <span class="rd-dock-txt"><small id="rdDockN">In this article</small><b id="rdDockT"></b></span>
    <svg class="rd-dock-up" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 15l6-6 6 6"/></svg>
</button>
<div class="sheet hidden" id="rdTocSheet" style="--sheet-width:32rem">
    <div class="sheet-handle"></div>
    <div class="sheet-header">
        <h3 class="sheet-title">In this article</h3>
        <button type="button" data-sheet-close class="btn-ghost p-2 rounded-full" aria-label="Close">✕</button>
    </div>
    <div class="sheet-body"><ol class="rd-sheet-list" id="rdSheetList"></ol></div>
</div>

{{-- Two columns on a wide screen: the article, and the rail (the wall, your chats, the rooms). While the Community is
     closed there is no rail, and the article takes the whole width (.is-solo). --}}
@php $rdRail = \App\Support\WorkerContext::canUseCommunity() && \App\Support\Community::open(); @endphp
<div class="plaza-shell{{ $rdRail ? '' : ' is-solo' }}">
<div class="plaza-center">

<article class="rd" id="rdArticle">
    <header>
        @if ($post->coverUrl())
            <figure class="rd-cover"><img src="{{ $post->coverUrl() }}" alt=""
                onload="this.classList.add('is-loaded')" onerror="this.closest('.rd-cover')?.remove()"></figure>
        @endif
        <div class="rd-head-in">
            <div class="rd-kicks">
                <a href="{{ route('community.blog') }}" class="rd-crumb">Technician's Blog</a>
                @if ($post->category)
                    <span class="rd-dot" aria-hidden="true"></span>
                    <a href="{{ $catUrl }}" class="rd-cat">{{ $post->category }}</a>
                @endif
            </div>
            <h1 class="rd-title">{{ $post->title }}</h1>
            @if ($post->excerpt)
                <p class="rd-dek">{{ $post->excerpt }}</p>
            @endif
            {{-- No byline in the app: who wrote it is not shown (the owner, 2026-10-18). --}}
            <div class="rd-meta">
                @if ($post->publishedAt)
                    <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3M5 11h14M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>{{ $post->publishedAt->format('F j, Y') }}</span>
                @endif
                <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>{{ $minutes }} min read</span>
                {{-- How many have read it, once that says something (a "1 read" under a new article said nothing good). --}}
                @if ((int) $post->viewCount >= 20)
                    <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12C3.8 7.9 7.6 5 12 5s8.2 2.9 9.5 7c-1.3 4.1-5.1 7-9.5 7s-8.2-2.9-9.5-7z"/></svg>{{ number_format($post->viewCount) }} reads</span>
                @endif
                <button type="button" class="rd-share" data-rd-share aria-label="Share this article">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.7 10.7l6.6-3.4m-6.6 6l6.6 3.4M21 5a3 3 0 11-6 0 3 3 0 016 0zM9 12a3 3 0 11-6 0 3 3 0 016 0zm12 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span class="rd-share-l">Share</span>
                </button>
            </div>
        </div>
    </header>

    <div class="rd-main">
    <aside class="rd-side">
    {{-- Filled by the script below from the article's own sections (three or more). --}}
    <nav class="rd-toc" id="rdToc" aria-label="In this article" hidden>
        <details class="rd-toc-box">
            <summary>
                <svg class="rd-toc-ico" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/></svg>
                In this article <small id="rdTocN"></small>
                <svg class="rd-toc-chev" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/></svg>
            </summary>
            <ol id="rdTocList"></ol>
        </details>
    </nav>
    {{-- On a desk only: sharing and the way around, standing beside the words. --}}
    <div class="rd-side-card">
        <span class="rd-side-h">Share this article</span>
        <p>{{ $publicUrl ? 'The link opens the same article on anee.io, so a farmer without an account can read it too.' : 'Send it to a farmer who needs it.' }}</p>
        <button type="button" class="rd-share" data-rd-share>
            <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.7 10.7l6.6-3.4m-6.6 6l6.6 3.4M21 5a3 3 0 11-6 0 3 3 0 016 0zM9 12a3 3 0 11-6 0 3 3 0 016 0zm12 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            Share
        </button>
        @if ($post->category)
            <a href="{{ $catUrl }}" class="rd-end-cat">More in {{ $post->category }}</a>
        @endif
        <a href="{{ route('community.blog') }}" class="rd-side-all">
            <svg fill="none" stroke="currentColor" stroke-width="2.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 18l-6-6 6-6"/></svg>
            All articles
        </a>
    </div>
    </aside>

    {{-- An article is written by staff in a builder, not by a member in a
         comment box, so it goes through the wider list — the one that lets a
         picture, a pull quote and a section heading survive. --}}
    <div class="rd-body" id="rdBody">{!! \App\Support\CommunityText::articleHtml($post->body) !!}</div>

    <footer class="rd-end">
        <div class="rd-end-in">
            @if ($post->category)
                <a href="{{ $catUrl }}" class="rd-end-cat">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M3 12l9-9h8v8l-9 9-8-8z"/></svg>
                    More in {{ $post->category }}
                </a>
            @endif
            <button type="button" class="rd-share" data-rd-share>
                <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.7 10.7l6.6-3.4m-6.6 6l6.6 3.4M21 5a3 3 0 11-6 0 3 3 0 016 0zM9 12a3 3 0 11-6 0 3 3 0 016 0zm12 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                Share this article
            </button>
            @if ($publicUrl)
                <p class="rd-end-note">The link opens the same article on anee.io, so a farmer without an account can read it too.</p>
            @endif
        </div>
    </footer>
    </div>{{-- /.rd-main --}}
</article>

@if ($next->count())
    <section class="rd-next" aria-labelledby="rdNextH">
        <div class="rd-sec-head">
            <h2 id="rdNextH">{{ $post->category ? 'More in ' . $post->category : 'Read next' }}</h2>
            <a href="{{ $catUrl }}">See all</a>
        </div>
        <div class="blog-grid">
            @include('community.blog.partials.cards', ['posts' => $next])
        </div>
    </section>
@endif

{{-- Comments --}}
<section id="blogComments" aria-labelledby="rdTalkH">
    <div class="rd-sec-head">
        <h2 id="rdTalkH">Comments<span class="rd-talk-n" id="blogCommentCount">{{ $comments->count() }}</span></h2>
    </div>

    @unless (\App\Support\WorkerContext::canUseCommunity())
        {{-- Reading took no switch. A comment goes out under the person's own name, so this is the moment it asks. --}}
        <div class="card rd-compose mb-4">
            <p class="text-sm text-gray-600">A comment goes out under your own name, so it comes from your own account.</p>
            <button type="button" class="btn btn-white btn-sm mt-2" data-wcs-open="{{ route('community.blog.show', ['id' => $post->id], false) }}#blogComments">Switch to comment</button>
        </div>
    @else
    <div class="card rd-compose mb-4 emoji-scope">
        <textarea id="blogCommentInput" class="form-textarea" rows="3" maxlength="5000" placeholder="Ask a question or share what worked on your farm…"></textarea>

        <div id="blogAttach" class="hidden mt-2">
            <div class="flex items-center gap-2">
                <img id="blogAttachThumb" alt="" class="w-16 h-16 object-cover rounded-lg border border-gray-100">
                <button type="button" id="blogAttachRemove" class="text-xs font-semibold text-gray-400 hover:text-red-500">✕ Remove photo</button>
            </div>
        </div>

        <div class="flex items-center justify-between gap-2 mt-2">
            <div class="flex items-center gap-1">
                <button type="button" class="btn btn-white btn-sm js-emoji-btn" data-target="blogCommentInput" title="Add emoji" aria-label="Add emoji">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </button>
                <label class="btn btn-white btn-sm cursor-pointer mb-0" title="Add a photo">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <input type="file" id="blogCommentImage" accept="image/jpeg,image/png,image/webp" class="hidden">
                </label>
            </div>
            <button type="button" id="blogCommentSend" class="btn btn-primary btn-sm">Post comment</button>
        </div>
    </div>
    @endunless

    <div id="blogCommentList" class="space-y-3">
        @forelse ($comments as $comment)
            @include('community.blog.partials.comment', ['comment' => $comment])
        @empty
            <p class="text-sm text-gray-400 text-center py-4" id="blogNoComments">Be the first to comment.</p>
        @endforelse
    </div>
</section>

</div>{{-- /plaza-center --}}
@if ($rdRail)
    <aside class="plaza-side plaza-side-right">
        {{-- The rail is the reader's own chats and feed, which belong to their own account. --}}
        @include('community.partials.plaza-rail', ['rail' => ['posts', 'chats', 'discussions']])
    </aside>
@endif
</div>{{-- /plaza-shell --}}
@endsection

@push('scripts')
@include('community.partials.emoji-js')
@include('community.partials.react-js')
@include('community.partials.lightbox-js')
@include('community.partials.comment-tools-js')
<script>
/* The reading page: the bar, the sections list, the tables, the questions and sharing. */
(function reader() {
    const body = document.getElementById('rdBody');
    const article = document.getElementById('rdArticle');
    if (!body || !article) return;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // How far through the article: a thin bar under the app bar.
    const bar = document.getElementById('rdBar');
    let ticking = false;
    let onScroll = null;   // the parts list hangs its own work here
    const paintBar = () => {
        ticking = false;
        const r = article.getBoundingClientRect();
        const total = r.height - window.innerHeight * 0.6;
        const done = Math.min(1, Math.max(0, -r.top / Math.max(1, total)));
        if (bar) bar.style.transform = 'scaleX(' + done.toFixed(4) + ')';
        if (onScroll) onScroll();
    };

    // A news story's source line and its "Read the full report" button become one quiet card (2026-12-02).
    body.querySelectorAll('p').forEach((p) => {
        if (p.querySelector(':scope > a.a-btn.a-out') && p.querySelector(':scope > strong:first-child, :scope > b:first-child')) p.classList.add('rd-src');
    });
    // One divider between stories, none where a new part starts (its heading starts it) or at the very end.
    body.querySelectorAll('hr').forEach((hr) => {
        const n = hr.nextElementSibling;
        if (!n || n.tagName === 'H2' || n.tagName === 'HR') hr.remove();
    });
    // The sources at the foot: a quiet, smaller list under a line, not twelve green numbered rounds.
    body.querySelectorAll('p').forEach((p) => {
        const b = p.firstElementChild;
        if (!b || p.children.length !== 1 || !/^(B|STRONG)$/.test(b.tagName) || p.textContent.trim() !== b.textContent.trim()) return;
        if (!/^(sources?|mga pinagkunan|pinagkunan|references?)$/i.test(b.textContent.trim())) return;
        const list = p.nextElementSibling;
        if (!list || !/^(OL|UL)$/.test(list.tagName)) return;
        p.classList.add('rd-sources-h');
        list.classList.add('rd-sources');
    });
    window.addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(paintBar); } }, { passive: true });
    window.addEventListener('resize', paintBar);
    paintBar();

    // A line that is only a bold label ("Sources", "Read next") starts the closing matter, not an answer.
    const isLabel = (el) => el.tagName === 'P' && el.children.length === 1 && /^(B|STRONG)$/.test(el.firstElementChild.tagName)
        && el.textContent.trim() === el.firstElementChild.textContent.trim();
    // Where an answer stops: the next heading, a divider, a note (the "Read next" box) or a label line. The last
    // question used to swallow the article's "Read next" box and its sources (2026-12-02).
    const endsAnswer = (el) => /^H[234]$/.test(el.tagName) || el.tagName === 'HR' || el.classList.contains('a-note') || isLabel(el);

    // Questions under a questions section open on a tap: each h4 and the words after it.
    body.querySelectorAll('h2').forEach((h2) => {
        if (!/question|faq|tanong/i.test(h2.textContent)) return;
        let el = h2.nextElementSibling;
        while (el && el.tagName !== 'H2') {
            const next = el.nextElementSibling;
            if (el.tagName === 'H4') {
                const qa = document.createElement('details');
                qa.className = 'rd-qa';
                const sum = document.createElement('summary');
                sum.textContent = el.textContent;
                sum.appendChild(document.createElement('i'));
                const ans = document.createElement('div');
                let a = el.nextElementSibling;
                while (a && !endsAnswer(a)) {
                    const n = a.nextElementSibling;
                    ans.appendChild(a);
                    a = n;
                }
                qa.append(sum, ans);
                el.replaceWith(qa);
                el = a;
                continue;
            }
            el = next;
        }
    });

    // A numbered list that writes its own numbers ("1. Choose a variety") keeps them, with no second number drawn.
    body.querySelectorAll('ol').forEach((ol) => {
        const items = [...ol.children].filter((li) => li.tagName === 'LI');
        if (items.length && items.every((li) => /^\s*\d+[.)]\s/.test(li.textContent))) ol.classList.add('is-own');
    });

    // A table of three columns or more becomes a card per row on a phone.
    body.querySelectorAll('.a-table').forEach((wrap) => {
        const heads = [...wrap.querySelectorAll('thead th')].map((th) => th.textContent.trim());
        if (heads.length < 3) return;
        wrap.querySelectorAll('tbody tr').forEach((tr) => {
            [...tr.children].forEach((td, i) => td.setAttribute('data-label', heads[i] || ''));
        });
        wrap.classList.add('is-stack');
    });

    // "In this article": the sections, when there are three or more.
    const heads = [...body.querySelectorAll('h2')].filter((h) => h.textContent.trim() !== '');
    const toc = document.getElementById('rdToc');
    if (toc && heads.length >= 3) {
        const list = document.getElementById('rdTocList');
        const used = {};
        heads.forEach((h, i) => {
            let id = 'rd-' + (h.textContent.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60) || 'part');
            if (used[id]) id += '-' + i;
            used[id] = true;
            h.id = id;
            const li = document.createElement('li');
            const a = document.createElement('a');
            a.href = '#' + id;
            a.textContent = h.textContent.trim();
            a.addEventListener('click', (e) => {
                e.preventDefault();
                h.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
                try { history.replaceState(null, '', '#' + id); } catch (_) {}
            });
            li.appendChild(a);
            list.appendChild(li);
        });
        document.getElementById('rdTocN').textContent = '· ' + heads.length + ' parts';
        toc.hidden = false;
        // Open on a desk, folded on a phone (the words come first there).
        if (window.matchMedia('(min-width: 1024px)').matches) toc.querySelector('details').open = true;

        // Each part says which part it is, over its heading.
        heads.forEach((h, i) => { h.dataset.part = 'Part ' + (i + 1) + ' of ' + heads.length; });

        // The same list in a window, for the bar over the tab bar on a phone. A tap closes the window, then glides.
        const sheetList = document.getElementById('rdSheetList');
        heads.forEach((h) => {
            const li = document.createElement('li');
            const a = document.createElement('a');
            a.href = '#' + h.id;
            a.textContent = h.textContent.trim();
            a.addEventListener('click', (e) => {
                e.preventDefault();
                window.closeSheet?.('rdTocSheet');
                setTimeout(() => {
                    h.scrollIntoView({ behavior: still ? 'auto' : 'smooth', block: 'start' });
                    try { history.replaceState(null, '', '#' + h.id); } catch (_) {}
                }, 280);
            });
            li.appendChild(a);
            sheetList.appendChild(li);
        });

        // The part being read: the last heading above a third of the screen. Marked in both lists and named on the
        // bar, which shows once the list at the top has gone by and hides again where the article ends.
        const links = [...list.querySelectorAll('a')];
        const sheetLinks = [...sheetList.querySelectorAll('a')];
        const dock = document.getElementById('rdDock');
        const dockN = document.getElementById('rdDockN');
        const dockT = document.getElementById('rdDockT');
        const end = article.querySelector('.rd-end');
        dock.hidden = false;
        let cur = -2;
        onScroll = () => {
            const line = window.innerHeight * 0.33;
            let i = -1;
            heads.forEach((h, j) => { if (h.getBoundingClientRect().top < line) i = j; });
            if (i !== cur) {
                cur = i;
                links.forEach((l, j) => l.classList.toggle('is-here', j === i));
                sheetLinks.forEach((l, j) => l.classList.toggle('is-here', j === i));
                dockN.textContent = i < 0 ? 'In this article' : 'Part ' + (i + 1) + ' of ' + heads.length;
                dockT.textContent = i < 0 ? heads.length + ' parts' : heads[i].textContent.trim();
                dockT.classList.remove('is-swap'); void dockT.offsetWidth; dockT.classList.add('is-swap');
            }
            const past = toc.getBoundingClientRect().bottom < 0;
            const atEnd = end ? end.getBoundingClientRect().top < window.innerHeight * 0.92 : false;
            dock.classList.toggle('is-on', past && !atEnd);
        };
        paintBar();
    }

    // Share: the phone's own share sheet, else the link copied.
    const shareUrl = @json($shareUrl);
    const shareTitle = @json($post->title);
    document.querySelectorAll('[data-rd-share]').forEach((btn) => btn.addEventListener('click', async () => {
        if (navigator.share) {
            try { await navigator.share({ title: shareTitle, url: shareUrl }); return; } catch (e) { if (e && e.name === 'AbortError') return; }
        }
        try {
            await navigator.clipboard.writeText(shareUrl);
            window.toast?.('Link copied. Paste it in a chat or a post.');
        } catch (_) {
            window.prompt?.('Copy this link', shareUrl);
        }
    }));
})();

(function blogComments() {
    const $ = (id) => document.getElementById(id);
    const input = $('blogCommentInput');
    if (!input) return;   // in a farm the page reads, and the box is an offer to switch
    const fileInput = $('blogCommentImage');
    const attach = $('blogAttach');
    const attachThumb = $('blogAttachThumb');
    const SEND_URL = @json(route('community.blog.comment', ['id' => $post->id]));

    const clearAttach = () => {
        fileInput.value = '';
        attach.classList.add('hidden');
        if (attachThumb.src) { try { URL.revokeObjectURL(attachThumb.src); } catch (_) {} attachThumb.removeAttribute('src'); }
    };
    fileInput.addEventListener('change', () => {
        const f = fileInput.files[0];
        if (f) { attachThumb.src = URL.createObjectURL(f); attach.classList.remove('hidden'); }
        else clearAttach();
    });
    $('blogAttachRemove').addEventListener('click', clearAttach);

    $('blogCommentSend').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        const body = input.value.trim();
        const file = fileInput.files[0];
        if (!body && !file) { window.toast && toast('Write a comment or add a photo.', 'error'); return; }
        const prevHtml = btn.innerHTML;
        btn.disabled = true;
        btn.classList.add('is-sending');
        btn.innerHTML = '<span class="inline-flex items-center gap-1.5"><svg class="w-4 h-4 plaza-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.4" stroke-opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>Posting…</span>';
        try {
            const fd = new FormData();
            if (body) fd.append('body', body);
            if (file) fd.append('image', file);
            const res = await window.api(SEND_URL, { method: 'POST', body: fd });
            $('blogNoComments')?.remove();
            $('blogCommentList').insertAdjacentHTML('afterbegin', res.data.html);
            window.plazaCommentFx?.animateIn($('blogCommentList').firstElementChild);
            input.value = '';
            clearAttach();
            const c = $('blogCommentCount');
            const n = $('blogCommentList').querySelectorAll('[data-blog-comment]').length;
            if (c) c.textContent = n;
            window.toast && toast('Comment posted.');
        } catch (err) {
            window.toast && toast(err.message, 'error');
        } finally {
            btn.disabled = false;
            btn.classList.remove('is-sending');
            btn.innerHTML = prevHtml;
        }
    });
})();
</script>
@endpush
