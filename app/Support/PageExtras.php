<?php

namespace App\Support;

use App\Models\AsSitePage;

/**
 * What every guide of a kind carries without anyone writing it into each page (2026-12-24, the owner's SEO action
 * plan in the mother app): added when the page is drawn, so a page edited in the mother app or written by DS AXIS
 * gets it too, and the stored blocks never change.
 *
 * - A rice variety page: a "Planting {variety}?" box after the first table and again at the end of the page (a guest
 *   only; behind the members' gate they stand at the end of the open part and below the gate instead, see lift()).
 * - The banana farming guide: the steps from planting to harvest and the cost per hectare, before its first words.
 * - A fertilizer or palay price post: a box after the first table or the first answer (a guest only).
 * - A fertilizer or pest post: "Related" links to two or three matching rice variety or pest pages.
 * - A blog post or a variety page: one line that links the farm management app page.
 * - A guide, post or variety: the farmers' questions on the same subject (a question page lives only in the
 *   database, so no page linked it).
 *
 * Headings keep the anchors of their stored places (their ids are pinned before anything is put in), so the table of
 * contents and links to a #part still land.
 */
final class PageExtras
{
    /** Hybrids farmers search for by name: a rice fertilizer post with no variety of its own links three of them. */
    private const POPULAR_RICE = ['nsic-rc-376h', 'nsic-rc-162h', 'nsic-rc-548h', 'nsic-rc-666h', 'nsic-rc-204h', 'nsic-rc-362h', 'nsic-rc-490h', 'nsic-rc-486h'];

    /** The guides that carry the farmers' questions. */
    private const ASKED_IN = ['blog', 'crops', 'how-to-plant', 'rice-varieties', 'crop-varieties', 'pests', 'diseases'];

    /** A question's asking words, which say nothing of its subject. */
    private const ASKING = ['what', 'how', 'when', 'which', 'why', 'who', 'much', 'many', 'can', 'you', 'your', 'does', 'do', 'are', 'paano', 'ano', 'ilang'];

    /** A crop's names: a question that names one goes to guides that name it. */
    private const CROP_WORDS = [['rice', 'palay', 'bigas'], ['corn', 'mai', 'mais'], ['coffee', 'kape'], ['vegetable', 'gulay'], ['banana', 'saging'],
        ['coconut', 'niyog'], ['sugarcane', 'tubo'], ['mango', 'mangga'], ['tomato', 'kamati'], ['onion', 'sibuya']];

    /** Filipino words read as their English twins, so a Filipino question finds the English guide. */
    private const SAME = ['organikong' => 'organic', 'organiko' => 'organic', 'kusina' => 'kitchen', 'abono' => 'fertilizer'];

    /** Words that are rare in titles but say little of a subject. */
    private const WEAK = ['high', 'low', 'philippine', 'best', 'top', 'new', 'good', 'english', 'tagalog', 'filipino', '2026', 'per', 'right', 'now'];

    /** The main rice pests: a rice pest post that names too few links these. */
    private const RICE_PESTS = ['rice-bug', 'rice-black-bug', 'rice-stem-borer', 'brown-planthopper', 'rice-leaffolder', 'golden-apple-snail'];

    private const FERT_WORDS = '/fertili[sz]er|\burea\b|potash|pataba|abono|\bnpk\b|14[ -]14[ -]14|16[ -]20[ -]0|21[ -]0[ -]0|ammosul|ammophos|muriate|\bfoliar\b|\bcompost\b/i';

    private const PEST_WORDS = '/insecticide|pesticide|\bpests?\b|\bbugs?\b|borer|hopper|armyworm|\bworms?\b|weevil|atangya|alitangya|\bpeste\b|insects?|\bsnails?\b|kuhol|\brats?\b|\bmites?\b|thrips|aphids?|leaffolder|caseworm/i';

