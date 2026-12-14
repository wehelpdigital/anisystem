<?php

/**
 * The plans' order and the retired tools (2026-12-15). The plans themselves, their prices and every limit are in
 * config/tiers.php; App\Support\Plans reads both.
 */
return [
    // The paid plans from the lowest up: each has everything of the ones below it.
    'ladder' => ['binhi', 'punla', 'uhay', 'ani'],

    // Retired for now (the owner): their doors are shut for everyone but the admins (Tier::retired).
    'retired' => ['collab', 'cropProtocol', 'compareReports', 'viewAsProtocol'],

    // Days a member who had the free Libre plan keeps Binhi when the free plan ends (the owner: "7 days free, then pay").
    'graceDays' => 7,
];
