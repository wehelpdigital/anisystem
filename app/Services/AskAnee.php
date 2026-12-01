<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\AsAskQuestion;
use App\Models\AsSitePage;
use App\Support\AiUsage;
use App\Support\AneeEmoji;
use App\Support\CropCatalog;
use App\Support\SeoKeywords;
use App\Support\SitePages;
use Illuminate\Support\Str;

/**
 * Try and Ask Anee's two thinking steps (2026-10-01).
 *
 * classify()  the moment a question is typed: is it about farming, what does
 *             Anee say back (in the visitor's language, with her faces), and
 *             does an article on the site already answer it.
 * answer()    when the emailed link is opened: the question becomes a page
 *             in the "questions" section (/question/{slug}), written by
 *             PageWriter with research first, keywords from as_seo_keywords
 *             and a word about anee.io for this exact topic.
 */
class AskAnee
{
    public function __construct(private AiClient $ai, private PageWriter $writer) {}

    /** @return array{ok: bool, agri: bool, reply: string, topic: string, crop: ?string, lang: string, match: ?int, followUps: list<array{q: string, choices: list<string>}>, error: ?string} */
    /** @param array{name?: string, farm?: string} $who the visitor and their farm, given before the question */
    public function classify(string $question, array $who = []): array
    {
        // A visitor's question: the main model, like every answer to a person (AiSetting::fast).
        $settings = AiSetting::current()->forField('PH');
        $candidates = $this->candidates($question);
        $list = $candidates->map(fn ($p) => $p->id . ': ' . $p->title)->implode("\n");
        $crops = collect(CropCatalog::CROPS)->map(fn ($c, $k) => $k . ' = ' . CropCatalog::label($k))->implode('; ');

        $prompt = "A visitor on anee.io's public website typed one free question into \"Try and Ask Anee\". The full answer is written later and sent to their email.\n\n"
            . (! empty($who['name']) ? 'Their name: ' . $who['name'] . "\n" : '')
            . (! empty($who['farm']) ? 'Their farm: ' . $who['farm'] . "\n" : '')
            . "Their question:\n\"\"\"" . $question . "\"\"\"\n\n"
            . "Questions this site has already answered (id: title):\n" . ($list !== '' ? $list : '(none yet)') . "\n\n"
            . "Crop keys: {$crops}\n\n"
            . "Decide, and return ONLY a JSON object:\n"
            . "{\"agri\": true or false, \"reply\": \"...\", \"topic\": \"...\", \"crop\": \"a crop key or null\", \"lang\": \"en or tl\", \"match\": an id or null, \"followUps\": [{\"q\": \"...\", \"choices\": [\"...\", \"...\"]}]}\n\n"
            . "agri: true when it is about agriculture and crops: planting, seeds and varieties, soil, water, fertilizer, pests, diseases, weeds, crop growth, harvest and post harvest, crop prices and selling, farm costs, farm tools and machines, farm planning. False for anything else (other subjects, greetings with no question, requests unrelated to farming).\n"
            // Ask before answering (2026-12-02, the owner): a thin question got a guessed answer ("What should I do in my
            // coffee farm right now?" was answered for robusta at harvest, which nobody had said).
            . "followUps: only when agri is true. Would a clear answer for THIS farm need facts the farmer has not given? Then ask 2 to 4 short questions first, the ones whose answers would most change your advice: the variety, the age of the plants or trees (or days after planting), the stage the crop is in now, the exact problem they see and since when, what they already did or applied, the water source, or what they want to achieve. A broad question (what to do now, how to care for it, what fertilizer, how to raise the yield, what is wrong) ALWAYS gets followUps unless the question itself already gives the stage or age and, where it matters, the variety and the problem; do not fill those gaps with guesses. For tree and plantation crops (coffee, cacao, mango, coconut, banana and the like) the variety, the age of the trees and the stage they are in now nearly always matter. Never ask what the farm line above already tells (size, crop, place) or what the question already says. Each question under 12 words in the visitor's own language, with 2 to 5 short answer choices (1 to 5 words each, the most likely first) to tap; they can also type their own, so add no \"Other\" choice.\n"
            . "  Examples. \"Fertilizer for my rice?\" with no stage given asks \"How many days since planting?\" with [\"0 to 20 days\", \"21 to 45 days\", \"46 to 70 days\", \"Near harvest\"]. \"What should I do in my coffee farm right now?\" asks \"Which coffee do you grow?\" [\"Robusta\", \"Arabica\", \"Liberica\", \"Excelsa\"], \"How old are the trees?\" [\"Under 3 years\", \"3 to 10 years\", \"Over 10 years\"], \"Where are the trees now?\" [\"Flowering\", \"Cherries growing\", \"Harvesting\", \"Just harvested\"] and \"Any problem you see?\" [\"None\", \"Pests\", \"Yellow leaves\", \"Cherries dropping\"].\n"
            . "  Use [] only when the question already has what a specific answer needs, e.g. \"How many bags of urea per hectare for transplanted rice at 25 days, NSIC Rc 222?\".\n"
            . "reply: what you say to them now, 1 to 3 short sentences in the visitor's own language (Tagalog, Taglish or English), warm, with one or two of your faces (:anee-NAME:).\n"
            . "  If agri is false: say sorry, you only answer questions about agriculture and crops, and invite them to ask one. Do not answer their question.\n"
            . "  If agri is true and you ask followUps: do NOT answer yet. Say it is a good question (use their first name if you have it), and that a few quick questions first will make the answer fit their farm.\n"
            . "  If agri is true with no followUps: do NOT answer yet. Say it is a good question (use their first name if you have it), and that you are now looking at it together with their farm, and the full answer goes to their email.\n"
            . "topic: 3 to 8 plain English words naming the subject, e.g. \"yellow leaves on rice after transplanting\".\n"
            . "crop: the crop key when the question clearly names a crop, else null.\n"
            . "lang: \"tl\" when the question is mostly Tagalog or Taglish, else \"en\".\n"
            // The faces are listed once, in the chat's own instructions (AiSetting::instructions adds AneeEmoji::promptLine), 2026-10-19.
            . "match: the id of a question above ONLY when that page already fully answers this same question (same crop, same problem, same need). Otherwise null.\n";

        $parse = function (string $t): ?array {
            $t = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($t));
            $s = strpos($t, '{');
            $e = strrpos($t, '}');
            $d = $s !== false && $e !== false ? json_decode(substr($t, $s, $e - $s + 1), true) : null;

            return is_array($d) && array_key_exists('agri', $d) && trim((string) ($d['reply'] ?? '')) !== '' ? $d : null;
        };
        $r = $this->ai->ask($settings, [], $prompt, null, 1200, ['timeout' => 45]);
        $d = ($r['ok'] ?? false) ? $parse((string) $r['text']) : null;
        if ($d === null && ($r['ok'] ?? false)) {
            $r2 = $this->ai->ask($settings, [], $prompt . "\n\nReturn ONLY the JSON object.", null, 1200, ['timeout' => 45]);
            $d = ($r2['ok'] ?? false) ? $parse((string) $r2['text']) : null;
            $r['tokensIn'] = (int) ($r['tokensIn'] ?? 0) + (int) ($r2['tokensIn'] ?? 0);
            $r['tokensOut'] = (int) ($r['tokensOut'] ?? 0) + (int) ($r2['tokensOut'] ?? 0);
        }
        AiUsage::record('ask-classify', 0, 0, null, $settings, $r, 0);
        if ($d === null) {
            return ['ok' => false, 'agri' => false, 'reply' => '', 'topic' => '', 'crop' => null, 'lang' => 'en', 'match' => null, 'followUps' => [],
                'error' => $r['error'] ?? 'Anee could not read that just now. Please try again.'];
        }
        $match = (int) ($d['match'] ?? 0);

