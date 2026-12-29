{{-- The ad networks' tags (App\Support\AdTags): a page view everywhere this
     is included. The Meta Pixel moved to partials.meta-pixel (2026-12-16, MetaAds): every public page draws it from
     the layout, with event ids the Conversions API shares; this draws the Google tag only. $signedUp: the signup form was sent (the inbox page), a lead.
     $registered: the email was confirmed, the registration finished, reported as
     the conversion (2026-11-19, the owner: "registration is not yet complete if
     email is not yet verified"); the layouts include it on the page after the link.
     Ids are validated to digits and letters before they reach this page. --}}
@php
    $adIds = \App\Support\AdTags::ids();
    $signedUp = $signedUp ?? false;
    $registered = $registered ?? false;
    // The Google tag to load: the one set, or the Ads account a conversion goes to.
    $gTag = $adIds['googleTag'] ?: \Illuminate\Support\Str::before($adIds['googleAdsSendTo'], '/');
    $awTag = $adIds['googleAdsSendTo'] !== '' ? \Illuminate\Support\Str::before($adIds['googleAdsSendTo'], '/') : '';
@endphp
@if ($gTag !== '')
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $gTag }}"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
{{-- partials.site-analytics already configured this id: a second config would count the page view twice. --}}
@if (! (\App\Support\SiteAnalytics::on() && $gTag === \App\Support\SiteTags::measurement())) gtag('config', '{{ $gTag }}'); @endif

@if ($awTag !== '' && $awTag !== $gTag) gtag('config', '{{ $awTag }}'); @endif
@if ($signedUp)
gtag('event', 'sign_up', { method: 'email' });
@endif
@if ($registered && $adIds['googleAdsSendTo'] !== '') gtag('event', 'conversion', { send_to: '{{ $adIds['googleAdsSendTo'] }}' }); @endif
</script>
@endif
