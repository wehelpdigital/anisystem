<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\AsSitePage;
use App\Models\AsSiteSetting;
use App\Support\AiUsage;
use App\Support\Newsletter\NewsEmail;
use App\Support\ArticleStyle;
use App\Support\CopyCheck;
use App\Support\NewsTaglish;
use App\Support\SeoKeywords;
use App\Support\SitePages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Latest in Agriculture (2026-10-07): a farm news roundup, written by Anee
 * every few days from the RSS feeds kept in the mother app (as_news_feeds).
 *
 * One run:
 *   1. read every active feed and keep each story once (as_news_items, by
 *      its link), so a story two feeds carry is still one story
 *   2. take the stories no roundup has featured yet, from the last ten days
 *      (and never older than the last roundup's range)
 *   2b. the cheapest model finds the repeats (sameNews, 2026-10-16): the
 *      same news from several newsrooms becomes one story with its other
 *      newsrooms beside it, and news already posted is set aside
 *   3. too few (under MIN_STORIES)? nothing is written: the run says why
 *   4. Anee picks the ones that matter to a Filipino farmer, groups them by
 *      theme, and writes for each a short summary in her own words and the
 *      "so what": why it matters on the farm. The page is then built here,
 *      not by the model: the links, the pictures and their credits come from
 *      the feed, so none of them can be invented
 *   5. the house rules are checked (PageWriter::audit) and the words cleaned
 *      (ArticleStyle); a page that misses goes back once with the list
 *   6. the page is published under /blog (kind 'roundup'), and its stories
 *      are marked featured so the next roundup leaves them out
 *   7. the page becomes today's news email in the newsletter's second line
 *      (NewsEmail, 2026-10-16), queued for the newsletter's next tick
 *
 * The feed since 2026-10-16 is the mother app's own RSS (its RSS Feeds
 * module compiles the newsrooms into one), as_news_feeds like any other.
 *
 * Asked for by the cron address (/cron/news-roundup?key=...), by the mother
 * app's "Write one now", or by the scheduler. Every few days only
 * (news.every_days, 1 since 2026-10-12: daily): an earlier ask is skipped unless forced.
 */
class NewsRoundup
{
    public const MIN_STORIES = 2;

    public const MAX_STORIES = 10;

    public const WINDOW_DAYS = 3;

    /** A run older than this that never finished is taken as dead. */
    public const STALE_MINUTES = 20;

    /** New stories the repeat check reads at most, newest first. */
    public const CHECK_MAX = 60;

    /** The days of posted stories the check compares the new ones with (news repeats within days; later it is a new turn). */
    public const POSTED_DAYS = 3;

    /** The title over what a story means for the farmer, on the page, in the app and in the email (2026-10-17, the owner; was "What it means for your farm", then "Anong epekto nito sayo"). */
    public const SO_WHAT = 'Anong epekto sayo o sa bukid mo';

    /** Stories Anee is given to write from, after the repeats are folded in. */
    public const WRITE_MAX = 30;

    /** Newsrooms shown beside one story at most. */
    public const OUTLETS_MAX = 6;

    /** Sites whose posts are social videos: kept, but never their pictures (they expire). */
    private const SOCIAL = ['facebook.com', 'fb.watch', 'instagram.com', 'tiktok.com', 'x.com', 'twitter.com', 'youtube.com', 'youtu.be', 'threads.net'];

    /** A newsroom's own name, from its address. */
    private const PUBLISHERS = [
        'inquirer.net' => 'Inquirer', 'tribune.net.ph' => 'Daily Tribune', 'rappler.com' => 'Rappler', 'gmanetwork.com' => 'GMA News',
        'manilatimes.net' => 'The Manila Times', 'philstar.com' => 'Philstar', 'mb.com.ph' => 'Manila Bulletin', 'pna.gov.ph' => 'Philippine News Agency',
        'abs-cbn.com' => 'ABS CBN News', 'bworldonline.com' => 'BusinessWorld', 'businessmirror.com.ph' => 'BusinessMirror', 'pageone.ph' => 'PageOne',
        'sunstar.com.ph' => 'SunStar', 'news.mb.com.ph' => 'Manila Bulletin', 'manilastandard.net' => 'Manila Standard', 'interaksyon.philstar.com' => 'Interaksyon',
        'pia.gov.ph' => 'Philippine Information Agency', 'da.gov.ph' => 'Department of Agriculture', 'philrice.gov.ph' => 'PhilRice', 'pagasa.dost.gov.ph' => 'PAGASA',
        'bioengineer.org' => 'Bioengineer.org', 'reuters.com' => 'Reuters', 'bloomberg.com' => 'Bloomberg', 'cnnphilippines.com' => 'CNN Philippines',
        'onenews.ph' => 'One News', 'bilyonaryo.com' => 'Bilyonaryo', 'agriculture.com.ph' => 'Agriculture Monthly', 'ptvnews.ph' => 'PTV News',
        'bangkokpost.com' => 'Bangkok Post', 'khmertimeskh.com' => 'Khmer Times', 'rvasia.org' => 'Radio Veritas Asia', 'devex.com' => 'Devex',
        'thestar.com.my' => 'The Star', 'scmp.com' => 'South China Morning Post', 'nikkei.com' => 'Nikkei Asia', 'fao.org' => 'FAO', 'irri.org' => 'IRRI',
    ];

    /** Pages a feed sometimes gives that are not stories at all. */
    private const NOT_NEWS = ['pressreader.com'];

    /** A Facebook page's name, from its address. */
    private const PAGES = ['gmanews' => 'GMA News', 'abscbnnews' => 'ABS CBN News', 'inquirerdotnet' => 'Inquirer', 'rapplerdotcom' => 'Rappler',
        'pagasa.dost' => 'PAGASA', 'dost_pagasa' => 'PAGASA', 'philstarnews' => 'Philstar', 'cnnphilippines' => 'CNN Philippines', 'ptvph' => 'PTV News'];

    public function __construct(private AiClient $ai) {}

    // ------------------------------------------------------------------
    // The cron address
    // ------------------------------------------------------------------

    public static function cronKey(): string
    {
        return (string) AsSiteSetting::get('news.cron_key', '');
    }

    public static function cronUrl(): string
    {
        return url('/cron/news-roundup') . '?key=' . self::cronKey();
    }

    public static function everyDays(): int
    {
        // Daily since 2026-10-12 (the owner): a roundup every day there is news.
        return max(1, (int) AsSiteSetting::get('news.every_days', 1));
    }

