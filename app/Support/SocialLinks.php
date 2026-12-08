<?php

namespace App\Support;

/**
 * Where anee.io lives off the site (2026-12-09, the owner: "we have no social media links in the public site so
 * connect it and make sure SEO can read it"). One list for the public footer, the Organization's sameAs in every
 * public page's structured data, and llms.txt.
 *
 * PROFILES are anee.io's own accounts, so they are its sameAs: the YouTube channel, the Facebook page and the
 * LinkedIn company page. LinkedIn is kept at its public address: the owner's link was the admin dashboard, which
 * asks a visitor to sign in. The Level Up Farmers group (GroupInvite) is the farmers' group anee.io runs: it is
 * linked in the footer, but it is not a sameAs, because a group is a community and not the company itself.
 */
final class SocialLinks
{
    /** key => [name, address] */
    public const PROFILES = [
        'youtube' => ['YouTube', 'https://www.youtube.com/channel/UCxdShH6h8sciKMC2eU_rw-A'],
        'facebook' => ['Facebook', 'https://www.facebook.com/profile.php?id=61594528877788'],
        'linkedin' => ['LinkedIn', 'https://www.linkedin.com/company/144187214/'],
    ];

    /** Everything the footer lists: the profiles, then the group. */
    public static function all(): array
    {
        return self::PROFILES + ['group' => ['Level Up Farmers group', GroupInvite::URL]];
    }

    /** The Organization's sameAs: its own profiles only. */
    public static function sameAs(): array
    {
        return array_values(array_map(fn (array $p) => $p[1], self::PROFILES));
    }
}