    public static function add(AsSitePage $page, array $blocks, bool $guest): array
    {
        if (! $blocks || ($page->kind ?? null) === 'roundup') {
            return $blocks;
        }
        $stored = $blocks;
        try {
            $blocks = self::pinAnchors(array_values($blocks));
            $text = self::text($page, $blocks);
            $linked = self::linked($blocks);
            $tl = $page->lang === 'tl';
            $blog = $page->section === 'blog';
            $fert = $blog && self::isFertilizer($page);
            $pest = $blog && ! $fert && self::isPest($page);

            if ($page->section === 'crops' && $page->slug === 'banana-farming-philippines') {
                $blocks = self::bananaOpening($blocks);
            }
            if ($guest && $page->section === 'rice-varieties' && ($box = self::varietyBox($page))) {
                $blocks = self::insert($blocks, self::afterFacts($blocks), $box);
            }
            if ($guest && $blog && ($fert || str_contains($page->slug, 'palay-price'))) {
                $at = self::afterFirstAnswer($blocks);
                if ($at !== null && ! self::ctaNear($blocks, $at)) {
                    $blocks = self::insert($blocks, $at, self::fertilizerBox($tl));
                }
            }
            if (($fert || $pest) && ($rel = self::related($page, $blocks, $text, $linked, $fert, $tl))) {
                $blocks = self::insert($blocks, self::linksPlace($blocks), $rel);
            }
            if ($blog && ! isset($linked['/best-farm-management-app-philippines'])) {
                $blocks = self::insert($blocks, self::beforeQuestions($blocks), ['type' => 'text', 'extra' => 'app', 'text' => $tl
                    ? 'Pinaplano mo ba ang buong taniman? Tingnan kung bakit anee.io ang pinipili ng mga magsasaka bilang [farm management app sa Pilipinas](/best-farm-management-app-philippines).'
                    : 'Planning the whole season? See why farmers pick anee.io as the [best farm management app in the Philippines](/best-farm-management-app-philippines).']);
            }
            if (in_array($page->section, ['rice-varieties', 'crop-varieties'], true) && ! isset($linked['/best-farm-management-app-philippines'])) {
                $blocks = self::insert($blocks, self::beforeQuestions($blocks), ['type' => 'text', 'extra' => 'app',
                    'text' => 'Picked your variety? Plan its planting date, fertilizer and harvest with a [farm planning app made for Filipino farmers](/best-farm-management-app-philippines).']);
            }
            if (in_array($page->section, self::ASKED_IN, true)
                && ($asked = self::asked($page, $linked, $tl))) {
                $blocks = self::insert($blocks, self::linksPlace($blocks), $asked);
            }
            // the variety's box once more, at the very end of the page
            if ($guest && $page->section === 'rice-varieties' && ($box = self::varietyBox($page))) {
                $blocks[] = ['extra' => 'plan-end'] + $box;
            }
        } catch (\Throwable $e) {
            report($e);

            return $stored;   // the page as it was stored
        }

        return $blocks;
    }

    /**
     * Behind the members' gate a guest sees only the opening: the variety's box moves from the blurred part to the end
     * of the open one, where it can be read, and the page's closing box to 'after', drawn below the gate.
     */
    public static function lift(array $split): array
    {
        $split['after'] = [];
        foreach ($split['gated'] as $k => $b) {
            if (($b['extra'] ?? null) === 'plan') {
                unset($split['gated'][$k]);
                $split['open'][$k] = $b;
            } elseif (($b['extra'] ?? null) === 'plan-end') {
                unset($split['gated'][$k]);
                $split['after'][$k] = $b;
            }
        }

        return $split;
    }

    // ------------------------------------------------------------------ the banana guide's opening