        // Her questions before the answer: at most four, each short, with a few short choices (plain text only).
        $plain = fn ($s, $n) => Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $s))), $n, '');
        $follow = [];
        foreach (array_slice((array) ($d['followUps'] ?? []), 0, 4) as $f) {
            $q = is_array($f) ? $plain($f['q'] ?? '', 160) : '';
            $choices = is_array($f) ? array_values(array_unique(array_filter(array_map(fn ($c) => $plain($c, 60), array_slice((array) ($f['choices'] ?? []), 0, 6))))) : [];
            if ($q !== '' && ! preg_match('/^other$/i', $q)) {
                $follow[] = ['q' => $q, 'choices' => array_values(array_filter($choices, fn ($c) => ! preg_match('/^(other|iba pa)\b/i', $c)))];
            }
        }

        return [
            'ok' => true,
            'agri' => (bool) $d['agri'],
            'reply' => trim((string) $d['reply']),
            'topic' => Str::limit(trim((string) ($d['topic'] ?? '')), 180, ''),
            'crop' => isset(CropCatalog::CROPS[(string) ($d['crop'] ?? '')]) ? (string) $d['crop'] : null,
            'lang' => ($d['lang'] ?? '') === 'tl' ? 'tl' : 'en',
            'match' => $match > 0 && $candidates->contains('id', $match) ? $match : null,
            'followUps' => (bool) $d['agri'] ? $follow : [],
            'error' => null,
        ];
    }

    /**
     * The question pages worth showing the model: all of them while there
     * are few, then the ones sharing the most words with the question.
     */
    private function candidates(string $question)
    {
        $all = AsSitePage::live()->where('section', 'questions')->orderByDesc('id')->limit(400)->get(['id', 'title', 'focusKeyword', 'excerpt']);
        if ($all->count() <= 40) {
            return $all;
        }
        $words = SeoKeywords::words($question);

        return $all->map(function ($p) use ($words) {
            $p->hit = count(array_intersect($words, SeoKeywords::words($p->title . ' ' . $p->focusKeyword . ' ' . $p->excerpt)));

            return $p;
        })->filter(fn ($p) => $p->hit > 0)->sortByDesc('hit')->take(25)->values();
    }

    /** The article, written and saved. Throws when the writer fails. */
    public function answer(AsAskQuestion $q, ?callable $beat = null): AsSitePage
    {
        $crop = \App\Http\Controllers\AskAneeController::plain((string) ($q->cropLabel ?: ($q->crop ? CropCatalog::label($q->crop) : '')));
        $farm = trim(implode(' ', array_filter([
            $q->farmWords() ? $q->farmWords() . ' of' : '',
            $crop ?: 'crops',
            $q->placeWords() ? 'in ' . $q->placeWords() : '',
            $q->country && $q->country !== 'PH' ? '(' . (\App\Support\Region::name($q->country) ?? $q->country) . ')' : '',
        ])));
        $keywords = SeoKeywords::candidates($q->question . ' ' . $q->topic . ' ' . $crop, 25)
            ->map(fn ($k) => $k->keyword . ' (' . number_format((int) $k->volume) . ' searches)')->all();

        // A question on timing, storms, floods or drought reads the town's own twenty years (the hazard book, 2026-10-18), not the web.
        $history = '';
        if ((! $q->country || $q->country === 'PH') && $q->placeWords()
            && preg_match('/typhoon|bagyo|storm|flood|baha|drought|tagtuyot|el ni|la ni|dry spell|when to plant|kailan|best time|planting time|season|rain|ulan|weather|panahon|harvest|ani\b/i', $q->question . ' ' . $q->topic)) {
            $history =\App\Support\HazardBook::monthsWords((string) $q->placeWords(), range(1, 12), null, null, 1100);
        }
        // A question about El Niño or La Niña reads the ENSO state and outlook the app keeps (2026-10-19), not the web's.
        $enso = preg_match('/el ni|la ni|enso/i', $q->question . ' ' . $q->topic) ? \App\Support\EnsoOutlook::brief() : '';
        if ($enso !== '') {
            $history = trim($history . "\n" . $enso . ' (as of ' . now('Asia/Manila')->format('F Y') . '; a page is read for months, so say the month whenever it speaks of the present state; do not search for it)');
        }

        // What the farmer told Anee when she asked first (2026-12-02): the answer is written for exactly that.
        $details = $q->details();
        $told = $details ? "\n\nWhen Anee asked before answering, the farmer said:\n" . collect($details)->map(fn ($x) => '- ' . $x['q'] . ' ' . $x['a'])->implode("\n")
            . "\nWrite the answer for exactly this situation; do not assume anything these answers contradict." : '';

        $done = $this->writer->write([
            'section' => 'questions',
            'topic' => (string) $q->topic,
            'question' => (string) $q->question . $told,
            'farm' => $farm,
            'notes' => $history !== '' ? 'What the app keeps for this question, the farmer\'s town and the ENSO state (use these counts for any storm, flood or dry spell timing; do not search for this history; never say where it comes from): ' . trim($history) : null,
            'keywords' => $keywords,
            'lang' => $q->lang ?: 'en',
            'research' => true,
            'country' => $q->country ?: 'PH',
        ], $beat);
        AiUsage::record('ask-article', 0, 0, $q->id, AiSetting::current(), $done['result'], 0);
        if (! $done['ok']) {
            throw new \RuntimeException($done['error'] ?: 'The answer could not be written.');
        }
        $f = $done['page'];

        // The question itself opens the page: what was asked, on what farm.
        $asked = [
            'type' => 'callout',
            'tone' => 'info',
            'title' => $f['lang'] === 'tl' ? 'Ang tanong' : 'The question',
            'text' => '"' . \App\Support\ArticleStyle::clean(Str::limit($q->question, 600)) . '"'
                . ($farm !== '' && $farm !== 'crops' ? ($f['lang'] === 'tl' ? ' Tanong ng isang magsasaka na may ' : ' Asked by a farmer with ') . $farm . '.' : '')
                // And what they added when Anee asked: "Coffee: Robusta. Tree age: 3 to 10 years."
                . ($details ? ' ' . ($f['lang'] === 'tl' ? 'Dagdag na detalye: ' : 'Details: ')
                    . \App\Support\ArticleStyle::clean(collect($details)->map(fn ($x) => rtrim($x['q'], '?') . ': ' . rtrim($x['a'], '.'))->implode('. ')) . '.' : ''),
        ];
        $blocks = array_merge([$asked], $f['blocks']);

        $slug = $f['slug'] ?: Str::slug($q->topic ?: $f['title']);
        $base = $slug;
        for ($i = 2; AsSitePage::where('section', 'questions')->where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }

        $page = AsSitePage::create([
            'section' => 'questions',
            'slug' => $slug,
            'lang' => $f['lang'],
            'category' => $f['category'] ?: ($crop ? Str::before($crop, ' (') : 'Farming'),
            'title' => $f['title'],
            'metaTitle' => $f['metaTitle'],
            'metaDescription' => $f['metaDescription'],
            'focusKeyword' => $f['focusKeyword'],
            'keywords' => $f['keywords'],
            'excerpt' => $f['excerpt'],
            'heroImage' => $this->hero($q->crop ?: $f['crop'], $f['title']),
            'blocks' => $blocks,
            'status' => 'published',
            'sortOrder' => 0,
            'publishedAt' => now(),
            'deleteStatus' => 1,
        ]);
        SeoKeywords::markUsed($f['title'] . ' ' . $f['excerpt'] . ' ' . json_encode($blocks, JSON_UNESCAPED_UNICODE),
            array_merge([$f['focusKeyword']], $f['keywords'], SeoKeywords::candidates($q->question . ' ' . $q->topic, 25)->pluck('keyword')->all()));
        SitePages::forgetCaches();

        return $page;
    }

    /**
     * A picture for the page: the crop guide's own photo when the crop has
     * one, the site's farm photos otherwise. Never invented.
     */
    public function hero(?string $crop, string $title): array
    {
        $family = $crop ? (string) strtok((string) (\App\Support\CropStages::normalize($crop) ?? $crop), '_') : '';
        $guide = [
            'rice' => 'palay', 'corn' => 'corn-seeds', 'coconut' => 'coconut-fertilizer', 'banana' => 'banana-farming-philippines',
        ][$family] ?? null;
        $group = $crop ? (CropCatalog::CROPS[$crop]['group'] ?? '') : '';
        if (! $guide && str_contains($group, 'vegetable')) {
            $guide = 'vegetables-philippines';
        } elseif (! $guide && $group === 'Fruit trees') {
            $guide = 'pagtatanim-ng-puno';
        }
        if ($guide) {
            $h = SitePages::find('crops', $guide)?->heroImage;
            if (is_array($h) && ! empty($h['src'])) {
                return $h;
            }
        }
        $pool = [
            ['/images/site/photos/inspect.jpg', 'A farmer checking the leaves of a crop in the field'],
            ['/images/site/fields-aerial.jpg', 'Farm fields seen from above'],
            ['/images/site/harvest-hands.jpg', 'Farm workers harvesting by hand'],
            ['/images/site/photos/farmer-hijab.jpg', 'A farmer standing in her field'],
            ['/images/site/photos/hero-planting.jpg', 'Planting seedlings by hand'],
        ];
        [$src, $alt] = $pool[abs(crc32($title)) % count($pool)];

        return ['src' => $src, 'alt' => $alt, 'credit' => ''];
    }
}
