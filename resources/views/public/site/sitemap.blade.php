{!! '<' . '?xml version="1.0" encoding="UTF-8"?' . '>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">
@foreach ($urls as $u)
    <url>
        <loc>{{ $u['loc'] }}</loc>
@if ($u['lastmod'])
        <lastmod>{{ $u['lastmod'] }}</lastmod>
@endif
@if (! empty($u['video']))
        <video:video>
            <video:thumbnail_loc>{{ $u['video']['thumbnail'] }}</video:thumbnail_loc>
            <video:title>{{ $u['video']['title'] }}</video:title>
            <video:description>{{ $u['video']['description'] }}</video:description>
            <video:content_loc>{{ $u['video']['content'] }}</video:content_loc>
            <video:duration>{{ $u['video']['duration'] }}</video:duration>
@if ($u['video']['published'])
            <video:publication_date>{{ $u['video']['published'] }}</video:publication_date>
@endif
            <video:family_friendly>yes</video:family_friendly>
            <video:live>no</video:live>
        </video:video>
@endif
    </url>
@endforeach
</urlset>