    /**
     * The banana guide opens with what its searches ask (2026-12-29): the steps from planting to harvest, then the cost
     * per hectare. A stored page that already opens with a list of its own keeps that one.
     * The steps are the page's own facts and /how-to-plant/banana's. The two costs are published budgets: lakatan 2013,
     * PHP 873,198.05 (the banana industry roadmap 2021 to 2025), and saba, PHP 68,225 for one year (the saba roadmap
     * 2014 to 2018). Their publishers are not named on the page (GovSource).
     */
    private static function bananaOpening(array $blocks): array
    {
        foreach (array_slice($blocks, 0, 4) as $b) {
            if (in_array($b['type'] ?? '', ['list', 'steps'], true)) {
                return $blocks;
            }
        }
        $opening = [
            ['type' => 'heading', 'extra' => 'opening', 'level' => 2, 'id' => 'planting-to-harvest', 'text' => 'How to grow bananas, from planting to harvest'],
            ['type' => 'list', 'extra' => 'opening', 'ordered' => true, 'items' => [
                '**Choose the variety and clean planting material.** Pick [a banana variety](/crop-varieties/banana) your buyer wants, then use disease free tissue culture plantlets or sword suckers from a healthy mat.',
                '**Dig the holes.** Make each one 50 to 60 cm across and 60 to 80 cm deep.',
                '**Plant when the rains begin.** Lakatan stands 2 by 2.5 meters to 3 by 3 meters apart, and saba is commonly set at 4 by 4 meters.',
                '**Weed and feed.** Bananas take out more potassium than any other nutrient, so test the soil first, then count the fertilizer for your own lot with [NPK Plus](/features/npk-plus-calculator).',
                '**Keep one follower sucker.** Cut the others at the ground, so they do not compete with the mother plant.',
                '**Care for the bunch.** Remove the male bud after the last hand opens, prop the plant, and take off diseased leaves.',
                '**Harvest.** Lakatan is ready 12 to 14 weeks after the bunch comes out, and saba after 20 to 24 weeks. From planting, the first bunch takes about 8 to 12 months for lakatan and 15 to 16 months for saba.',
            ]],
            ['type' => 'text', 'extra' => 'opening', 'text' => 'For each job with its day, see [how to plant banana step by step](/how-to-plant/banana).'],
            ['type' => 'heading', 'extra' => 'opening', 'level' => 2, 'id' => 'cost-per-hectare', 'text' => 'How much does banana farming cost per hectare?'],
            ['type' => 'text', 'extra' => 'opening', 'text' => "Published budgets for one hectare run from about PHP 68,000 for a year of saba to about PHP 873,000 to establish lakatan. Both are more than ten years old (lakatan is a 2013 figure, saba is from a 2014 to 2018 industry plan), so expect to pay more today.\n\n"
                . 'The gap comes from the variety, the number of plants, the planting material, the fertilizer and the labor. Before you plant, price each of these in your own town, then record what you really spend in the anee.io [expenses report](/features/expenses-report).'],
        ];
        // the stored opening words get a heading of their own, so they do not read as part of the cost
        if (($blocks[0]['type'] ?? '') !== 'heading') {
            $opening[] = ['type' => 'heading', 'extra' => 'opening', 'level' => 2, 'id' => 'banana-farming-today', 'text' => 'Banana farming in the Philippines today'];
        }

        return array_merge($opening, $blocks);
    }

    // ------------------------------------------------------------------ the boxes

    private static function varietyBox(AsSitePage $page): ?array
    {
        $v = collect(RiceVarieties::all())->firstWhere('slug', $page->slug);
        $name = $v['name'] ?? SitePages::shortTitle($page);
        if ($name === '') {
            return null;
        }
        $trade = trim((string) (($v['tradeNames'] ?? [])[0] ?? ''));

        return ['type' => 'cta', 'extra' => 'plan', 'title' => 'Planting ' . ($trade !== '' ? $trade . ' (' . $name . ')' : $name) . '?',
            'text' => 'Plan your planting dates, fertilizer and harvest in anee.io.',
            'label' => 'Start now', 'url' => '/signup'];
    }

