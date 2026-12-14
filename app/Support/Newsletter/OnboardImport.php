<?php

namespace App\Support\Newsletter;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The old list, read in (2026-12-14): a CSV file's text or a pasted list, one
 * person a line. A header row names the columns (email, name, farm, crop,
 * location, in English or Tagalog); without one, the column full of email
 * addresses is the email and the first other column the name. "Juan Cruz
 * <juan@example.com>" works too.
 *
 * Every address is checked before it can get anything, because one bounce too
 * many is what gets a new sender marked as spam:
 *   invalid     not an email address
 *   role        a shared office inbox (info@, admin@, sales@ ...): rarely a farmer, often a spam trap
 *   junk        a test or throwaway address, or a well known domain mistyped (gmial.com)
 *   member      has an anee.io account: the newsletter has them already
 *   subscriber  on the newsletter already
 *   unsubscribed  left anee.io's emails, bounced or complained before: final
 *   nomx        the domain takes no mail at all (no MX or A record)
 * Those are kept as "skipped" with the reason, so the owner can see them.
 * The same address twice in the file, and an address imported before, are
 * only counted.
 */
final class OnboardImport
{
    /** At most this many lines in one go. */
    public const MAX_ROWS = 20000;

    /** Seconds the domain checks may take in one import (the rest are checked by the mail service itself). */
    private const DNS_BUDGET = 25;

    private const ROLES = ['admin', 'administrator', 'info', 'information', 'sales', 'support', 'contact', 'contactus', 'office', 'hello', 'help',
        'webmaster', 'postmaster', 'hostmaster', 'abuse', 'noreply', 'no-reply', 'donotreply', 'do-not-reply', 'marketing', 'billing', 'team',
        'hr', 'careers', 'jobs', 'newsletter', 'mailer-daemon', 'root', 'accounts', 'accounting', 'enquiries', 'inquiries', 'inquiry', 'service',
        'customerservice', 'customercare', 'security', 'privacy', 'legal', 'press', 'media', 'subscribe', 'unsubscribe', 'list', 'spam'];

    private const JUNK_LOCAL = ['test', 'testing', 'tester', 'sample', 'example', 'asdf', 'asd', 'qwerty', 'none', 'na', 'n/a', 'noemail', 'nomail',
        'wala', 'walaemail', 'null', 'xxx', 'abc', 'aaa', 'dummy', 'fake'];