    public static function ready(): bool
    {
        try {
            return Schema::hasTable('as_news_runs');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Whether a page is a roundup (its schema is a NewsArticle). */
    public static function isRoundup(AsSitePage $page): bool
    {
        return ($page->kind ?? null) === 'roundup';
    }

    // ------------------------------------------------------------------
    // One run
    // ------------------------------------------------------------------

    /**
     * Should a roundup be written now? The reason when not, null when yes.
     */
    public function refusal(bool $force): ?string
    {
        if (! self::ready()) {
            return 'The news tables are not there yet.';
        }
        $busy = DB::table('as_news_runs')->where('status', 'running')
            ->where('created_at', '>=', now()->subMinutes(self::STALE_MINUTES))->exists();
        if ($busy) {
            return 'A roundup is being written right now.';
        }
        if (! $force) {
            $last = DB::table('as_news_runs')->where('status', 'created')->max('created_at');
            if ($last && Carbon::parse($last)->gt(now()->subDays(self::everyDays())->addHours(2))) {
                return 'The last roundup is under ' . self::everyDays() . ' days old (' . Carbon::parse($last)->timezone('Asia/Manila')->format('M j, g:i A') . ').';
            }
        }

        return null;
    }

    /** Opens a run's row and returns its id (or null with the reason why not). */
    public function open(string $trigger, bool $force): array
    {
        if ($why = $this->refusal($force)) {
            if (self::ready()) {
                DB::table('as_news_runs')->insert(['status' => 'skipped', 'reason' => $why, 'trigger' => $trigger, 'created_at' => now(), 'updated_at' => now()]);
            }

            return [null, $why];
        }
        // Runs left hanging (a worker killed mid write) are closed as failed.
        DB::table('as_news_runs')->where('status', 'running')->where('created_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => 'failed', 'reason' => 'It stopped before it finished.', 'updated_at' => now()]);

        return [DB::table('as_news_runs')->insertGetId(['status' => 'running', 'reason' => 'Reading the feeds', 'trigger' => $trigger,
            'created_at' => now(), 'updated_at' => now()]), null];
    }

    /** The whole run, for a run already opened. */
    public function work(int $runId): array
    {
        $note = fn (array $f) => DB::table('as_news_runs')->where('id', $runId)->update($f + ['updated_at' => now()]);
        try {
            $this->fetch();
            $items = $this->candidates();
            if ($items->count() < self::MIN_STORIES) {
                $note(['status' => 'skipped', 'reason' => 'No new stories yet (' . $items->count() . ' not featured before).', 'itemCount' => $items->count()]);

                return ['status' => 'skipped', 'reason' => 'No new stories yet.'];
            }
            // The same news told twice, by two newsrooms or by yesterday's page: one story, its other reports beside it.
            $note(['reason' => 'Checking ' . $items->count() . ' new stories for repeats']);
            $same = $this->sameNews($items, $runId);
            $stories = $same['stories'];
            if ($stories->count() < self::MIN_STORIES) {
                $note(['status' => 'skipped', 'reason' => 'No new news yet: ' . $items->count() . ' new stories, ' . $same['repeats'] . ' of them told on a page already.', 'itemCount' => $stories->count()]);

                return ['status' => 'skipped', 'reason' => 'No new news yet.'];
            }
            $note(['reason' => 'Anee is writing (' . $stories->count() . ' stories' . ($same['merged'] ? ', ' . $same['merged'] . ' more reports of the same news beside them' : '')
                . ($same['repeats'] ? ', ' . $same['repeats'] . ' already told set aside' : '') . ')']);

            return $this->finish($runId, $this->write($stories, $same['also'], $items) + ['check' => $same]);
        } catch (\Throwable $e) {
            report($e);
            $note(['status' => 'failed', 'reason' => Str::limit($e->getMessage(), 480, '')]);

            return ['status' => 'failed', 'reason' => $e->getMessage()];
        }
    }

    /**
     * A written roundup published, its stories marked featured, the run
     * closed. Shared by the model's writing and a hand written answer
     * (answer(): the same JSON, the same building and checks).
     */
    public function finish(int $runId, array $out): array
    {
        $note = fn (array $f) => DB::table('as_news_runs')->where('id', $runId)->update($f + ['updated_at' => now()]);
        $note(['tokensIn' => (int) ($out['result']['tokensIn'] ?? 0), 'tokensOut' => (int) ($out['result']['tokensOut'] ?? 0)]);
        if (! $out['ok']) {
            $status = ($out['skip'] ?? false) ? 'skipped' : 'failed';
            $note(['status' => $status, 'reason' => Str::limit((string) $out['error'], 480, '')]);

            return ['status' => $status, 'reason' => $out['error']];
        }
        // Every "so what" card in English and Taglish (2026-10-17, the owner). The writing gives the
        // Taglish (soWhatTl); a card it left without one gets it here, one Flash ask for all of them.
        try {
            $out['page']['blocks'] = NewsTaglish::fill($out['page']['blocks'], $runId)['blocks'];
        } catch (\Throwable $e) {
            report($e);
        }
        $page = $this->publish($out['page']);
        DB::table('as_news_items')->whereIn('id', $out['used'])->update(['featuredPageId' => $page->id, 'featuredAt' => now(), 'updated_at' => now()]);
        // The other newsrooms' reports of a story go with it (sameAsId: the story they repeat).
        foreach ((array) ($out['also'] ?? []) as $lead => $members) {
            if ($members && in_array((int) $lead, $out['used'], true)) {
                DB::table('as_news_items')->whereIn('id', $members)->whereNull('featuredPageId')
                    ->update(['featuredPageId' => $page->id, 'featuredAt' => now(), 'updated_at' => now()] + (self::remembersSame() ? ['sameAsId' => (int) $lead] : []));
            }
        }
        $note(['status' => 'created', 'reason' => $page->title, 'pageId' => $page->id, 'itemCount' => count($out['used']),
            'rangeFrom' => $out['range'][0]->toDateString(), 'rangeTo' => $out['range'][1]->toDateString()]);
        if ((int) ($out['result']['tokensIn'] ?? 0) > 0) {
            try {
                AiUsage::record('news-roundup', 0, 0, $runId, AiSetting::current()->fast(), $out['result'], 0);
            } catch (\Throwable $e) {
            }
        }
        SitePages::forgetCaches();
        // A roundup was also the day's news email (2026-10-16); since 2026-12-03 the news is not emailed
        // (NewsEmail::emailing is off, forPage gives null) and each funnel email shows it in its card instead.
        $email = null;
        try {
            $email = NewsEmail::forPage((int) $page->id);
        } catch (\Throwable $e) {
            report($e);
        }

        return ['status' => 'created', 'url' => SitePages::pageUrl($page), 'title' => $page->title, 'email' => $email?->id];
    }

    /**
     * A roundup answer written by hand in the model's JSON (stories may name
     * their "link" instead of an id), built and checked the same way.
     */
    public function answer(array $data, Collection $items): array
    {
        $byLink = $items->keyBy(fn ($r) => $r->link);
        foreach ($data['themes'] ?? [] as $t => $theme) {
            foreach ($theme['stories'] ?? [] as $i => $story) {
                if (empty($story['id']) && isset($byLink[$story['link'] ?? ''])) {
                    $data['themes'][$t]['stories'][$i]['id'] = $byLink[$story['link']]->id;
                }
            }
        }
        $byId = $items->keyBy('id');
        $built = $this->build($data, $byId);
        if (count($built['used']) < self::MIN_STORIES) {
            return ['ok' => false, 'error' => 'Fewer than ' . self::MIN_STORIES . ' of those stories are new.', 'result' => []];
        }
        $span = collect($built['used'])->map(fn ($id) => Carbon::parse($byId[$id]->publishedAt));

        return ['ok' => true, 'page' => $built['page'], 'used' => $built['used'], 'range' => [$span->min(), $span->max()],
            'problems' => PageWriter::audit($built['page']), 'result' => []];
    }

    // ------------------------------------------------------------------
    // The feeds
    // ------------------------------------------------------------------

    /** Reads every active feed; new stories are kept, known ones left alone. */
    public function fetch(): array
    {
        $report = [];
        foreach (DB::table('as_news_feeds')->where('deleteStatus', 1)->where('isActive', 1)->get() as $feed) {
            $kept = 0;
            try {
                $res = Http::timeout(25)->withHeaders(['User-Agent' => 'anee.io news roundup (+https://anee.io)', 'Accept' => 'application/rss+xml, application/xml, text/xml'])->get($feed->url);
                if (! $res->successful()) {
                    throw new \RuntimeException('HTTP ' . $res->status());
                }
                $xml = @simplexml_load_string($res->body(), 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
                if (! $xml || ! isset($xml->channel)) {
                    throw new \RuntimeException('Not an RSS feed');
                }
                $n = 0;
                foreach ($xml->channel->item as $it) {
                    $n++;
                    $row = $this->story($it, (int) $feed->id);
                    if ($row) {
                        $kept += DB::table('as_news_items')->insertOrIgnore($row);
                    }
                }
                DB::table('as_news_feeds')->where('id', $feed->id)->update(['lastFetchedAt' => now(), 'lastStatus' => 'OK: ' . $n . ' stories, ' . $kept . ' new',
                    'lastItemCount' => $n, 'updated_at' => now()]);
            } catch (\Throwable $e) {
                DB::table('as_news_feeds')->where('id', $feed->id)->update(['lastFetchedAt' => now(), 'lastStatus' => Str::limit('Failed: ' . $e->getMessage(), 180, ''), 'updated_at' => now()]);
            }
            $report[$feed->id] = $kept;
        }

        return $report;
    }

    /** One RSS item as an as_news_items row, or null when it is not a story. */
    private function story(\SimpleXMLElement $it, int $feedId): ?array
    {
        $link = trim((string) $it->link);
        $title = trim(html_entity_decode(strip_tags((string) $it->title), ENT_QUOTES | ENT_HTML5));
        if ($link === '' || ! preg_match('#^https?://#i', $link) || $title === '') {
            return null;
        }
        // A social post's title opens with its counts: "333K views · 3.4K reactions | ...".
        $title = trim(preg_replace('/^[\d.,]+[KMB]?\s+views?\s*·\s*[\d.,]+[KMB]?\s+reactions?\s*\|\s*/iu', '', $title));
        $host = strtolower((string) preg_replace('/^www\./', '', (string) parse_url($link, PHP_URL_HOST)));
        $social = (bool) array_filter(self::SOCIAL, fn ($s) => $host === $s || str_ends_with($host, '.' . $s));

        if (array_filter(self::NOT_NEWS, fn ($s) => $host === $s || str_ends_with($host, '.' . $s))) {
            return null;
        }
        $desc = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $it->description), ENT_QUOTES | ENT_HTML5)));
        // A social post often has only its page's name for a title: its words are the story.
        if ($social && $desc !== '' && (mb_strlen($title) < 40 || ! str_contains($title, ' '))) {
            $title = Str::limit($desc, 160);
        }
        if ($social && mb_strlen($title) < 25) {
            return null;
        }
        $image = null;
        $media = $it->children('http://search.yahoo.com/mrss/');
        if (isset($media->content)) {
            $image = (string) ($media->content->attributes()->url ?? '');
        }
        if (! $image && isset($it->enclosure) && str_starts_with((string) $it->enclosure->attributes()->type, 'image/')) {
            $image = (string) $it->enclosure->attributes()->url;
        }
        if (! $image && preg_match('/<img[^>]+src="([^"]+)"/i', (string) $it->description, $m)) {
            $image = html_entity_decode($m[1]);
        }
        // Pictures from social sites expire within days: never kept.
        if ($social || ! $image || ! str_starts_with($image, 'https://') || preg_match('#fbcdn\.net|cdninstagram|tiktokcdn#i', $image)) {
            $image = null;
        }
        $date = null;
        try {
            $date = Carbon::parse((string) $it->pubDate);
        } catch (\Throwable $e) {
        }

        return [
            'feedId' => $feedId,
            'linkHash' => sha1(self::canonical($link)),
            'title' => Str::limit($title, 390, ''),
            'link' => Str::limit($link, 990, ''),
            'source' => self::publisher($host, $link, trim((string) $it->children('http://purl.org/dc/elements/1.1/')->creator)),
            'imageUrl' => $image ? Str::limit($image, 1490, '') : null,
            'summary' => $desc !== '' && $desc !== $title ? Str::limit($desc, 900, '') : null,
            'isSocial' => $social,
            'publishedAt' => $date,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /** A link without its tracking bits, so one story is one story. */
    private static function canonical(string $link): string
    {
        $p = parse_url($link);
        $q = [];
        parse_str($p['query'] ?? '', $q);
        $q = array_filter($q, fn ($k) => ! preg_match('/^(utm_|fbclid|gclid|mc_|ref$|s$|mibextid)/i', (string) $k), ARRAY_FILTER_USE_KEY);
        ksort($q);

        return strtolower(preg_replace('/^www\./', '', (string) ($p['host'] ?? ''))) . rtrim((string) ($p['path'] ?? ''), '/') . ($q ? '?' . http_build_query($q) : '');
    }

    private static function publisher(string $host, string $link, string $creator = ''): string
    {
        foreach (self::PUBLISHERS as $domain => $name) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return $name;
            }
        }
        if (str_contains($host, 'facebook.com')) {
            $first = strtolower((string) explode('/', trim((string) parse_url($link, PHP_URL_PATH), '/'))[0]);

            return isset(self::PAGES[$first]) ? self::PAGES[$first] . ' on Facebook' : 'Facebook';
        }
        // The mother app's feed names each newsroom (dc:creator): "The Chronicle PH", "Traders Union".
        if ($creator !== '' && mb_strlen($creator) <= 60 && ! preg_match('#^https?://#i', $creator)) {
            return Str::limit($creator, 110, '');
        }
        $base = preg_replace('/\.(com|net|org|gov|edu)?\.?(ph)?$/', '', $host);

        return Str::title(str_replace(['-', '.'], ' ', (string) $base)) ?: $host;
    }

