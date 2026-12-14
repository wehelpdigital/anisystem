{{-- The members' gate (2026-10-14): the rest of a field guide, in the page
     for search engines and blurred for a guest, under an invitation to
     register for free. Needs $page and $gated (the blocks behind the gate,
     keys kept so their heading anchors match the contents). The words say
     what registering opens, never that a tool is free. See
     App\Support\ContentGate. --}}
@php
    $G = \App\Support\ContentGate::class;
    $tl = ($page->lang ?? '') === 'tl';
    $name = \App\Support\SitePages::shortTitle($page);
    // A pest, a disease, a weed or a variety by its plain name; null on a
    // guide about many of them.
    $subject = $G::subject($page);
    // Since 2026-12-15 (no free plan) the card below sells the plan that opens the page; these words say what the
    // page holds. A news roundup is 'roundups' (ContentGate::gateSection).
    $gateSection = $gateSection ?? $page->section;
    $plus = true;
    $guide = 'Read the whole guide: ';
    [$title, $lead] = $tl ? ['Basahin ang buong gabay', null] : match ($gateSection) {
        'crop-varieties', 'rice-varieties' => $subject
            ? ['See how ' . $subject . ' will do on your farm', 'Its full record: how it yields, its strengths and weaknesses against pests, diseases and the weather, and whether it fits your farm, your season and your soil.']
            : ['See the varieties that fit your farm', 'Compare every variety, its strengths and weaknesses, and how it will do on your farm, in your season and your soil.'],
        'pests' => $subject
            ? ['Stop ' . $subject . ' from costing you the harvest', $guide . 'how to be sure it is this pest, the damage it does, how to stop it and what to spray.']
            : ['Read the whole guide and protect your harvest', $guide . 'how to tell the pests apart, the damage they do, how to stop them and what to spray.'],
        'diseases' => $subject
            ? ['Stop the spread of ' . $subject, $guide . 'how to tell it from look alikes, what makes it spread, how to control it and what to spray.']
            : ['Read the whole guide and keep your crop healthy', $guide . 'how to tell the diseases apart, what makes them spread, how to control them and what to spray.'],
        'weeds' => $subject
            ? ['Get ' . $subject . ' out of your field', $guide . 'how to tell it from your crop, why it hurts, and what to do and spray at every age of your crop.']
            : ['Read the whole guide and keep your field clean', $guide . 'how to tell the weeds apart, why they hurt, and what to do and spray at every age of your crop.'],
        'nutrient-deficiencies' => ['Find the missing nutrient and fix it', $guide . 'how to tell each deficiency from look alikes, how to be sure, what to apply and the fertilizers sold here.'],
        'land-preparation' => ['Get every step of ' . \Illuminate\Support\Str::lower($name) . ' right', 'Read every step, then date each one on your own calendar, counted back from your planting day.'],
        'how-to-plant' => ['See every step of planting it the traditional way', 'Every step with its day, the spacing, water and fertilizer, the common mistakes and what to change for a higher yield.'],
        'nutrients' => ['Feed your crop right', 'What this nutrient does, the days your crop needs it most, and how to feed it right.'],
        'roundups' => ['Read the whole roundup', 'The farm news, prices and weather that matter to your crop, and what each one means for your farm.'],
        'crops' => ['Read the whole guide to ' . $name, 'The whole guide, with every task dated from your own planting day.'],
        default => ['Read the whole guide', null],
    };
@endphp
@php
    // The real words behind the wall go only to a proven search or AI crawler (2026-11-16, the owner: "user can
    // easily read it"); a visitor gets the same shapes with the letters swapped, under the same blur.
    $real = \App\Support\Crawler::trusted();
    $shown = $real ? $gated : $G::veil($gated, $page->section . '/' . $page->slug);
@endphp
@include('public.site.partials.content-gate-assets')
<div class="sp-gate">
    <div class="sp-gated" id="spGated" @unless ($real) aria-hidden="true" translate="no" @endunless>
        @include('public.site.blocks', ['blocks' => $shown])
    </div>
    @include('public.site.partials.content-gate-card', [
        'tl' => $tl,
        'plus' => $plus,
        'here' => '/' . $page->section . '/' . $page->slug,
        'gateSection' => $gateSection,
        'title' => $title,
        'lead' => $lead,
    ])
</div>