    private const THROWAWAY = ['mailinator.com', 'guerrillamail.com', 'guerrillamail.net', '10minutemail.com', 'yopmail.com', 'tempmail.com',
        'temp-mail.org', 'trashmail.com', 'getnada.com', 'sharklasers.com', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com', 'fakeinbox.com'];

    /** Well known domains mistyped, and what they were meant to be. */
    private const TYPOS = [
        'gmial.com' => 'gmail.com', 'gamil.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gmail.co' => 'gmail.com', 'gmail.con' => 'gmail.com',
        'gmail.cm' => 'gmail.com', 'gmaill.com' => 'gmail.com', 'gnail.com' => 'gmail.com', 'gmail.om' => 'gmail.com', 'gmal.com' => 'gmail.com',
        'gmali.com' => 'gmail.com', 'g.mail.com' => 'gmail.com', 'gmail.comm' => 'gmail.com', 'yaho.com' => 'yahoo.com', 'yahooo.com' => 'yahoo.com',
        'yhoo.com' => 'yahoo.com', 'yahoo.con' => 'yahoo.com', 'yahoo.co' => 'yahoo.com', 'yahoo.com.p' => 'yahoo.com.ph', 'yaoo.com' => 'yahoo.com',
        'hotmial.com' => 'hotmail.com', 'hotmai.com' => 'hotmail.com', 'hotmail.con' => 'hotmail.com', 'hotmal.com' => 'hotmail.com',
        'outlok.com' => 'outlook.com', 'outlook.con' => 'outlook.com', 'yahoo.ph' => 'yahoo.com.ph', 'ymail.con' => 'ymail.com',
    ];

    /** Domains known to take mail: no need to ask the DNS. */
    private const KNOWN_GOOD = ['gmail.com', 'yahoo.com', 'yahoo.com.ph', 'ymail.com', 'rocketmail.com', 'hotmail.com', 'outlook.com', 'live.com',
        'msn.com', 'icloud.com', 'me.com', 'aol.com', 'googlemail.com', 'outlook.ph', 'proton.me', 'protonmail.com'];

    /** Tests set this instead of asking the DNS: fn (string $domain): bool. */
    public static ?\Closure $resolver = null;

    public const REASONS = [
        'invalid' => 'Not an email address',
        'role' => 'A shared office inbox (info@, admin@ ...)',
        'junk' => 'A test, throwaway or mistyped address',
        'member' => 'Has an anee.io account already',
        'subscriber' => 'On the newsletter already',
        'unsubscribed' => 'Left anee.io\'s emails, bounced or complained before',
        'nomx' => 'The domain takes no mail',
    ];

    /**
     * Read a list in.
     *
     * @return array{added: int, skipped: int, duplicates: int, already: int, lines: int, reasons: array<string, int>, examples: array<string, list<string>>, batch: string, unchecked: int}
     */
    public static function run(string $text, string $who = ''): array
    {
        if (strlen($text) > 3_500_000) {
            throw new \RuntimeException('That list is too big for one go (over 3 MB). Split it into parts.');
        }
        $rows = self::parse($text);
        if (! array_filter($rows, fn ($r) => filter_var($r['email'], FILTER_VALIDATE_EMAIL))) {
            throw new \RuntimeException('No email addresses found. Put one person a line: an email, and a name if you have it.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new \RuntimeException('That is ' . number_format(count($rows)) . ' lines. Import at most ' . number_format(self::MAX_ROWS) . ' at a time.');
        }

        $out = ['added' => 0, 'skipped' => 0, 'duplicates' => 0, 'already' => 0, 'lines' => count($rows), 'reasons' => [], 'examples' => [], 'batch' => '', 'unchecked' => 0];
        $batch = 'import-' . Onboard::now()->format('YmdHis');
        $out['batch'] = $batch;

        // Who is known already, in a few queries rather than one per line.
        $emails = array_values(array_unique(array_filter(array_map(fn ($r) => $r['email'], $rows))));
        $have = $members = $aud = [];
        foreach (array_chunk($emails, 800) as $chunk) {
            foreach (DB::table('as_nl_onboard_people')->whereIn('email', $chunk)->pluck('email') as $e) {
                $have[strtolower($e)] = true;
            }
            if (Schema::hasTable('anisystem_users')) {
                foreach (DB::table('anisystem_users')->whereIn(DB::raw('LOWER(email)'), $chunk)->where('deleteStatus', 1)->pluck('email') as $e) {
                    $members[strtolower($e)] = true;
                }
            }
            foreach (DB::table('as_nl_audience')->whereIn('email', $chunk)->get(['email', 'unsubscribed']) as $a) {
                $aud[strtolower($a->email)] = (int) $a->unsubscribed;
            }
        }

        $seen = [];
        $domainOk = [];
        $started = microtime(true);
        $pos = (int) DB::table('as_nl_onboard_people')->max('position');
        $insert = [];
        $now = now();
        foreach ($rows as $r) {
            $email = $r['email'];
            if (isset($seen[$email])) {
                $out['duplicates']++;

                continue;
            }
            $seen[$email] = true;
            if (isset($have[$email])) {
                $out['already']++;

                continue;
            }
            [$why, $note] = self::judge($email);
            if (! $why) {
                if (isset($aud[$email])) {
                    $why = $aud[$email] ? 'unsubscribed' : 'subscriber';
                } elseif (isset($members[$email])) {
                    $why = 'member';
                }
            }
            if (! $why) {
                $domain = Str::after($email, '@');
                if (! array_key_exists($domain, $domainOk)) {
                    $domainOk[$domain] = in_array($domain, self::KNOWN_GOOD, true) ? true
                        : (microtime(true) - $started < self::DNS_BUDGET ? self::takesMail($domain) : null);
                }
                if ($domainOk[$domain] === false) {
                    $why = 'nomx';
                    $note = $domain . ' has no mail server.';
                } elseif ($domainOk[$domain] === null) {
                    $out['unchecked']++;
                    $note = 'Domain not checked (the import ran out of time); the mail service will tell.';
                }
            }
            $pos++;
            $insert[] = [
                'email' => mb_substr($email, 0, 190), 'name' => $r['name'] !== '' ? mb_substr($r['name'], 0, 190) : null,
                'farm' => $r['farm'] !== '' ? mb_substr($r['farm'], 0, 190) : null, 'crop' => $r['crop'] !== '' ? mb_substr($r['crop'], 0, 120) : null,
                'location' => $r['location'] !== '' ? mb_substr($r['location'], 0, 190) : null,
                'status' => $why ? 'skipped' : 'waiting', 'reason' => $why ? self::REASONS[$why] : null, 'checkNote' => $note ? mb_substr($note, 0, 300) : null,
                'position' => $pos, 'batch' => $batch, 'created_at' => $now, 'updated_at' => $now,
            ];
            if ($why) {
                $out['skipped']++;
                $out['reasons'][$why] = ($out['reasons'][$why] ?? 0) + 1;
                if (count($out['examples'][$why] ?? []) < 3) {
                    $out['examples'][$why][] = $email . ($note ? ' (' . $note . ')' : '');
                }
            } else {
                $out['added']++;
            }
        }
        foreach (array_chunk($insert, 300) as $chunk) {
            DB::table('as_nl_onboard_people')->insertOrIgnore($chunk);
        }

        return $out;
    }

    /**
     * The list as rows. A header row (a cell that says "email") names the columns.
     *
     * @return list<array{email: string, name: string, farm: string, crop: string, location: string}>
     */
    public static function parse(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $lines = array_values(array_filter($lines, fn ($l) => trim($l) !== ''));
        if (! $lines) {
            return [];
        }
        $sep = self::separator(array_slice($lines, 0, 20));
        $cells = array_map(fn ($l) => $sep === '' ? [trim($l)] : array_map('trim', str_getcsv($l, $sep, '"', '\\')), $lines);

        // The header, if the first row names its columns.
        $map = null;
        $first = array_map(fn ($c) => Str::lower(trim((string) $c)), $cells[0]);
        if (! self::emailIn(implode(' ', $first)) && array_filter($first, fn ($c) => preg_match('/e-?mail/', $c))) {
            $map = ['email' => null, 'name' => null, 'first' => null, 'last' => null, 'farm' => null, 'crop' => null, 'location' => null];
            foreach ($first as $i => $c) {
                $key = match (true) {
                    (bool) preg_match('/e-?mail/', $c) => 'email',
                    (bool) preg_match('/^(first ?name|given name)$/', $c) => 'first',
                    (bool) preg_match('/^(last ?name|surname|family name|apelyido)$/', $c) => 'last',
                    (bool) preg_match('/farm|bukid|sakahan/', $c) => 'farm',
                    (bool) preg_match('/crop|tanim|pananim/', $c) => 'crop',
                    (bool) preg_match('/location|address|province|probinsya|lalawigan|town|city|bayan|lugar|barangay|municipality|region/', $c) => 'location',
                    (bool) preg_match('/name|pangalan/', $c) => 'name',
                    default => null,
                };
                if ($key && $map[$key] === null) {
                    $map[$key] = $i;
                }
            }
            array_shift($cells);
        }

        // Without a header: the column with the most email addresses is the email.
        if ($map === null) {
            $score = [];
            foreach (array_slice($cells, 0, 50) as $row) {
                foreach ($row as $i => $c) {
                    if (filter_var(self::bare((string) $c), FILTER_VALIDATE_EMAIL)) {
                        $score[$i] = ($score[$i] ?? 0) + 1;
                    }
                }
            }
            arsort($score);
            $col = $score ? (int) array_key_first($score) : null;
            $name = null;
            if ($col !== null) {
                foreach (array_keys($cells[0]) as $i) {
                    if ($i !== $col) {
                        $name = $i;
                        break;
                    }
                }
            }
            $map = ['email' => $col, 'name' => $name, 'first' => null, 'last' => null, 'farm' => null, 'crop' => null, 'location' => null];
        }

        $out = [];
        foreach ($cells as $row) {
            $raw = $map['email'] !== null ? (string) ($row[$map['email']] ?? '') : '';
            $name = $map['name'] !== null ? (string) ($row[$map['name']] ?? '') : '';
            if ($map['first'] !== null || $map['last'] !== null) {
                $name = trim(($map['first'] !== null ? ($row[$map['first']] ?? '') : '') . ' ' . ($map['last'] !== null ? ($row[$map['last']] ?? '') : '')) ?: $name;
            }
            // "Juan Cruz <juan@example.com>", or an address somewhere on a line the columns missed.
            $line = implode(' ', array_map('strval', $row));
            if (! filter_var(self::bare($raw), FILTER_VALIDATE_EMAIL) && ($found = self::emailIn($line))) {
                // The words around the address are the name ("Juan Cruz <juan@...>", "juan@...  Juan Cruz").
                if ($name === '' || self::emailIn($name)) {
                    $name = trim(preg_replace('/\s+/u', ' ', str_replace([$found, '<', '>', '"', 'mailto:', ',', ';', "\t", '|'], ' ', $line)) ?? '');
                }
                $raw = $found;
            }
            $email = strtolower(self::bare($raw));
            if ($email === '' && trim($line) === '') {
                continue;
            }
            if ($email === '') {
                $email = strtolower(trim(mb_substr($raw !== '' ? $raw : $line, 0, 190)));
            }
            $out[] = [
                'email' => $email, 'name' => self::clean($name, 190),
                'farm' => self::clean($map['farm'] !== null ? ($row[$map['farm']] ?? '') : '', 190),
                'crop' => self::clean($map['crop'] !== null ? ($row[$map['crop']] ?? '') : '', 120),
                'location' => self::clean($map['location'] !== null ? ($row[$map['location']] ?? '') : '', 190),
            ];
        }

        return $out;
    }

    /**
     * Why this address should not get anything, by its own form (null: it may).
     *
     * @return array{0: string|null, 1: string|null} the reason key, a note
     */
    public static function judge(string $email): array
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! str_contains(Str::after($email, '@'), '.')) {
            return ['invalid', null];
        }
        [$local, $domain] = explode('@', $email, 2);
        if (isset(self::TYPOS[$domain])) {
            return ['junk', 'Maybe ' . $local . '@' . self::TYPOS[$domain] . '? Fix it in the file and import it again.'];
        }
        if (in_array($domain, self::THROWAWAY, true) || Audience::skip($email)) {
            return ['junk', $domain . ' is a test or throwaway domain.'];
        }
        $plain = preg_replace('/[._-]?\d+$/', '', $local);
        if (in_array($local, self::JUNK_LOCAL, true) || in_array($plain, self::JUNK_LOCAL, true)) {
            return ['junk', 'Looks like a filler address.'];
        }
        if (in_array($local, self::ROLES, true)) {
            return ['role', null];
        }

        return [null, null];
    }

    /** Does the domain take mail: an MX record, or at least an address record. */
    public static function takesMail(string $domain): bool
    {
        if (self::$resolver) {
            return (bool) (self::$resolver)($domain);
        }

        return @checkdnsrr($domain, 'MX') || @checkdnsrr($domain, 'A');
    }

    private static function separator(array $lines): string
    {
        $best = '';
        $most = 0;
        foreach ([',', ';', "\t", '|'] as $sep) {
            $n = 0;
            foreach ($lines as $l) {
                $n += substr_count($l, $sep);
            }
            if ($n > $most) {
                [$best, $most] = [$sep, $n];
            }
        }

        return $best;
    }

    private static function emailIn(string $s): ?string
    {
        return preg_match('/[A-Z0-9._%+\'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $s, $m) ? $m[0] : null;
    }

    /** An address without the "mailto:", the angle brackets and the spaces around it. */
    private static function bare(string $s): string
    {
        $s = trim($s, " \t\"'<>;,");

        return trim(preg_replace('/^mailto:/i', '', $s) ?? $s);
    }

    private static function clean($s, int $max): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $s)) ?? ''), 0, $max);
    }
}
