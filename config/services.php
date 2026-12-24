<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    /*
     * Resend — how this app's mail actually leaves the building.
     *
     * RESEND_KEY is the name the owner put in the environment; RESEND_API_KEY
     * is the name Laravel's own resend mailer looks for. Both are read so the
     * key only has to be set once, whichever name it was set under.
     *
     * `from` MUST be an address on a domain verified in the Resend dashboard.
     * The sandbox sender onboarding@resend.dev is accepted by the API but
     * only DELIVERED to the address that owns the key — good enough to prove
     * the wiring, useless for writing to a farmer.
     */
    'resend' => [
        'key' => env('RESEND_KEY', env('RESEND_API_KEY')),
        /* The app's own address by default. The sandbox sender it used to
           fall back to (onboarding@resend.dev) delivers only to the Resend
           account's owner, so a host that forgot RESEND_FROM silently sent
           nothing to anybody -- the day of the move, every confirmation
           and reset mail came back "You can only send testing emails to your
           own email address". anee.io is a verified domain now. */
        'from' => env('RESEND_FROM', 'anee.io <anee@anee.io>'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
     * "Continue with Google" on the login and signup pages. Create an OAuth
     * client (type: Web application) in Google Cloud Console, add
     * <app-url>/auth/google/callback to its authorised redirect URIs, and
     * put the id + secret in the environment. With no client id the buttons
     * simply do not render — email signup keeps working on its own.
     */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    // Google Analytics on the public site (App\Support\SiteAnalytics): the live address only. The container and the
    // measurement id are set in the mother (SEO Manager > Settings, App\Support\SiteTags); these two hold until it saves.
    'analytics' => [
        'container' => env('ANALYTICS_CONTAINER', 'GTM-NSBBVB84'),
        'measurement' => env('ANALYTICS_MEASUREMENT', 'G-373SEEW76Y'),
        // Set on the live server only: the events told from the server stay off without it.
        'api_secret' => env('ANALYTICS_API_SECRET'),
        'hosts' => explode(',', (string) env('ANALYTICS_HOSTS', 'anee.io,www.anee.io')),
    ],

    // Meta's Conversions API (App\Support\MetaAds). The Pixel id is the mother's (Landing page > tracking); the token is
    // set on the live server only, so nothing is sent from a local copy or a test server.
    'meta' => [
        // Normally blank: the mother's Landing page settings hold the Pixel id. Set only to override it here.
        'pixel' => env('META_PIXEL_ID'),
        'capi_token' => env('META_CAPI_TOKEN'),
        // Events Manager > Test events: while set, every event goes there instead of the ads' data.
        'test_code' => env('META_TEST_EVENT_CODE'),
        'graph' => env('META_GRAPH_VERSION', 'v26.0'),
    ],

    // Community GIF search. The key stays server-side; the app proxies searches.
    'giphy' => [
        'key' => env('GIPHY_API_KEY'),
    ],

    // ffmpeg / ffprobe binaries for compressing uploaded/recorded videos.
    'ffmpeg' => [
        'bin' => env('FFMPEG_BIN', 'ffmpeg'),
        'ffprobe' => env('FFPROBE_BIN', 'ffprobe'),
    ],

    // LiveKit — realtime audio/video calls in the Collab Room. `url` is the
    // wss:// server; `key`/`secret` sign short-lived join tokens server-side.
    // Google Maps JS API — powers the Collab Room map tab. Needs a key with
    // the Maps JavaScript API enabled (billing on, generous free tier).
    'google_maps' => [
        'key' => env('GOOGLE_MAPS_KEY'),
        // A Map ID makes a map a vector one, which turns with two fingers like
        // the Google Maps app (Satellite Analysis, 2026-10-07). Google's
        // DEMO_MAP_ID works until one is made in the Cloud console.
        'map_id' => env('GOOGLE_MAPS_MAP_ID', 'DEMO_MAP_ID'),
    ],

    'livekit' => [
        'url' => env('LIVEKIT_URL'),
        'key' => env('LIVEKIT_API_KEY'),
        'secret' => env('LIVEKIT_API_SECRET'),
    ],

    // Reoon Email Verifier: checks the email a visitor gives to open the
    // free tools on /weeds, /pests and /diseases before it joins the list.
    // Blank key = no check (the address is only checked for its form).
    'reoon' => [
        'key' => (string) env('REOON', ''),
    ],

    // The quick model for the house's simple writing (App\Models\AiSetting::fast); blank = the provider's default quick model.
    'ai_fast_model' => (string) env('AI_FAST_MODEL', ''),
    // The cheapest model, for the system's own checks (AiSetting::cheap()).
    'ai_cheap_model' => (string) env('AI_CHEAP_MODEL', ''),

    // The owner's own Claude (2026-10-27): the daily farm news reading (App\Models\AiSetting::newsReader), and
    // since that evening every AI ask first, Gemini when it cannot answer (App\Support\ClaudeFirst).
    // The key can instead be kept encrypted on the shared settings shelf: `php artisan news:claude-key`.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'news_model' => env('ANTHROPIC_NEWS_MODEL'),
        // The model for whatever answers a person; blank = ClaudeFirst::MAIN.
        'model' => env('ANTHROPIC_MODEL'),
    ],

    // The field health service (services/field-health, FastAPI + Google Earth
    // Engine): Sentinel-2 NDVI and Sentinel-1 radar for Satellite Analysis,
    // and storm tracks for Satellite Weather. Blank url = not connected yet.
    'field_health' => [
        'url' => rtrim((string) env('FIELD_HEALTH_URL', ''), '/'),
        'token' => (string) env('FIELD_HEALTH_TOKEN', ''),
        // Without Earth Engine, read the same Sentinel pictures from Microsoft's
        // Planetary Computer (App\Services\PlanetarySatellite); false turns it off.
        'planetary' => (bool) env('FIELD_HEALTH_PLANETARY', true),
        // The daily tile batch (services/field-health/batch.py) writes static
        // PNG tiles to a Cloud Storage bucket with Cloudflare in front; when
        // this is set, saved reports read their map tiles from there.
        'tiles_cdn' => rtrim((string) env('FIELD_TILES_CDN', ''), '/'),
    ],

    // OpenWeatherMap: the cloud and rain map tiles on Satellite Weather.
    'openweather' => [
        'key' => (string) env('OPENWEATHER', ''),
    ],

];