    private static function fertilizerBox(bool $tl): array
    {
        return $tl
            ? ['type' => 'cta', 'extra' => 'fert', 'title' => 'Alamin kung ilang sako talaga ang kailangan mo', 'text' => 'Planuhin ang abono at ani mo sa anee.io.', 'label' => 'Magsimula na', 'url' => '/signup']
            : ['type' => 'cta', 'extra' => 'fert', 'title' => 'Know exactly how many bags you need', 'text' => 'Plan your fertilizer and harvest in anee.io.', 'label' => 'Start now', 'url' => '/signup'];
    }

    // ------------------------------------------------------------------ related pages

    /** Two or three rice variety or pest pages the post names; too few named, those of its crop (popular hybrids, main pests). */
    private static function related(AsSitePage $page, array $blocks, string $text, array $linked, bool $fert, bool $tl): ?array
    {
        // a post that already lists such pages in its links keeps its own list
        foreach ($blocks as $b) {
            if (($b['type'] ?? '') === 'links'
                && count(array_filter((array) ($b['items'] ?? []), fn ($i) => preg_match('#^/(rice-varieties|pests|diseases)/#', (string) ($i['url'] ?? '')))) >= 2) {
                return null;
            }
        }
        $varieties = self::namedVarieties($text);
        $problems = self::namedProblems($text);
        $pick = $fert ? array_merge($varieties, $problems) : array_merge($problems, $varieties);
        $crop = self::mainCrop($text);
        if (count(array_diff($pick, array_keys($linked))) < 2 && $crop !== null) {
            // too few named: the varieties farmers look for (rice fertilizer), else the crop's main pests
            $pool = $crop === 'rice' ? ($fert ? array_map(fn ($s) => '/rice-varieties/' . $s, self::POPULAR_RICE) : array_map(fn ($s) => '/pests/' . $s, self::RICE_PESTS))
                : self::pestsOf($crop);
            if ($pool) {
                $off = crc32($page->slug) % count($pool);
                $pick = array_merge($pick, array_slice($pool, $off), array_slice($pool, 0, $off));
            }
        }
        $items = [];
        foreach (array_unique($pick) as $url) {
            if (isset($linked[$url]) || count($items) >= 3 || ! ($label = self::label($url))) {
                continue;
            }
            $items[] = ['label' => $label, 'url' => $url];
        }
        if (count($items) < 2) {
            return null;
        }
        $kinds = array_unique(array_map(fn ($i) => explode('/', $i['url'])[1], $items));
        $title = $tl ? 'Kaugnay' : (count($kinds) > 1 ? 'Related' : ['rice-varieties' => 'Related rice varieties', 'pests' => 'Related pests', 'diseases' => 'Related diseases'][$kinds[0]] ?? 'Related');

        return ['type' => 'links', 'extra' => 'related', 'title' => $title, 'items' => $items];
    }

    /** The crop a text is mostly about (rice, corn, vegetables or fruits), when it names one at least three times. */
    private static function mainCrop(string $text): ?string
    {
        $counts = [];
        foreach (['rice' => 'palay|rice|bigas', 'corn' => 'corn|mais', 'vegetables' => 'vegetables?|gulay|tomato(?:es)?|kamatis|eggplants?|talong|pechay|cabbages?|repolyo|ampalaya|onions?|sibuyas|peppers?|sili',
            'fruits' => 'fruits?|prutas|mangoes|mangos?|mangga|bananas?|saging|papayas?|citrus|calamansi|coconuts?|niyog|cacao|coffee'] as $crop => $words) {
            $counts[$crop] = preg_match_all('/\b(?:' . $words . ')\b/i', $text);
        }
        arsort($counts);

        return reset($counts) >= 3 ? array_key_first($counts) : null;
    }

    /** A crop's pest pages, then its disease pages, as addresses. */
    private static function pestsOf(string $crop): array
    {
        $out = [];
        foreach (['pests', 'diseases'] as $section) {
            $live = SitePages::inSection($section)->pluck('slug')->flip();
            foreach (ProblemCatalogue::entries($section) as $slug => $e) {
                if (($e['group'] ?? null) === $crop && isset($live[$slug])) {
                    $out[] = '/' . $section . '/' . $slug;
                }
            }
        }

        return $out;
    }

