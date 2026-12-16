<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Privacy page says what Meta receives (the owner, 2026-12-16: "add the Meta sentences to the privacy page"), now
 * that the Meta Pixel and the Conversions API are wired in (App\Support\MetaAds).
 *
 * Three places, and only where the old words still stand, so anything the owner wrote in the mother app stays:
 *   section 2  "We do not run advertising trackers of our own." becomes what Meta receives, and how
 *   section 3  a line on why (measuring our ads), after the Google Analytics line
 *   section 6  Meta as a receiver, with how to choose its ads, after the website analytics line
 * All three or none, so the page never says two different things. The default file
 * resources/views/legal/defaults/privacy.html says the same.
 */
return new class extends Migration
{
    private const OLD = 'We do not run advertising trackers of our own.';

    private const NEW = 'When we advertise on Facebook and Instagram, we also use the Meta Pixel on our public website and on the page right after you create your account, and our server tells Meta when you create an account, open an order, send a payment, buy a plan or credits, or finish your registration, with the item and the amount. So that Meta can recognise you among its own users, we send your email address, mobile number, name, city and province only in scrambled (hashed) form, never as plain text, together with your IP address, your browser type and the identifiers in Meta\'s cookies, including the code an ad adds to our address when you tap it. Meta uses this to measure our ads and to show them to people likely to find anee.io useful. It never receives your farm records.';

    private const WHY_AFTER = '<li><strong>To understand how our public website is used:</strong> count visits, see which pages and buttons help people, and see how many visitors go on to sign up and buy, through Google Analytics.<br><em>Basis: our legitimate interests.</em></li>';

    private const WHY = '<li><strong>To measure and improve our ads:</strong> see which of our Facebook and Instagram ads bring people who sign up and buy, and show our ads to people likely to find anee.io useful, through Meta.<br><em>Basis: our legitimate interests.</em></li>';

    private const WHO_AFTER = '<li><strong>Website analytics:</strong> Google Analytics measures visits to our public website for us, using the details in section 2. You can stop it with <a href="https://tools.google.com/dlpage/gaoptout">Google\'s browser add on</a>, or by blocking cookies in your browser.</li>';

    private const WHO = '<li><strong>Advertising measurement:</strong> Meta Platforms (Facebook and Instagram) receives the details in section 2 when we advertise there, and uses them under its own <a href="https://www.facebook.com/privacy/policy/">Privacy Policy</a>. You can choose how Meta uses them for the ads you see in your Facebook or Instagram settings (Accounts Center, then Ad preferences), or by blocking cookies in your browser.</li>';

    public function up(): void
    {
        if (! Schema::hasTable('as_legal_pages')) {
            return;
        }
        $row = DB::table('as_legal_pages')->where('slug', 'privacy')->first();
        if (! $row) {
            return;
        }
        $body = (string) $row->body;
        if (str_contains($body, 'Meta Pixel')) {
            return;
        }
        foreach ([self::OLD, self::WHY_AFTER, self::WHO_AFTER] as $anchor) {
            if (substr_count($body, $anchor) !== 1) {
                return;
            }
        }
        $eol = str_contains($body, "\r\n") ? "\r\n" : "\n";
        $body = str_replace(self::OLD, self::NEW, $body);
        $body = str_replace(self::WHY_AFTER, self::WHY_AFTER . $eol . self::WHY, $body);
        $body = str_replace(self::WHO_AFTER, self::WHO_AFTER . $eol . self::WHO, $body);
        DB::table('as_legal_pages')->where('id', $row->id)->update(['body' => $body, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // The words stay; the row may hold the owner's own words by now.
    }
};