    // ------------------------------------------------------------------
    // Which stories
    // ------------------------------------------------------------------

    /** Stories no roundup has featured yet, newest first. */
    public function candidates(): Collection
    {
        $since = now()->subDays(self::WINDOW_DAYS);
        $lastTo = DB::table('as_news_runs')->where('status', 'created')->max('rangeTo');
        if ($lastTo && Carbon::parse($lastTo)->subDay()->gt($since)) {
            $since = Carbon::parse($lastTo)->subDay();
        }

        return DB::table('as_news_items')->whereNull('featuredPageId')
            ->where('publishedAt', '>=', $since)->where('publishedAt', '<=', now()->addHours(12))
            ->orderByDesc('publishedAt')->limit(self::CHECK_MAX)->get()
            // The same title word for word under two links: the first one stays (the check finds the rest).
            ->unique(fn ($r) => Str::slug((string) $r->title))->values();
    }

    /**
     * THE SAME NEWS, TOLD AGAIN (2026-10-16, the owner: "check if an article
     * was already posted to avoid redundancy especially since these are news
     * sites, then you might have multiple same news on the different news
     * site"). The cheapest model (AiSetting::cheap, the owner: "the checking
     * part uses the cheap ai model") reads the new stories' titles beside the
     * stories posted in the last POSTED_DAYS days and names the repeats.
     *
     *  - New stories that only tell again what a posted story told are set
     *    aside for good: featured with the page that told it, sameAsId the
     *    story they repeat. A real development is new news, not a repeat.
     *  - New stories that tell the same news as each other become one story,
     *    told by its best report (worth()), the other newsrooms beside it on
     *    the page so a reader picks where to read it.
     *
     * When the check cannot answer, nothing is lost: every story goes on as
     * it did before the check. Its cost is in the ledger as news-check.
     *
     * @return array{stories: Collection, also: array<int, list<int>>, repeats: int, told?: array<int, int>, merged: int, ok: bool}
     */
    public function sameNews(Collection $items, ?int $runId = null): array
    {
        $plain = ['stories' => $items->take(self::WRITE_MAX)->values(), 'also' => [], 'repeats' => 0, 'merged' => 0, 'ok' => false];
        if ($items->count() < 2) {
            return $plain;
        }
        $posted = DB::table('as_news_items')->whereNotNull('featuredPageId')->when(self::remembersSame(), fn ($q) => $q->whereNull('sameAsId'))
            ->where('featuredAt', '>=', now()->subDays(self::POSTED_DAYS))->orderByDesc('featuredAt')->limit(80)
            ->get(['id', 'title', 'source', 'publishedAt', 'featuredPageId']);
        $line = fn ($r, bool $new) => json_encode(array_filter([
            'id' => (int) $r->id,
            'src' => $new ? $r->source : null,
            'date' => $r->publishedAt ? Carbon::parse($r->publishedAt)->timezone('Asia/Manila')->format('M j') : null,
            'title' => Str::limit((string) $r->title, 170, ''),
            'about' => $new && ! empty($r->summary) ? Str::limit((string) $r->summary, 170, '') : null,
        ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $prompt = "Below are the NEW stories our feeds collected for a farm news page in the Philippines (one JSON object per line), and the stories the page already POSTED in the last " . self::POSTED_DAYS . " days.\n"
            . "Many newsrooms report the same news, and feeds bring it back again. Find the repeats:\n"
            . "- NEW stories belong in one group when they report the same news: the same event, announcement, decision, report or figures, even worded differently or from different newsrooms. Repeated bulletins about the same storm or weather system (its track, signals, rain and forecasts) are the same news.\n"
            . "  For example: two newsrooms on the same storm's track or forecast, even when only one names it; the morning and afternoon bulletins of the same weather office; reports of the same protest, rally, fine, launch, ban or figures.\n"
            . "- Different news on the same topic is NOT a repeat: two different price changes, two different storms, the same program in two different provinces.\n"
            . "- A group, or a single NEW story, that only tells again what a POSTED story told gets \"posted\": that POSTED story's id. A new turn in the story is new news and gets \"posted\": null: something now declared, approved, signed, landed, arrived or changed again, or new figures. When in doubt, null.\n"
            . "Go through the list story by story and compare each one with every other before you answer.\n\n"
            . "NEW:\n" . $items->map(fn ($r) => $line($r, true))->implode("\n") . "\n\n"
            . "POSTED:\n" . ($posted->isNotEmpty() ? $posted->map(fn ($r) => $line($r, false))->implode("\n") : '(none)') . "\n\n"
            . "List only the repeats: groups of two or more NEW stories, and NEW stories that repeat a POSTED one. Leave out every story that stands alone. Use each NEW id once at most.\n"
            . 'Return ONLY this JSON, no fences, no commentary: {"groups": [{"ids": [101, 105], "posted": null}, {"ids": [110], "posted": 55}]}';
        // The cheapest model, allowed a little thinking: comparing sixty stories pair by pair is more than a glance.
        $settings = AiSetting::current()->cheap('low');
        $result = $this->ai->askForJson($settings, $prompt, 2500, fn (string $t) => self::parseGroups($t),
            ['system' => 'You sort farm news stories for a news desk in the Philippines. You answer only with JSON.', 'timeout' => 90, 'retryAfterTimeout' => false]);
        if ((int) ($result['tokensIn'] ?? 0) > 0) {
            try {
                AiUsage::record('news-check', 0, 0, $runId, $settings, $result, 0);
            } catch (\Throwable $e) {
            }
        }
        if (! is_array($result['data'] ?? null)) {
            return $plain;
        }

        $byId = $items->keyBy('id');
        $told = $posted->keyBy('id');
        $taken = [];
        $repeats = 0;
        $also = [];
        $drop = [];
        $toldIds = [];
        foreach ($result['data']['groups'] as $g) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($g['ids'] ?? [])), fn ($id) => isset($byId[$id]) && ! isset($taken[$id]))));
            if (! $ids) {
                continue;
            }
            foreach ($ids as $id) {
                $taken[$id] = true;
            }
            $was = isset($g['posted']) && is_numeric($g['posted']) && isset($told[(int) $g['posted']]) ? $told[(int) $g['posted']] : null;
            if ($was) {
                // Told already: set aside with the page that told it.
                DB::table('as_news_items')->whereIn('id', $ids)->whereNull('featuredPageId')
                    ->update(['featuredPageId' => $was->featuredPageId, 'featuredAt' => now(), 'updated_at' => now()] + (self::remembersSame() ? ['sameAsId' => (int) $was->id] : []));
                $repeats += count($ids);
                foreach ($ids as $id) {
                    $drop[$id] = true;
                    $toldIds[$id] = (int) $was->id;
                }

                continue;
            }
            if (count($ids) < 2) {
                continue;
            }
            $group = collect($ids)->map(fn ($id) => $byId[$id])->sort(fn ($a, $b) => [self::worth($b), (string) $b->publishedAt] <=> [self::worth($a), (string) $a->publishedAt])->values();
            $lead = (int) $group->first()->id;
            $also[$lead] = $group->slice(1)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            foreach ($also[$lead] as $id) {
                $drop[$id] = true;
            }
        }
        $stories = $items->reject(fn ($r) => isset($drop[(int) $r->id]))->take(self::WRITE_MAX)->values();
        $also = array_intersect_key($also, array_flip($stories->pluck('id')->map(fn ($id) => (int) $id)->all()));

        return ['stories' => $stories, 'also' => $also, 'repeats' => $repeats, 'told' => $toldIds, 'merged' => array_sum(array_map('count', $also)), 'ok' => true];
    }

    /** Whether the stories remember the story they repeat (the column comes with the 2026-10-17 migration). */
    private static function remembersSame(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('as_news_items', 'sameAsId');
    }

    /** The check's answer: {"groups": [...]}, or null when it cannot be read. */
    private static function parseGroups(string $text): ?array
    {
        $t = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($text));
        $start = strpos((string) $t, '{');
        $end = strrpos((string) $t, '}');
        if ($start === false || $end === false) {
            return null;
        }
        $d = json_decode(substr((string) $t, $start, $end - $start + 1), true);

        return is_array($d) && is_array($d['groups'] ?? null) ? ['groups' => array_values(array_filter($d['groups'], 'is_array'))] : null;
    }

    /** Which report of the same news tells it best: a newsroom's own page, in English, with a picture and the most words. */
    private static function worth(object $r): int
    {
        return (! empty($r->isSocial) ? 0 : 4) + (! empty($r->imageUrl) ? 2 : 0) + (mb_strlen((string) ($r->summary ?? '')) > 120 ? 1 : 0)
            + (in_array((string) $r->source, self::PUBLISHERS, true) ? 1 : 0)
            // The page is in English: a title in Cebuano or Tagalog is another report's to lead.
            + (preg_match('/\b(the|of|for|to|in|on|and|as|with|from|amid|over|by)\b/i', (string) $r->title) ? 3 : 0);
    }

    /** "A", "A and B", "A, B and C". */
    private static function andList(array $words): string
    {
        $words = array_values($words);
        if (count($words) < 2) {
            return (string) ($words[0] ?? '');
        }

        return implode(', ', array_slice($words, 0, -1)) . ' and ' . end($words);
    }

    /** A story and the other newsrooms' reports of the same news, each newsroom once, the best first. */
    private static function outlets(object $item, array $also, ?Collection $pool): Collection
    {
        $more = collect($also[(int) $item->id] ?? [])->map(fn ($id) => $pool[$id] ?? null)->filter();

        return collect([$item])->merge($more)->unique(fn ($r) => mb_strtolower(trim((string) $r->source)))->values()->take(self::OUTLETS_MAX);
    }

    // ------------------------------------------------------------------
    // The writing
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, page?: array, used?: list<int>, range?: array, error?: string, skip?: bool, result: array}
     */
    public function write(Collection $items, array $also = [], ?Collection $pool = null): array
    {
        $pool = ($pool ?? $items)->keyBy('id');
        // Gemini Flash, not Pro (2026-10-12): a roundup rewrites the stories' own facts.
        $settings = AiSetting::current()->forField('PH')->fast();
        $byId = $items->keyBy('id');
        $from = Carbon::parse($items->min('publishedAt'))->timezone('Asia/Manila');
        $to = Carbon::parse($items->max('publishedAt'))->timezone('Asia/Manila');
        // A daily roundup is dated today, not by the span of its stories.
        $range = self::today();
        $keywords = SeoKeywords::candidates($items->pluck('title')->implode(' ') . ' agriculture farm news philippines palay rice', 18)
            // A price search belongs to its permanent page, never to a dated post (PriceHomes).
            ->reject(fn ($k) => \App\Support\PriceHomes::ownsPhrase((string) $k->keyword))
            ->map(fn ($k) => $k->keyword . ' (' . number_format((int) $k->volume) . ' searches)')->all();
        $usedFocus = AsSitePage::query()->where('section', 'blog')->whereNotNull('focusKeyword')->pluck('focusKeyword')->map(fn ($f) => mb_strtolower($f))->unique()->values()->all();

        $prompt = $this->prompt($items, $range, $keywords, $usedFocus, $also, $pool);
        $parse = fn (string $t) => $this->parse($t);
        // The news is reported as it is: an agency in a story stays (GovSource, the owner 2026-10-17).
        $result = $this->ai->askForJson($settings, $prompt, 9000, $parse, ['keepAgencies' => true]);
        if (! is_array($result['data'] ?? null)) {
            return ['ok' => false, 'error' => $result['error'] ?? 'The roundup came back unreadable.', 'result' => $result];
        }
        $data = $result['data'];
        $built = $this->build($data, $byId, $also, $pool);
        if (count($built['used']) < self::MIN_STORIES) {
            return ['ok' => false, 'skip' => true, 'error' => 'Anee found fewer than ' . self::MIN_STORIES . ' stories worth a farmer\'s time.', 'result' => $result];
        }

        // The house rules, checked, and our own words (no stretch of a report copied, CopyCheck);
        // one round back to fix what is missed.
        $problems = array_merge(PageWriter::audit($built['page']), $this->copied($data, $byId, $also, $pool)['problems']);
        if (self::focusTaken($built['page'], $usedFocus)) {
            $problems[] = 'The focus keyphrase "' . $built['page']['focusKeyword'] . '" is taken: it is already used or it is a price search that belongs to our permanent price pages. Choose another about the top story, and put it in the title, the excerpt and one heading.';
        }
        if ($problems) {
            $fix = $this->ai->askForJson($settings, $this->repair($data, $problems), 9000, $parse, ['keepAgencies' => true]);
            foreach (['tokensIn', 'tokensOut'] as $k) {
                $result[$k] = (int) ($result[$k] ?? 0) + (int) ($fix[$k] ?? 0);
            }
            if (is_array($fix['data'] ?? null)) {
                $again = $this->build($fix['data'], $byId, $also, $pool);
                $left = count(PageWriter::audit($again['page'])) + count($this->copied($fix['data'], $byId, $also, $pool)['problems']) + (self::focusTaken($again['page'], $usedFocus) ? 1 : 0);
                if (count($again['used']) >= self::MIN_STORIES && $left < count($problems)) {
                    $built = $again;
                    $data = $fix['data'];
                }
            }
        }
        // What still copies a report after the repair is never saved: the story leaves the page, and
        // a page whose own title or opening copies one is not written at all.
        $copied = $this->copied($data, $byId, $also, $pool);
        if ($copied['page']) {
            return ['ok' => false, 'error' => 'The roundup kept a report\'s own sentences in its ' . implode(', ', $copied['page']) . '.', 'result' => $result];
        }
        if ($copied['stories'] || $copied['drop']) {
            $data = self::without($data, $copied['stories'], $copied['drop']);
            $built = $this->build($data, $byId, $also, $pool);
            if (count($built['used']) < self::MIN_STORIES) {
                return ['ok' => false, 'skip' => true, 'error' => 'Too few stories were left in our own words.', 'result' => $result];
            }
        }
        // Still taken after being told: the page is named for the day instead of competing with our own pages.
        if (self::focusTaken($built['page'], $usedFocus)) {
            $built['page'] = self::namedForTheDay($built['page']);
        }
        $used = $built['used'];
        $span = collect($used)->map(fn ($id) => Carbon::parse($byId[$id]->publishedAt));

        return ['ok' => true, 'page' => $built['page'], 'used' => $used, 'range' => [$span->min(), $span->max()], 'result' => $result,
            'also' => array_intersect_key($also, array_flip($used))];
    }

    /** The focus another page already has, or a price search only a permanent page may aim at (PriceHomes, 2026-11-05). */
    private static function focusTaken(array $page, array $usedFocus): bool
    {
        $focus = mb_strtolower(trim((string) ($page['focusKeyword'] ?? '')));

        return $focus === '' || in_array($focus, $usedFocus, true) || \App\Support\PriceHomes::ownsPhrase($focus);
    }

    private static function namedForTheDay(array $page): array
    {
        $day = now('Asia/Manila')->format('F j');
        $old = (string) ($page['focusKeyword'] ?? '');
        $clean = fn (string $s) => $old === '' ? $s : trim(preg_replace('/^[\s:,]+|[\s:,]+$/u', '', str_ireplace($old, '', $s)));
        $page['focusKeyword'] = 'farm news ' . $day;
        $page['title'] = Str::limit(Str::ucfirst($clean((string) $page['title'])) . ': Farm News for ' . now('Asia/Manila')->format('F j, Y'), 180, '');
        $tail = ': Farm News, ' . $day;
        $page['metaTitle'] = PageWriter::cut(Str::ucfirst($clean((string) $page['metaTitle'])), 60 - mb_strlen($tail)) . $tail;
        // The address follows the new name (2026-11-18): it kept the dropped focus ("palay-rice-2026-11-12" for
        // "Water Alerts and Visayas Farm: Farm News, November 12"), which a URL audit failed for sharing no word.
        $page['slug'] = self::daySlug($page['metaTitle'], now('Asia/Manila')->format('Y-m-d'));

        return $page;
    }

    /**
     * A roundup named for its day, as an address: the news words of its SEO title, then "farm news" and the date.
     * "El Nino Drought and P884M Cane Aid: Farm News, November 5" is el-nino-drought-p884m-cane-aid-farm-news-2026-11-05.
     */
    public static function daySlug(string $metaTitle, string $date): string
    {
        $news = preg_replace('/:\s*Farm News.*$/iu', '', $metaTitle);
        $words = array_values(array_filter(explode('-', Str::slug($news)), fn ($w) => $w !== '' && ! in_array($w, ['and', 'the', 'of', 'plus', 'farm', 'news'], true)));
        $base = '';
        foreach ($words as $w) {
            if (strlen($base . '-' . $w) > 44) {
                break;
            }
            $base = ltrim($base . '-' . $w, '-');
        }

        return ($base !== '' ? $base . '-' : '') . 'farm-news-' . $date;
    }

    /** "September 28 to October 7, 2026", "October 1 to 7, 2026". */
    /** Today in Manila, as a roundup is dated: "October 12, 2026". */
    public static function today(): string
    {
        return now('Asia/Manila')->format('F j, Y');
    }

    public static function range(Carbon $from, Carbon $to): string
    {
        if ($from->isSameDay($to)) {
            return $to->format('F j, Y');
        }
        if ($from->isSameMonth($to)) {
            return $from->format('F j') . ' to ' . $to->format('j, Y');
        }

        return $from->format('F j') . ' to ' . $to->format('F j, Y');
    }

    private function prompt(Collection $items, string $range, array $keywords, array $usedFocus, array $also = [], ?Collection $pool = null): string
    {
        $list = $items->map(function ($r) use ($also, $pool) {
            // The same news from other newsrooms (sameNews): one story, more facts to draw on.
            $more = collect($also[(int) $r->id] ?? [])->map(fn ($id) => $pool[$id] ?? null)->filter();

            return json_encode(array_filter([
                'id' => $r->id,
                'date' => Carbon::parse($r->publishedAt)->timezone('Asia/Manila')->format('M j'),
                'source' => $r->source,
                'title' => $r->title,
                'summary' => $r->summary ? Str::limit($r->summary, 400) : null,
                'social' => $r->isSocial ? 'a social media video post' : null,
                'alsoReportedBy' => $more->pluck('source')->unique()->reject(fn ($s) => $s === $r->source)->values()->all() ?: null,
                'otherReports' => $more->filter(fn ($m) => ! empty($m->summary))->take(2)->map(fn ($m) => Str::limit((string) $m->summary, 220))->values()->all() ?: null,
            ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        })->implode("\n");

        return "You are writing anee.io's \"Latest in Agriculture\" farm news roundup for farmers in the Philippines, for {$range}.\n"
            . "Below are the news stories our feeds collected (one JSON object per line). You only have each story's title, source, date and a short description: use nothing else as fact. A story with alsoReportedBy was carried by those newsrooms too: it is ONE story, and its otherReports are more facts you may use.\n\n"
            . $list . "\n\n"
            . "--- What to do ---\n"
            . "1. Pick the " . self::MIN_STORIES . ' to ' . self::MAX_STORIES . " stories that matter most to a Filipino farmer: rice and palay, corn, vegetables, prices of farm goods, fertilizer and fuel costs, weather and typhoons, government programs and aid, trade and imports, research a farmer can use. Leave out stories with nothing for a farmer, and when two stories report the same news, keep one.\n"
            . "2. Group them by theme, 2 to 5 themes, never one story per theme unless it stands alone. Each theme gets an H2 heading in Title Case that names the topic exactly (for example \"Palay Prices and Rice Supply\", \"Fuel and Farm Costs\", \"Weather and Typhoon Watch\", \"Help From the Government\", \"Exports and Markets\"). Order the themes by how much they matter to a farmer this week.\n"
            . "3. For every story: a headline in your own words (at most 12 words, Title Case) that keeps the story's key terms exact (a cartel stays a cartel, a fine stays a fine), a summary of the core facts in your own words in 1 or 2 sentences, and the \"so what\": 2 or 3 sentences on why this news matters to a Filipino farmer and what they can do about it, in plain field terms (palay, cavans, hectares, inputs, the planting window, the harvest). The so what is our own commentary: it is what makes this page worth reading. Never add a number, name or claim that is not in the story given.\n"
            . "   Then soWhatTl: the same so what in Taglish, for the page's Taglish tab beside the English one (a farmer reads one or the other, so it says what soWhat says):\n"
            . preg_replace('/^/m', '   ', NewsTaglish::rules(NewsTaglish::PAGE_CHARS))
            . "   Our own words, always: never copy a sentence, or a stretch of " . CopyCheck::RUN . " words or more, from a story's title, description or otherReports, in a headline, summary, so what, the title, the excerpt, the intro, the actions or the faq. Read the facts, then say them your way in plain words. Only names (people, places, agencies, storms, products), numbers, prices and dates stay exactly as the story has them. A part that still copies a report is taken off the page.\n"
            . "4. The title: lead with the most important story in specific words, then the rest (for example \"Palay Stocks Fall Before Harvest, Plus Fuel Prices and Typhoon Watch\"). Never a generic \"news roundup\" title. It must contain the focus keyphrase.\n"
            . "5. The excerpt: the first paragraph, 2 or 3 sentences, naming today's date ({$range}) and the top story, with the focus keyphrase.\n"
            . "6. The intro: one short paragraph on what today's news means for farm work.\n"
            . "7. actions: 3 to 5 short, concrete things a farmer can do this week because of today's news.\n"
            . "8. faq: 3 to 5 questions farmers would ask about today's news, with direct answers drawn from the stories.\n"
            . "9. links: 3 to 5 of our own related pages from the list below that a reader of these stories would want next.\n"
            . "\n--- Focus keyphrase ---\nChoose one focus keyphrase a farmer would search for about the top story or today's farm news, 2 to 5 words, preferably a keyword from the list below. Never a phrase about palay, rice or fertilizer prices: those searches belong to our permanent price pages (/blog/palay-price-philippines and /blog/fertilizer-price-philippines), so report a price story in its own words without aiming the title at the search. Never one of these, already used: " . ($usedFocus ? implode(', ', array_slice($usedFocus, 0, 60)) : 'none') . ".\n"
            . PageWriter::voiceRules('en')
            . PageWriter::seoRules('', '900 to 1500', $keywords)
            . "\n--- Links ---\nInternal links go only in the links list (url from these pages):\n" . PageWriter::urlMap() . "\n"
            . PageWriter::honestRules()
            . "The cta: a title and a text of one sentence then two or three short benefit lines, each on its own line, on how anee.io helps a farmer act on news like this (the season calendar, Anee the smart farm technician, the weather per lot). anee.io has no free plan, so never call it free and never name a plan.\n"
            . "\n--- Answer ---\nReturn ONLY this JSON object, no fences, no commentary. Use the story ids exactly as given:\n"
            . '{"title": "...", "slug": "words-of-the-keyphrase", "metaTitle": "...", "metaDescription": "...", "focusKeyword": "...", "mainKeywords": ["1 or 2"], "keywordsUsed": ["..."], '
            . '"excerpt": "...", "intro": "...", "themes": [{"heading": "...", "stories": [{"id": 0, "headline": "...", "summary": "...", "soWhat": "...", "soWhatTl": "..."}]}], '
            . '"actionsHeading": "an H2 for the actions", "actions": ["..."], "faqHeading": "an H2 for the questions", "faq": [{"q": "...", "a": "..."}], '
            . '"links": [{"label": "...", "url": "/path"}], "cta": {"title": "...", "text": "..."}}';
    }

    private function repair(array $data, array $problems): string
    {
        return "You wrote this farm news roundup for anee.io (JSON below). It breaks these rules:\n- " . implode("\n- ", $problems) . "\n\n"
            . "Fix every one. Keep the stories, their ids, the facts and the order, and each story's soWhatTl in Taglish (where a Tagalog word keeps its own hyphen). Keep the house rules: plain words, no dashes, no semicolons, keywords in natural word order. "
            . "The theme headings and actionsHeading and faqHeading are the page's H2 headings: put the focus keyphrase in one of them.\n\n"
            . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n\nReturn ONLY the corrected JSON object in the same format, no fences, no commentary.";
    }

    /**
     * Where the writing copies a report (2026-10-17, the owner: our own words, never the
     * source's): a stretch of CopyCheck::RUN or more ordinary words shared with the feed's own
     * title and description (and the other newsrooms' reports of the same news). Names, dates
     * and numbers stay exact and do not count.
     *
     * @return array{problems: list<string>, stories: list<int>, page: list<string>, drop: list<string>}
     */
    private function copied(array $d, Collection $byId, array $also = [], ?Collection $pool = null): array
    {
        $pool = ($pool ?? $byId)->keyBy('id');
        $out = ['problems' => [], 'stories' => [], 'page' => [], 'drop' => []];
        $all = [];
        foreach ((array) ($d['themes'] ?? []) as $theme) {
            foreach ((array) ($theme['stories'] ?? []) as $s) {
                $id = (int) ($s['id'] ?? 0);
                if (! is_array($s) || ! isset($byId[$id])) {
                    continue;
                }
                $item = $byId[$id];
                $src = [(string) $item->title, (string) ($item->summary ?? '')];
                foreach ((array) ($also[$id] ?? []) as $other) {
                    if (isset($pool[$other])) {
                        $src[] = (string) $pool[$other]->title;
                        $src[] = (string) ($pool[$other]->summary ?? '');
                    }
                }
                $all = array_merge($all, $src);
                foreach (['headline', 'summary', 'soWhat', 'soWhatTl'] as $f) {
                    $run = CopyCheck::first((string) ($s[$f] ?? ''), $src);
                    if ($run !== null) {
                        $out['problems'][] = "Story {$id}'s {$f} repeats the report word for word (\"{$run}\"). Say it in your own words, keeping the names, numbers and dates exact.";
                        $out['stories'][] = $id;
                    }
                }
            }
        }
        if (! $all) {
            return $out;
        }
        foreach (['title', 'excerpt', 'metaDescription', 'metaTitle'] as $f) {
            $run = CopyCheck::first((string) ($d[$f] ?? ''), $all);
            if ($run !== null) {
                $out['problems'][] = "The {$f} repeats a report word for word (\"{$run}\"). Say it in your own words.";
                $out['page'][] = $f;
            }
        }
        $more = ['intro' => (string) ($d['intro'] ?? '')];
        foreach (array_values((array) ($d['actions'] ?? [])) as $i => $a) {
            $more["actions.{$i}"] = (string) $a;
        }
        foreach (array_values((array) ($d['faq'] ?? [])) as $i => $f) {
            $more["faq.{$i}"] = is_array($f) ? trim(($f['q'] ?? '') . "\n" . ($f['a'] ?? '')) : '';
        }
        foreach ($more as $f => $text) {
            $run = CopyCheck::first($text, $all);
            if ($run !== null) {
                $out['problems'][] = "The {$f} repeats a report word for word (\"{$run}\"). Say it in your own words.";
                $out['drop'][] = $f;
            }
        }
        $out['stories'] = array_values(array_unique($out['stories']));

        return $out;
    }

    /** The answer without the stories and parts that still copy a report. */
    private static function without(array $d, array $storyIds, array $drop): array
    {
        foreach ((array) ($d['themes'] ?? []) as $t => $theme) {
            $d['themes'][$t]['stories'] = array_values(array_filter((array) ($theme['stories'] ?? []),
                fn ($s) => is_array($s) && ! in_array((int) ($s['id'] ?? 0), $storyIds, true)));
        }
        if (in_array('intro', $drop, true)) {
            $d['intro'] = '';
        }
        foreach (['actions', 'faq'] as $list) {
            $d[$list] = array_values(array_filter(array_values((array) ($d[$list] ?? [])),
                fn ($v, $i) => ! in_array("{$list}.{$i}", $drop, true), ARRAY_FILTER_USE_BOTH));
        }

        return $d;
    }

    private function parse(string $text): ?array
    {
        $t = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($text));
        $start = strpos($t, '{');
        $end = strrpos($t, '}');
        if ($start === false || $end === false) {
            return null;
        }
        $d = json_decode(substr($t, $start, $end - $start + 1), true);

        return is_array($d) && ! empty($d['title']) && is_array($d['themes'] ?? null) && $d['themes'] ? $d : null;
    }

    /**
     * The page, built from the model's words and the feed's facts: every
     * story's link, source and picture come from the story itself.
     *
     * @return array{page: array, used: list<int>}
     */
    private function build(array $d, Collection $byId, array $also = [], ?Collection $pool = null): array
    {
        $pool = ($pool ?? $byId)->keyBy('id');
        $c = fn ($s) => ArticleStyle::clean((string) $s);
        $known = PageWriter::knownPaths();
        $blocks = [];
        $used = [];
        $hero = null;
        $sources = [];
        $pictures = 0;

        foreach ((array) $d['themes'] as $theme) {
            $stories = array_values(array_filter((array) ($theme['stories'] ?? []), fn ($s) => is_array($s) && isset($byId[(int) ($s['id'] ?? 0)])
                && ! in_array((int) $s['id'], $used, true)));
            if (! $stories || trim((string) ($theme['heading'] ?? '')) === '') {
                continue;
            }
            $blocks[] = ['type' => 'heading', 'level' => 2, 'text' => $c($theme['heading'])];
            foreach ($stories as $s) {
                if (count($used) >= self::MAX_STORIES) {
                    break;
                }
                $item = $byId[(int) $s['id']];
                $used[] = (int) $item->id;
                $when = Carbon::parse($item->publishedAt)->timezone('Asia/Manila')->format('F j');
                $blocks[] = ['type' => 'heading', 'level' => 3, 'text' => $c($s['headline'] ?? $item->title)];
                $picture = $pictures < 7 ? $this->picture($item->imageUrl) : null;
                if ($picture && $hero === null) {
                    // The top story's picture leads the page; it is not shown twice.
                    $hero = ['src' => $picture, 'alt' => $c($s['headline'] ?? $item->title) . ', a photo from ' . $item->source,
                        'credit' => '© ' . $item->source . ', from the [original report](' . $item->link . ')'];
                } elseif ($picture) {
                    $pictures++;
                    $blocks[] = ['type' => 'image', 'style' => 'news', 'src' => $picture, 'alt' => $c($s['headline'] ?? $item->title),
                        'caption' => 'Photo © ' . $item->source . '. [See the original report](' . $item->link . ')'];
                }
                $blocks[] = ['type' => 'text', 'text' => $c($s['summary'] ?? '')];
                if (trim((string) ($s['soWhat'] ?? '')) !== '') {
                    $call = ['type' => 'callout', 'tone' => 'tip', 'title' => self::SO_WHAT, 'text' => $c($s['soWhat'])];
                    // Its Taglish beside it (2026-10-17): the page and the Tech Blog show the two as tabs.
                    $tl = NewsTaglish::tidy((string) ($s['soWhatTl'] ?? ''));
                    if (mb_strlen($tl) >= 20) {
                        $call['textTl'] = $tl;
                    }
                    $blocks[] = $call;
                }
                // The same news from several newsrooms (2026-10-16, the owner): each one a small icon to pick.
                $outlets = self::outlets($item, $also, $pool);
                if ($outlets->count() > 1) {
                    $blocks[] = ['type' => 'text', 'text' => '**' . $outlets->count() . ' newsrooms, ' . $when . '.** Read it at '
                        . self::andList($outlets->map(fn ($o) => '[' . str_replace(['[', ']'], '', (string) $o->source) . '](' . $o->link . ')')->all()) . '.'];
                } else {
                    $blocks[] = ['type' => 'text', 'text' => '**' . $item->source . ', ' . $when . '.** [Read the full report at ' . $item->source . '](' . $item->link . ')'];
                }
                foreach ($outlets as $o) {
                    // A feed title can carry a web address or a broken one at its end ("... https:/."): words only.
                    $title = trim((string) preg_replace(['#\s*https?:/*\S*#i', '#\s*www\.\S+#i', '#[\s.:,;]+$#'], ['', '', ''], (string) $o->title));
                    $sources[] = ['label' => $o->source . ': ' . $c($title !== '' ? $title : (string) $o->title), 'url' => $o->link];
                }
            }
        }

        // What to do, the call, the questions, the next pages, the sources.
        $actions = array_values(array_filter(array_map($c, (array) ($d['actions'] ?? []))));
        if ($actions) {
            $blocks[] = ['type' => 'heading', 'level' => 2, 'text' => $c($d['actionsHeading'] ?? 'What to Do on Your Farm This Week')];
            $blocks[] = ['type' => 'list', 'ordered' => false, 'items' => $actions];
        }
        $cta = (array) ($d['cta'] ?? []);
        $blocks[] = ['type' => 'cta', 'title' => $c($cta['title'] ?? 'Act on the news before it reaches your field'),
            'text' => $c($cta['text'] ?? "anee.io keeps your season, your weather and Anee in one place.\nEvery task dated from each lot's own day zero\nThe weather forecast for every lot\nAnee, the smart farm technician, in Tagalog or English"),
            'label' => 'Start now', 'url' => '/signup'];
        $faq = array_values(array_filter((array) ($d['faq'] ?? []), fn ($f) => is_array($f) && trim((string) ($f['q'] ?? '')) !== '' && trim((string) ($f['a'] ?? '')) !== ''));
        if ($faq) {
            $blocks[] = ['type' => 'heading', 'level' => 2, 'text' => $c($d['faqHeading'] ?? 'Questions About This Week\'s Farm News')];
            $blocks[] = ['type' => 'faq', 'items' => array_map(fn ($f) => ['q' => $c($f['q']), 'a' => $c($f['a'])], $faq)];
        }
        $links = array_values(array_filter((array) ($d['links'] ?? []), fn ($l) => is_array($l)
            && in_array(rtrim((string) strtok((string) ($l['url'] ?? ''), '#?'), '/') ?: '/', $known, true)));
        if ($links) {
            $blocks[] = ['type' => 'links', 'title' => 'Read next', 'items' => array_map(fn ($l) => ['label' => $c($l['label'] ?? $l['url']), 'url' => (string) $l['url']], array_slice($links, 0, 6))];
        }
        if ($sources) {
            $blocks[] = ['type' => 'sources', 'items' => $sources];
        }

        // Up top: what this is, before the first story.
        $range = self::today();
        $names = collect($used)->flatMap(fn ($id) => self::outlets($byId[$id], $also, $pool)->pluck('source'))->unique()->values();
        $from = $names->count() > 5 ? $names->count() . ' newsrooms, among them ' . self::andList($names->take(3)->all()) : self::andList($names->all());
        $lead = [['type' => 'callout', 'tone' => 'info', 'title' => 'Farm news for ' . $range,
            'text' => count($used) . ' stories from ' . $from . '. Each one comes with what it means for your farm and a link to the full report.']];
        if (trim((string) ($d['intro'] ?? '')) !== '') {
            $lead[] = ['type' => 'text', 'text' => $c($d['intro'])];
        }
        $blocks = array_merge($lead, $blocks);

        $focus = $c($d['focusKeyword'] ?? '');
        $title = $c($d['title']);
        // The address from the focus keyphrase first (2026-12-15): Anee's own "slug" once named a page about El Nino
        // losses in Cebu rice-variety-philippines, and a site checker found the address and the title disagreed.
        $slug = Str::slug($focus ?: ((string) ($d['slug'] ?? '') ?: $title));
        $slug = Str::limit(trim($slug, '-'), 70, '') . '-' . now('Asia/Manila')->format('Y-m-d');

        return ['used' => $used, 'page' => [
            'title' => Str::limit(Str::ucfirst($title), 180, ''),
            'slug' => $slug,
            'metaTitle' => Str::ucfirst(PageWriter::cut($c($d['metaTitle'] ?? $title), 60)),
            'metaDescription' => PageWriter::cut($c($d['metaDescription'] ?? ''), 156),
            'focusKeyword' => Str::limit($focus, 120, ''),
            'mainKeywords' => array_values(array_slice(array_filter(array_map($c, (array) ($d['mainKeywords'] ?? []))), 0, 2)),
            'keywords' => array_values(array_slice(array_unique(array_filter(array_map($c, array_merge((array) ($d['mainKeywords'] ?? []), (array) ($d['keywordsUsed'] ?? []))), fn ($k) => $k !== '' && ! \App\Support\PriceHomes::ownsPhrase($k))), 0, 12)),
            'excerpt' => $c($d['excerpt'] ?? ''),
            'category' => 'Agriculture News',
            'heroImage' => $hero,
            'blocks' => self::divide(ArticleStyle::cleanBlocks($blocks)),
        ]];
    }

    /**
     * Thin lines between the parts (2026-10-07): before every section (an
     * H2) but the first, and between the stories inside a section (an H3
     * that follows another story). Safe to run twice: a line already there
     * is not doubled.
     */
    public static function divide(array $blocks): array
    {
        $out = [];
        $seenH2 = false;
        $sinceH2 = 0;
        foreach ($blocks as $b) {
            $type = $b['type'] ?? '';
            $last = end($out);
            $after = $last && ($last['type'] ?? '') === 'divider';
            if ($type === 'heading' && (int) ($b['level'] ?? 2) === 2) {
                if ($seenH2 && ! $after) {
                    $out[] = ['type' => 'divider'];
                }
                $seenH2 = true;
                $sinceH2 = 0;
            } elseif ($type === 'heading' && (int) ($b['level'] ?? 2) === 3) {
                if ($sinceH2 > 0 && ! $after) {
                    $out[] = ['type' => 'divider'];
                }
                $sinceH2++;
            }
            $out[] = $b;
        }

        return $out;
    }

    /** A picture we can show: it answers, and it is an image. */
    private function picture(?string $url): ?string
    {
        // A newsroom's stand in (its logo, a filler) is not a picture of the story.
        if (! $url || preg_match('#(logo|filler|placeholder|default[-_]?image|no[-_]?image|blank\.)#i', (string) parse_url($url, PHP_URL_PATH))) {
            return null;
        }
        try {
            $r = Http::timeout(8)->withHeaders(['User-Agent' => 'Mozilla/5.0 (anee.io news roundup)', 'Range' => 'bytes=0-2047'])->get($url);

            return ($r->successful() || $r->status() === 206) && str_starts_with(strtolower((string) $r->header('Content-Type')), 'image/') ? $url : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** The roundup, live under /blog, newest first in its section. */
    private function publish(array $p): AsSitePage
    {
        $slug = $p['slug'];
        $n = 2;
        while (AsSitePage::where('section', 'blog')->where('slug', $slug)->exists()) {
            $slug = $p['slug'] . '-' . $n++;
        }

        $page = AsSitePage::create([
            'section' => 'blog',
            'slug' => $slug,
            'lang' => 'en',
            'category' => $p['category'],
            'title' => $p['title'],
            'metaTitle' => $p['metaTitle'],
            'metaDescription' => $p['metaDescription'],
            'focusKeyword' => $p['focusKeyword'],
            'keywords' => $p['keywords'],
            'excerpt' => $p['excerpt'],
            'heroImage' => $p['heroImage'],
            'blocks' => $p['blocks'],
            'status' => 'published',
            // Newer roundups sort first: the hour since 2026 counted down.
            'sortOrder' => -1 * (int) floor((now()->timestamp - 1767225600) / 3600),
            'publishedAt' => now(),
            'deleteStatus' => 1,
            'showIn' => 'both',
        ]);
        DB::table('as_site_pages')->where('id', $page->id)->update(['kind' => 'roundup']);
        $page->kind = 'roundup';
        \App\Support\PriceHomes::freshen();
        try {
            SeoKeywords::markUsed(SitePages::plain(json_encode($p['blocks'], JSON_UNESCAPED_UNICODE)), $p['keywords']);
        } catch (\Throwable $e) {
        }

        return $page;
    }
}