    /** The rice varieties a text names ("Rc 222", "NSIC Rc 666H", "Jackpot 102"), most named first. */
    private static function namedVarieties(string $text): array
    {
        static $codes = null, $trades = null;
        if ($codes === null) {
            $codes = $trades = [];
            foreach (RiceVarieties::all() as $v) {
                if (preg_match('/\bRc\s*(\d+[A-Z]*)\b/i', (string) ($v['name'] ?? ''), $m)) {
                    $codes[strtolower($m[1])] ??= $v['slug'];
                }
                foreach ((array) ($v['tradeNames'] ?? []) as $t) {
                    $t = trim((string) $t);
                    if (mb_strlen($t) >= 5 && preg_match('/\d|\s/', $t)) {
                        $trades[mb_strtolower($t)] ??= $v['slug'];
                    }
                }
            }
        }
        $hits = [];
        if (preg_match_all('/\bRc\s*(\d+[A-Z]*)\b/i', $text, $m)) {
            foreach ($m[1] as $c) {
                if ($slug = $codes[strtolower($c)] ?? null) {
                    $hits[$slug] = ($hits[$slug] ?? 0) + 1;
                }
            }
        }
        $low = mb_strtolower($text);
        foreach ($trades as $t => $slug) {
            if (str_contains($low, $t) && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($t, '/') . '(?![\p{L}\p{N}])/u', $low)) {
                $hits[$slug] = ($hits[$slug] ?? 0) + 2;
            }
        }
        arsort($hits);

