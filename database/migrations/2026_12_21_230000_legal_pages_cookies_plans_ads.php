<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Cookie, Privacy and About pages say what is true today (2026-12-21).
 *
 *   cookies  names Meta's cookies (the page still said "We do not use social media tracking pixels"), our own visit
 *            count (anee_vid), the offer clock and the other small cookies, and that members see no ads
 *   privacy  our own list of the pages opened before a sign up, no ads for members, and what happens to the records
 *            when a plan ends, with no free plan to fall back on
 *   about    no "Start free with Libre", and no Crop Protocol among Anee's analyses
 *
 * Each line changes only where its old words still stand exactly once, so anything the owner wrote in the mother app
 * stays. resources/views/legal/defaults/*.html say the same. The Terms are not touched here.
 */
return new class extends Migration
{
    /** slug => [[old words (or a list of ways they were written), new words], ...]; "\n" in the new words becomes the page's own line ending. */
    public static function changes(): array
    {
        $ga = '<li><strong>Google Maps:</strong> the maps inside the app are provided by Google, which may set or read its own cookies when a map loads.</li>';
        $country = '<li><strong>anee_country:</strong> remembers whether you chose our Philippine or our international website with the flag in the header, so you see the right words, currency and prices. It lasts one year.</li>';

        return [
            'cookies' => [
                ['Our public website also uses Google Analytics cookies to count visits. We do not use analytics or tracking cookies inside the app. On the ad-supported plans and our public website, some ads may come from Google, which uses its own cookies. Solo Farmer and Farm Owner are ad-free.',
                    'Our public website also counts visits, with Google Analytics and with a cookie of our own, and uses Meta\'s cookies when we advertise on Facebook and Instagram. We do not use analytics or advertising cookies on your farm\'s pages inside the app. Some ads on our public website may come from Google, which uses its own cookies. Members see no ads.'],
                ['<h3>3. Cookies that remember your choices</h3>', '<h3>3. Cookies that remember your choices and count visits</h3>'],
                [$country, $country
                    . "\n" . '<li><strong>anee_offer:</strong> remembers when your introductory price ends, so the clock shows the same time on every page. It lasts 30 days.</li>'
                    . "\n" . '<li><strong>anee_install_snooze:</strong> remembers that you closed our note about installing the app, so it stays away for a day.</li>'
                    . "\n" . '<li><strong>anee_vid (public website only):</strong> a random number that stands for your browser. It lets us see which of our public pages were opened before someone signed up. It lasts one year. If you create an account, that list of pages is kept with your account. If you do not, we delete it after 90 days. Two small helpers, <em>anee_hold</em> (one day) and <em>anee_robot</em> (one year, set only when a visit looks automated), keep robots out of the count.</li>'],
                ['<strong>Google AdSense (ad-supported plans only).</strong> When ads are switched on, members on Libre and Libre + Anee, and visitors to our public website, may see ads served by Google.',
                    '<strong>Google AdSense (public website only).</strong> When ads are switched on, visitors to our public website who are not signed in may see ads served by Google.'],
                ['On the Solo Farmer and Farm Owner plans the Google ad code is never loaded.', 'Members see no ads, and the Google ad code is never loaded for them.'],
                [$ga, '<li><strong>Meta Pixel (only while we advertise on Facebook and Instagram).</strong> On our public website, and on the page right after you create your account, Meta sets a cookie named <em>_fbp</em>, and one named <em>_fbc</em> when you arrive from one of its ads. Each is kept for up to 90 days. They connect your visit to the ad you tapped, so we can see which ads bring people who sign up and buy. If you place an order, we keep these identifiers with the order for the same purpose. Our <a href="/legal/privacy">Privacy Policy</a> lists what Meta receives. It never receives your farm records.</li>'
                    . "\n" . $ga],
                ['Apart from Google Analytics on the public website, we do not use analytics cookies. We do not use social media tracking pixels, or cookies that follow you around the web.',
                    'Apart from the ones named on this page, we do not use analytics or advertising cookies.'],
                ['the Solo Farmer and Farm Owner plans have no ads. You can also turn off personalised ads in Google\'s My Ad Center, or use your browser\'s tracking protection.',
                    'members see no ads. You can turn off personalised ads in Google\'s My Ad Center, choose how Meta uses your visits in your Facebook or Instagram settings (Accounts Center, then Ad preferences), or use your browser\'s tracking protection.'],
            ],
            'privacy' => [
                ['When we advertise on Facebook and Instagram, we also use the Meta Pixel',
                    'We also keep our own list of the public pages a browser opened before its owner signed up, so we can see which pages help. If you create an account, that list is kept with your account. If you do not, we delete it after 90 days. When we advertise on Facebook and Instagram, we also use the Meta Pixel'],
                ['and the ads on our ad-supported plans.', 'and the ads on our public website.'],
                // The live page and the default file named the plans with ads differently.
                [['members on Libre and Libre + Anee, and visitors', 'members on Libre, and visitors'], 'members on Libre, and visitors'],
                ['<strong>Ads on the ad-supported plans:</strong> members on Libre, and visitors to our public website, may see a few ads. Some ads are served by Google AdSense, which may use cookies to show and measure ads. The Solo Farmer and Farm Owner plans are ad-free.',
                    '<strong>Ads on our public website:</strong> visitors who are not signed in may see a few ads. Some ads are served by Google AdSense, which may use cookies to show and measure ads. Members see no ads.'],
                ['If a paid plan ends, your records stay, and the features beyond the free plan simply lock until you renew.', 'If your plan ends, your records stay, and they are locked until you renew.'],
            ],
            'about' => [
                ['run deeper analyses such as When to Plant, What to Plant, Variety Research and Crop Protocol.', 'run deeper analyses such as When to Plant, What to Plant and Variety Ranking.'],
                ['Start free with Libre. Add Anee with Libre + Anee, or move up to Solo Farmer or Farm Owner for workers, inventory, full weather, all reports and an ad-free app. The <a href="/pricing">Pricing page</a> shows what each plan includes.',
                    'Every plan has your seasons, lots, workers, materials, costs and the farm\'s weather, with no ads. Each plan above the first adds more tools, up to the chat with Anee and the full season reports. The <a href="/pricing">Pricing page</a> shows what each plan includes.'],
            ],
        ];
    }

    /** The page with every change made, or null when one of its old lines is no longer there as it was. */
    public static function apply(string $slug, string $body): ?string
    {
        $eol = str_contains($body, "\r\n") ? "\r\n" : "\n";
        foreach (self::changes()[$slug] as [$old, $new]) {
            $old = array_values(array_filter((array) $old, fn ($o) => substr_count($body, $o) === 1));
            if (count($old) !== 1) {
                return null;
            }
            $body = str_replace($old[0], str_replace("\n", $eol, $new), $body);
        }

        return $body;
    }

    public function up(): void
    {
        if (! Schema::hasTable('as_legal_pages')) {
            return;
        }
        foreach (array_keys(self::changes()) as $slug) {
            $row = DB::table('as_legal_pages')->where('slug', $slug)->first();
            $body = $row ? self::apply($slug, (string) $row->body) : null;
            if ($body !== null) {
                DB::table('as_legal_pages')->where('id', $row->id)->update(['body' => $body, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // The words stay: the rows may hold the owner's own words by now.
    }
};
