<?php

namespace App\Support;

/**
 * Try and Ask Anee, the one free question a week on the public site (2026-10-01), is closed since 2026-12-15 (the owner:
 * "let's remove try and ask anee feature and its CTAs"). There is no free plan any more, and every call to action on the
 * public pages now says Start now with the offer under it (partials.cta-offer).
 *
 * Closed: /ask-anee sends the visitor to the homepage, and its form steps (farm, question, details, send) answer 410.
 * The header pill, the phone menu door and the footer link are gone, the page leaves the sitemap, llms.txt and the links
 * Anee's writer may use, and no page offers the free question. What stays: a visitor who already asked keeps the link in
 * their email (/ask-anee/answer/{token} writes and opens the answer), and the answers already written stay up as
 * /question/{slug} pages, listed at /questions, with Start now where the Ask box was.
 *
 * Set OPEN to true to bring the page and its form back. The buttons and the copy that offered the free question across
 * the site were taken out, so they would need putting back too (git history of 2026-12-15).
 */
final class AskAneeDoor
{
    public const OPEN = false;

    public static function open(): bool
    {
        return self::OPEN;
    }
}
