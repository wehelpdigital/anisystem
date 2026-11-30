@once
{{-- WHAT AN ARTICLE LOOKS LIKE (2026-12-01, the owner: "can you make the blog page better? meaning looking better?").

     On a phone a tidy row: a rounded photo beside the words, so a screen holds five or six articles instead of one
     and a half. From 640px up a card: the photo on top, the words under it, as many to a row as fit. Each category
     keeps its own colour on every card it is on (bl-hue-N from the category's name), so a reader learns to spot the
     news from the guides at a glance. The page's newest article can be drawn large (.is-feature, the blog page only).

     Shared by the blog page, the article page's "More in" list and the dashboard's Blog window, so an article looks
     the same wherever it is met. --}}
<style>
    .blog-grid { display:grid; grid-template-columns:minmax(0, 1fr); gap:.6rem; }
    @media (min-width:640px) { .blog-grid { grid-template-columns:repeat(auto-fill, minmax(15rem, 1fr)); gap:1rem; } }

    .blog-card { position:relative; display:flex; align-items:center; min-width:0; overflow:hidden; isolation:isolate;
        border-radius:1rem; background:var(--color-white); border:1px solid var(--color-gray-200);
        box-shadow:0 1px 2px rgb(16 24 8 / .04), 0 12px 26px -24px rgb(16 24 8 / .55);
        color:inherit; text-decoration:none; --bl:#3f7a22; --bl-soft:#edf6e5;
        transition:transform .32s cubic-bezier(.22,1,.36,1), box-shadow .32s cubic-bezier(.22,1,.36,1), border-color .32s cubic-bezier(.22,1,.36,1); }
    .blog-card:hover { transform:translateY(-2px); border-color:var(--color-gray-300);
        box-shadow:0 2px 4px rgb(16 24 8 / .05), 0 20px 36px -24px rgb(16 24 8 / .5); }
    .blog-card:active { transform:translateY(0) scale(.99); }
    .blog-card:focus-visible { outline:2px solid var(--color-brand-500); outline-offset:2px; }
    html.dark .blog-card { border-color:#26331b; box-shadow:none; }
    html.dark .blog-card:hover { border-color:#3a4d29; }

    /* A category's colour, the same on every card it is on. */
    .bl-hue-1 { --bl:#1d4ed8; --bl-soft:#e8efff; }
    .bl-hue-2 { --bl:#b45309; --bl-soft:#fdf1e1; }
    .bl-hue-3 { --bl:#0f766e; --bl-soft:#e1f4f1; }
    .bl-hue-4 { --bl:#7c3aed; --bl-soft:#f1eafe; }
    .bl-hue-5 { --bl:#be185d; --bl-soft:#fce8f1; }
    html.dark .blog-card { --bl:#9fd27a; --bl-soft:#1b2813; }
    html.dark .bl-hue-1 { --bl:#93b4ff; --bl-soft:#16203a; }
    html.dark .bl-hue-2 { --bl:#f2b766; --bl-soft:#2d2112; }
    html.dark .bl-hue-3 { --bl:#6fd3c6; --bl-soft:#10292a; }
    html.dark .bl-hue-4 { --bl:#c4a6ff; --bl-soft:#231a38; }
    html.dark .bl-hue-5 { --bl:#f39bc4; --bl-soft:#2f1624; }

    /* The photo: a rounded square on a phone, the top of the card from 640px. */
    .blog-cover { position:relative; flex:none; align-self:center; width:5.75rem; height:5.75rem; margin:.6rem 0 .6rem .6rem;
        border-radius:.8rem; overflow:hidden; background:linear-gradient(135deg, var(--bl-soft), var(--color-gray-50)); }
    .blog-cover img { width:100%; height:100%; object-fit:cover; opacity:0; transition:opacity .28s ease; }
    .blog-cover img.is-loaded { opacity:1; }
    /* A story with several covers stacks them and shows one at a time: the page drifts through them on its own clock
       (crossfade) and a thumb slides them left or right (the prep/out classes give the slide its direction). */
    .blog-cover img.bc-img { position:absolute; inset:0; opacity:0;
        transition:opacity .7s cubic-bezier(.22,1,.36,1), transform .5s cubic-bezier(.22,1,.36,1), scale .6s cubic-bezier(.22,1,.36,1); }
    .blog-cover img.bc-img.is-on.is-loaded { opacity:1; }
    .blog-cover img.bc-prep-l { transform:translateX(-32%); transition:none; }
    .blog-cover img.bc-prep-r { transform:translateX(32%); transition:none; }
    .blog-cover img.bc-img.is-on { transform:translateX(0); }
    .blog-cover img.bc-out-l { transform:translateX(-32%); }
    .blog-cover img.bc-out-r { transform:translateX(32%); }
    .blog-cover[data-covers] { touch-action:pan-y; }
    .blog-card:hover .blog-cover img.bc-img { scale:1.045; }
    /* Covers fade up out of a shimmer instead of popping in; a 404 just leaves the category's soft colour. */
    .blog-cover:has(img)::before { content:''; position:absolute; inset:0; z-index:1; pointer-events:none;
        background:linear-gradient(100deg, rgba(255,255,255,0) 20%, rgba(255,255,255,.5) 50%, rgba(255,255,255,0) 80%);
        background-size:220% 100%; animation:blogShimmer 1.15s linear infinite; }
    .blog-cover:has(img.is-loaded)::before, .blog-cover:not(:has(img))::before { display:none; }
    @keyframes blogShimmer { from { background-position:220% 0; } to { background-position:-220% 0; } }
    .blog-cover-fallback { width:100%; height:100%; display:flex; align-items:center; justify-content:center; font-size:1.8rem; }
    /* "Newest" on the big card's photo. */
    .blog-flag { position:absolute; top:.6rem; left:.6rem; z-index:2; padding:.22rem .55rem; border-radius:999px;
        font-size:.66rem; font-weight:800; letter-spacing:.02em; color:#3d2e00; background:#f5c518;
        box-shadow:0 6px 14px -8px rgb(0 0 0 / .55); }

    .blog-body { flex:1 1 auto; min-width:0; display:flex; flex-direction:column; gap:.22rem; padding:.65rem .85rem .65rem .8rem; }
    .blog-kicker { display:flex; align-items:center; gap:.4rem; min-width:0; font-size:.64rem; font-weight:800;
        letter-spacing:.06em; text-transform:uppercase; color:var(--bl); }
    .blog-kicker > span:first-child { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .blog-new { flex:none; padding:.12rem .4rem; border-radius:999px; font-size:.6rem; letter-spacing:.03em;
        color:#3d2e00; background:#fde68a; }
    html.dark .blog-new { color:#fde68a; background:rgb(245 197 24 / .18); }
    .blog-title { font-family:var(--font-heading); font-weight:700; font-size:.92rem; line-height:1.28; color:var(--color-gray-900);
        display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:3; overflow:hidden;
        transition:color .28s cubic-bezier(.22,1,.36,1); }
    .blog-card:hover .blog-title { color:var(--color-brand-800, #2d5016); }
    html.dark .blog-card:hover .blog-title { color:#cfe6b8; }
    .blog-excerpt { display:none; font-size:.8rem; line-height:1.5; color:var(--color-gray-500);
        -webkit-box-orient:vertical; -webkit-line-clamp:2; overflow:hidden; }
    .blog-meta { display:flex; flex-wrap:wrap; align-items:center; gap:.1rem 0; font-size:.7rem; font-weight:600; color:var(--color-gray-400); }
    .blog-meta > span { display:inline-flex; align-items:center; gap:.25rem; }
    .blog-meta > span + span::before { content:''; width:3px; height:3px; margin:0 .45rem; border-radius:999px; background:currentColor; opacity:.6; }
    .blog-meta svg { width:.8rem; height:.8rem; }

    @media (min-width:640px) {
        .blog-card { flex-direction:column; align-items:stretch; }
        .blog-cover { align-self:stretch; width:auto; height:auto; aspect-ratio:16 / 10; margin:0; border-radius:0; }
        .blog-body { flex:1 1 auto; gap:.35rem; padding:.85rem 1rem 1rem; }
        .blog-title { font-size:1rem; }
        .blog-excerpt { display:-webkit-box; }
        .blog-meta { margin-top:auto; padding-top:.3rem; }
    }

    /* THE NEWEST, LARGE (the blog page's first card). On a phone the photo across the top; on a tablet the photo
       beside the words across the row; on a desk two columns wide and two rows tall, with two cards stacked beside it. */
    .blog-card.is-feature { flex-direction:column; align-items:stretch; }
    .blog-card.is-feature .blog-cover { align-self:stretch; width:auto; height:auto; aspect-ratio:16 / 9; margin:0; border-radius:0; }
    .blog-card.is-feature .blog-body { padding:.85rem 1rem 1rem; gap:.35rem; }
    .blog-card.is-feature .blog-title { font-size:1.15rem; line-height:1.25; }
    .blog-card.is-feature .blog-excerpt { display:-webkit-box; -webkit-line-clamp:3; font-size:.83rem; }
    @media (min-width:640px) and (max-width:1023.98px) {
        .blog-card.is-feature { grid-column:1 / -1; flex-direction:row; }
        .blog-card.is-feature .blog-cover { flex:0 0 56%; aspect-ratio:auto; min-height:15rem; }
        .blog-card.is-feature .blog-body { justify-content:center; padding:1.25rem 1.4rem; }
        .blog-card.is-feature .blog-title { font-size:1.3rem; -webkit-line-clamp:4; }
        .blog-card.is-feature .blog-meta { margin-top:.4rem; }
    }
    @media (min-width:1024px) {
        .blog-card.is-feature { grid-column:span 2; grid-row:span 2; }
        .blog-card.is-feature .blog-cover { flex:1 1 auto; aspect-ratio:auto; min-height:16rem; }
        .blog-card.is-feature .blog-body { flex:none; padding:1.1rem 1.3rem 1.25rem; }
        .blog-card.is-feature .blog-title { font-size:1.4rem; }
        .blog-card.is-feature .blog-excerpt { font-size:.86rem; }
        .blog-card.is-feature .blog-meta { margin-top:.2rem; }
    }

    @media (prefers-reduced-motion: reduce) {
        .blog-card, .blog-title { transition:none; }
        .blog-card:hover { transform:none; }
        .blog-cover .bc-img { transition:opacity .3s ease; transform:none !important; scale:none !important; }
        .blog-cover:has(img)::before { animation:none; background:rgb(255 255 255 / .25); }
    }
</style>
@endonce