        return array_map(fn ($s) => '/rice-varieties/' . $s, array_keys($hits));
    }

    /** The pest and disease pages a text names, by their names and local names, most named first. */
    private static function namedProblems(string $text): array
    {
        static $names = null;
        if ($names === null) {
            $names = [];
            foreach (['pests', 'diseases'] as $section) {
                foreach (SitePages::inSection($section) as $p) {
                    $e = ProblemCatalogue::get($section, $p->slug);
                    if (! $e) {
                        continue;   // an overview of many, not one pest
                    }
                    $words = array_merge([SitePages::shortTitle($p), preg_replace('/\s*\(.*$/', '', (string) $e['name'])],
                        preg_match('/\(([^)]+)\)/', (string) $e['name'], $m) ? [$m[1]] : [], preg_split('/\s*,\s*/', (string) ($e['local'] ?? '')) ?: []);
                    foreach ($words as $w) {
                        $w = mb_strtolower(trim((string) $w));
                        if (mb_strlen($w) >= 4) {
                            $names[$w][] = '/' . $section . '/' . $p->slug;
                        }
                    }
                }
            }
            // the longest name first, so "rice black bug" is counted before "rice bug" can take it
            uksort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        }
        $low = mb_strtolower($text);
        $hits = [];
        foreach ($names as $w => $urls) {
            if (! str_contains($low, $w)) {
                continue;
            }
            $n = preg_match_all('/(?<![\p{L}])' . preg_quote($w, '/') . '(?:s|es)?(?![\p{L}])/u', $low);
            if ($n) {
                $low = preg_replace('/(?<![\p{L}])' . preg_quote($w, '/') . '(?:s|es)?(?![\p{L}])/u', ' ', $low);
                foreach (array_unique($urls) as $u) {
                    $hits[$u] = ($hits[$u] ?? 0) + $n;
                }
            }
        }
        arsort($hits);

        return array_keys($hits);
    }

    /** A page's name for a link, or null when it is not live. */
    private static function label(string $url): ?string
    {
        [, $section, $slug] = array_pad(explode('/', $url, 3), 3, '');
        $p = SitePages::inSection($section)->firstWhere('slug', $slug);

        return $p ? SitePages::shortTitle($p) : null;
    }

    // ------------------------------------------------------------------ the farmers' questions

    /**
     * Up to three of the farmers' questions on what this page is about. Each question goes to the four guides that
     * share most of its address's words, each word weighed by how rare it is across the guides (a "216" or a "weevil"
     * says more than "rice variety", which half the site says), so every question is linked from somewhere and only
     * from pages on its subject.
     */
    private static function asked(AsSitePage $page, array $linked, bool $tl): ?array
    {
        $items = [];
        foreach (self::questionMap()[$page->section . '/' . $page->slug] ?? [] as $slug) {
            $q = SitePages::inSection('questions')->firstWhere('slug', $slug);
            if ($q && ! isset($linked['/question/' . $slug]) && count($items) < 3) {
                $items[] = ['label' => SitePages::shortTitle($q), 'url' => '/question/' . $slug];
            }
        }

        return $items ? ['type' => 'links', 'extra' => 'asked', 'title' => $tl ? 'Tanong din ng mga magsasaka' : 'Farmers also asked', 'items' => $items] : null;
    }

    /** Which questions each guide carries: "section/slug" => [question slugs, best first]. Kept an hour, dropped at every sync. */
    private static function questionMap(): array
    {
        static $map = null;

        return $map ??= \Illuminate\Support\Facades\Cache::remember('page-extras:questions', 3600, function () {
            $weight = self::weights();
            $pages = AsSitePage::live()->whereIn('section', self::ASKED_IN)->get(['section', 'kind', 'slug', 'category', 'title', 'focusKeyword', 'keywords'])
                ->reject(fn ($p) => $p->kind === 'roundup')
                ->map(fn ($p) => [$p->section . '/' . $p->slug, self::words($p->title . ' ' . $p->slug . ' ' . $p->focusKeyword . ' ' . implode(' ', (array) ($p->keywords ?? []))), mb_strtolower((string) $p->category)]);
            $lists = [];
            foreach (SitePages::inSection('questions') as $q) {
                $words = array_diff_key(self::words(str_replace('-', ' ', $q->slug)), array_flip(self::ASKING));
                $all = array_sum(array_map(fn ($w) => $weight[$w] ?? $weight[''], array_keys($words)));
                if ($all <= 0) {
                    continue;
                }
                // a question about one crop goes only to guides that name that crop (a "218" rice is no 218 corn)
                $crops = array_values(array_filter(self::CROP_WORDS, fn ($g) => array_intersect($g, array_keys($words))));
                $cat = mb_strtolower((string) $q->category);
                $scored = [];
                foreach ($pages as [$key, $mine, $pageCat]) {
                    foreach ($crops as $g) {
                        if (! array_intersect_key($mine, array_flip($g))) {
                            continue 2;
                        }
                    }
                    $met = 0.0;
                    $hits = [];
                    foreach ($words as $w => $_) {
                        if (isset($mine[$w])) {
                            $met += $hits[] = $weight[$w] ?? $weight[''];
                        }
                    }
                    // two of its words, or one rare one ("weevil", not "rice"); a guide under the same heading counts more
                    $score = $met / $all + ($hits && $cat !== '' && $cat === $pageCat ? 0.15 : 0);
                    if ($score >= 0.3 && (count($hits) >= 2 || max($hits ?: [0]) >= 4)) {
                        $scored[] = [round($score, 3), crc32($key . '|' . $q->slug), $key];
                    }
                }
                usort($scored, fn ($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
                $lists[(string) $q->slug] = $scored;
            }
            // the questions with the fewest guides choose first, so a guide's three places go to those that need them
            uasort($lists, fn ($a, $b) => count($a) <=> count($b));
            $map = [];
            foreach ($lists as $slug => $scored) {
                $given = 0;
                foreach ($scored as [$score, , $key]) {
                    if ($given >= 4) {
                        break;
                    }
                    if (count($map[$key] ?? []) < 3) {
                        $map[$key][$slug] = $score;
                        $given++;
                    }
                }
            }
            foreach ($map as $key => $qs) {
                arsort($qs);
                $map[$key] = array_map('strval', array_keys($qs));
            }

            return $map;
        });
    }

    /** How rare each word is in the guides' titles and addresses (log of pages over pages with it); '' for a word none has. */
    private static function weights(): array
    {
        static $w = null;

        return $w ??= \Illuminate\Support\Facades\Cache::remember('page-extras:weights', 3600, function () {
            $df = [];
            $n = 0;
            foreach (['blog', 'crops', 'how-to-plant', 'rice-varieties', 'pests', 'diseases', 'weeds', 'crop-varieties', 'questions'] as $section) {
                foreach (SitePages::inSection($section) as $p) {
                    $n++;
                    foreach (self::words($p->title . ' ' . $p->slug) as $word => $_) {
                        $df[$word] = ($df[$word] ?? 0) + 1;
                    }
                }
            }
            $out = ['' => log($n + 1)];
            foreach ($df as $word => $c) {
                $out[$word] = round(log(($n + 1) / ($c + 1)), 4);
            }
            // rare in titles, yet no subject of its own ("high" yielding, "high" value)
            foreach (self::WEAK as $word) {
                $out[$word] = min($out[$word] ?? 1.5, 1.5);
            }

            return $out;
        });
    }

    /** A text's words as keys: lower case, a plural "s" and "ies" taken back to one word. */
    private static function words(string $s): array
    {
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY) as $w) {
            if (mb_strlen($w) < 2 || in_array($w, ['the', 'and', 'for', 'in', 'of', 'to', 'is', 'a', 'sa', 'ng', 'ang', 'mga', 'at', 'on', 'or', 'by', 'vs', 'do', 'it', 'its'], true)) {
                continue;
            }
            $w = preg_replace(['/ies$/u', '/(?<=[^s])s$/u', '/(?<=\\p{L}{4})ing$/u'], ['y', '', ''], $w);
            $out[self::SAME[$w] ?? $w] = true;
        }

        return $out;
    }

    // ------------------------------------------------------------------ what a page is

    private static function isFertilizer(AsSitePage $page): bool
    {
        return in_array($page->category, ['Fertilizer', 'Yield and Fertilizer'], true)
            || preg_match(self::FERT_WORDS, $page->slug . ' ' . $page->title . ' ' . $page->focusKeyword);
    }

    private static function isPest(AsSitePage $page): bool
    {
        return in_array($page->category, ['Crop Health', 'Pesticides', 'Pests', 'Rice Pests', 'Rice pests'], true)
            || preg_match(self::PEST_WORDS, str_replace('-', ' ', $page->slug) . ' ' . $page->title . ' ' . $page->focusKeyword);
    }

    /** The words a reader reads, in one string. */
    private static function text(AsSitePage $page, array $blocks): string
    {
        $parts = [(string) $page->title, (string) $page->excerpt];
        array_walk_recursive($blocks, function ($v, $k) use (&$parts) {
            if (is_string($v) && ! in_array($k, ['type', 'url', 'src', 'tone', 'style', 'id', 'extra'], true)) {
                $parts[] = $v;
            }
        });

        return SitePages::plain(implode("\n", $parts));
    }

    /** Our own addresses a page already links, as keys ("/blog/urea-fertilizer"). */
    private static function linked(array $blocks): array
    {
        $out = [];
        $add = function ($u) use (&$out) {
            $u = (string) preg_replace('#^https?://(www\.)?anee\.io#i', '', trim((string) $u));
            if (str_starts_with($u, '/')) {
                $out[rtrim(strtok(strtok($u, '#'), '?'), '/') ?: '/'] = true;
            }
        };
        array_walk_recursive($blocks, function ($v, $k) use ($add) {
            if (! is_string($v)) {
                return;
            }
            if ($k === 'url') {
                $add($v);
            } elseif (preg_match_all('/\]\(([^)\s]+)\)/', $v, $m)) {
                array_map($add, $m[1]);
            }
        });

        return $out;
    }

    // ------------------------------------------------------------------ where things go

    /** A stored heading keeps the anchor of its stored place once blocks are put in before it. */
    private static function pinAnchors(array $blocks): array
    {
        foreach ($blocks as $i => $b) {
            if (($b['type'] ?? '') === 'heading' && trim((string) ($b['id'] ?? '')) === '' && trim((string) ($b['text'] ?? '')) !== '') {
                $blocks[$i]['id'] = SitePages::blockAnchor($b, $i);
            }
        }

        return $blocks;
    }

    private static function insert(array $blocks, int $at, array $block): array
    {
        array_splice($blocks, max(0, min($at, count($blocks))), 0, [$block]);

        return $blocks;
    }

    /** A variety page: right after its first table (the key facts). */
    private static function afterFacts(array $blocks): int
    {
        foreach ($blocks as $i => $b) {
            if (($b['type'] ?? '') === 'table') {
                // words right under the table explain it: the box comes after them
                return $i + (($blocks[$i + 1]['type'] ?? '') === 'text' ? 2 : 1);
            }
        }

        return min(2, count($blocks));
    }

    /**
     * A post: after its first table, or after its first answer. A table at the very top (the quick answer under the
     * title) keeps its opening words with it, so the box comes at the end of the opening, before the first part.
     */
    private static function afterFirstAnswer(array $blocks): ?int
    {
        $heads = [];
        $table = null;
        $textBefore = false;
        foreach ($blocks as $i => $b) {
            $t = $b['type'] ?? '';
            if ($t === 'heading' && (int) ($b['level'] ?? 2) === 2) {
                $heads[] = $i;
            }
            if ($t === 'table' && $table === null) {
                $table = $i;
            }
            if ($t === 'text' && $table === null && $i < ($heads[0] ?? PHP_INT_MAX)) {
                $textBefore = true;
            }
        }
        $next = fn (int $from) => collect($heads)->first(fn ($h) => $h > $from);
        if ($table !== null && ($heads === [] || $table < ($heads[1] ?? PHP_INT_MAX))) {
            $at = ($textBefore || $heads === [] || $table > $heads[0]) ? $table + 1 : ($next($table) ?? $table + 1);
        } else {
            $at = count($heads) >= 2 ? $heads[1] : (count($heads) === 1 ? $heads[0] + 2 : null);
        }

        return $at !== null && $at > 0 && $at < count($blocks) ? $at : null;
    }

    /** A box already standing right there. */
    private static function ctaNear(array $blocks, int $at): bool
    {
        foreach ([$at - 1, $at] as $i) {
            if (($blocks[$i]['type'] ?? '') === 'cta') {
                return true;
            }
        }

        return false;
    }

    /** After the page's last list of links, else before its sources, else at its end. */
    private static function linksPlace(array $blocks): int
    {
        $last = null;
        $sources = null;
        foreach ($blocks as $i => $b) {
            $t = $b['type'] ?? '';
            if ($t === 'links') {
                $last = $i;
            }
            if ($t === 'sources' && $sources === null) {
                $sources = $i;
            }
        }

        return $last !== null ? $last + 1 : ($sources ?? count($blocks));
    }

    /** Before the heading over the page's questions (its FAQ), else before its links and sources, else at its end. */
    private static function beforeQuestions(array $blocks): int
    {
        foreach ($blocks as $i => $b) {
            if (($b['type'] ?? '') === 'faq') {
                return $i > 0 && ($blocks[$i - 1]['type'] ?? '') === 'heading' ? $i - 1 : $i;
            }
        }
        foreach ($blocks as $i => $b) {
            if (in_array($b['type'] ?? '', ['links', 'sources'], true)) {
                return $i;
            }
        }

        return count($blocks);
    }
}
