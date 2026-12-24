{{-- Ownership proofs the outside services read from the public site's <head>
     (the public layout, and the bare redirect at the root, which Facebook
     reads as "the home page"). Set in the mother app, SEO Manager > Settings >
     Analytics and search verification (App\Support\SiteTags): Google Search
     Console, Bing, Yandex, Pinterest, Facebook and any other pasted tag. --}}
@foreach (\App\Support\SiteTags::verification() as [$vAttr, $vName, $vContent])
<meta {{ $vAttr === 'property' ? 'property' : 'name' }}="{{ $vName }}" content="{{ $vContent }}" />
@endforeach
