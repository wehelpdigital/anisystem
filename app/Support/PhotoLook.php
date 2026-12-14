<?php

namespace App\Support;

use App\Models\AiSetting;
use App\Services\AiClient;

/**
 * A photo question, looked at before it is answered (2026-12-15).
 *
 * The owner, after a close photo of a striped corn leaf was answered twice as fall armyworm feeding: "I don't want
 * you to give it a specific rule about it, but i want you to fix how it works." The fault was in how the answer was
 * made. One pass did the seeing and the deciding together, so what she expected (the corn pest everyone talks about)
 * bent what she saw: the farmer's "stripes" became "patches in a line", then windowpane feeding, then a spray plan.
 *
 * So a photo question now goes in two steps, the way a field technician works:
 *  1. look(): a reader that is told no causes describes the photo, in the words of the finders (where it shows,
 *     what it looks like), checks the sign the farmer named and says whether any insect, egg or dropping shows.
 *  2. candidates(): the crop's own entries in anee.io's field catalogue (pests, diseases and nutrient shortages,
 *     the same entries the Pest Finder, the Disease Finder and the Nutrient Deficiency Finder use) are scored
 *     against that description, as the finders score a farmer's picks, and the best few go to Anee with their
 *     signs, what they are confused with and how to confirm them.
 * Anee then answers with the photo, the description and the list in front of her, and weighs them herself. Nothing
 * here names a crop, a pest or a sign: the knowledge is the catalogue's, and it grows with it.
 */
final class PhotoLook
{
    /** Words the reader may use for where a change shows (the finders' own). */
    private const PARTS = ['leaves', 'stems', 'grain', 'fruit', 'roots', 'seedlings', 'whole'];

    private const WHERE = ['old', 'young', 'whole', 'edges', 'between', 'fruit', 'roots'];

    /** What it looks like: the Disease Finder's signs, the Nutrient Deficiency Finder's, and what insects leave. */
    private const SIGNS = [
        'spots', 'blight', 'wilting', 'yellowing', 'stunting', 'rot', 'mold', 'curling',
        'yellow', 'yellow_between', 'purple', 'brown_edges', 'small', 'stunted', 'dark', 'curl', 'dieback', 'cracks', 'poor_fill', 'lodging',
        'stripes', 'holes', 'chewed', 'droppings', 'webbing', 'tunnels',
    ];

    /** Words that say the same thing, folded to one, so a description and a catalogue line can meet. */
    private const SAME = [
        'stripe' => ['stripe', 'stripes', 'striped', 'striping', 'streak', 'streaks', 'streaked', 'band', 'bands', 'banded', 'line', 'lines', 'linear'],
        'hole' => ['hole', 'holes', 'holed', 'ragged', 'chewed', 'eaten', 'feeding', 'windowpane', 'windowpanes', 'scraped', 'bored', 'pinholes', 'pinhole'],
        'spot' => ['spot', 'spots', 'spotted', 'fleck', 'flecks', 'lesion', 'lesions', 'speck', 'specks', 'dots', 'dot'],
        'pale' => ['pale', 'yellow', 'yellowing', 'yellowed', 'chlorotic', 'chlorosis', 'white', 'whitish', 'bleached', 'light'],
        'vein' => ['vein', 'veins', 'interveinal', 'midrib', 'between'],
        'purple' => ['purple', 'purplish', 'reddish', 'red'],
        'brown' => ['brown', 'browning', 'burnt', 'scorched', 'dry', 'dried', 'tan', 'necrotic'],
        'dropping' => ['dropping', 'droppings', 'frass', 'sawdust'],
        'larva' => ['larva', 'larvae', 'caterpillar', 'caterpillars', 'worm', 'worms', 'uod', 'grub', 'grubs', 'maggot'],
        'young' => ['young', 'upper', 'new', 'newest', 'top', 'whorl', 'tip'],
        'old' => ['old', 'lower', 'older', 'oldest', 'bottom'],
        'wilt' => ['wilt', 'wilting', 'wilted', 'droop', 'drooping'],
        'stunt' => ['stunt', 'stunted', 'stunting', 'short', 'small'],
        'curl' => ['curl', 'curled', 'curling', 'rolled', 'twisted'],
        'mold' => ['mold', 'mould', 'powdery', 'fuzzy', 'downy', 'cottony'],
        'pustule' => ['pustule', 'pustules', 'rust'],
    ];

    /** A sign in one finder's words, and the same sign in the other's. */
    private const ALSO = [
        'yellow' => ['yellowing'], 'yellowing' => ['yellow'], 'yellow_between' => ['yellowing', 'yellow'], 'stripes' => ['spots'],
        'stunted' => ['stunting'], 'stunting' => ['stunted'], 'curl' => ['curling'], 'curling' => ['curl'],
    ];

    private const STOP = ['the', 'and', 'with', 'from', 'that', 'this', 'are', 'its', 'into', 'then', 'they', 'their', 'when', 'turn', 'turns', 'leaf', 'leaves', 'plant', 'plants', 'often', 'some', 'show', 'shows', 'first', 'along', 'there', 'have', 'which', 'while', 'over', 'more', 'most', 'like', 'look', 'looks', 'only', 'very', 'than', 'also', 'still', 'green', 'crop', 'crops', 'corn', 'rice', 'color', 'colour', 'part', 'parts', 'seen', 'visible', 'photo', 'near', 'each', 'other', 'few', 'many', 'one', 'two', 'can', 'not', 'but', 'for', 'its', 'has', 'was', 'were', 'been', 'above', 'below', 'across', 'some'];

    /**
     * Look, then find. Returns ['block' => words to put before the question ('' when the photos are not of a crop,
     * or the look failed: the answer goes ahead without it), 'tokensIn', 'tokensOut', 'look' => the description].
     *
     * @param  array<int, array{mime:string,data:string}>  $images
     */
    public static function brief(AiClient $ai, AiSetting $settings, array $images, string $words, ?string $seasonCrop, int $userId, int $payerId, ?callable $beat = null): array
    {
        $none = ['block' => '', 'tokensIn' => 0, 'tokensOut' => 0, 'look' => null];
        if (! $images) {
            return $none;
        }
        try {
            // A reader, not the answer: the quick model (AiSetting::fast), Claude first as every ask, told no causes.
            $reader = $settings->fast();
            $r = $ai->askForJson($reader, self::lookPrompt($words, $seasonCrop), 900, [self::class, 'parse'], [
                'image' => $images,
                'system' => self::LOOK_SYSTEM,
                'timeout' => 75,
                'retryAfterTimeout' => false,
                'onPhase' => $beat ? fn () => rescue($beat, null, false) : null,
            ]);
            AiUsage::record('chat-look', $userId, $payerId, null, $reader, $r, 0);
            $spent = ['tokensIn' => (int) ($r['tokensIn'] ?? 0), 'tokensOut' => (int) ($r['tokensOut'] ?? 0)];
            if (! ($r['ok'] ?? false) || ! is_array($r['data'] ?? null)) {
                return $spent + $none;
            }
            $look = $r['data'];
            if (empty($look['plant'])) {
                return $spent + ['block' => '', 'look' => $look];
            }
            $crop = FieldCatalogue::cropKey($seasonCrop) ?? FieldCatalogue::cropKey((string) ($look['crop'] ?? ''));

            return $spent + ['block' => self::block($look, $crop, $words), 'look' => $look];
        } catch (\Throwable $e) {
            report($e);

            return $none;
        }
    }

    private const LOOK_SYSTEM = 'You describe farm photos for a plant doctor who cannot see them. You say only what can be seen. '
        . 'You never name a cause: no pest, disease, deficiency, chemical or diagnosis, not even as a guess. '
        . 'You answer with one JSON object and nothing else.';

    private static function lookPrompt(string $words, ?string $seasonCrop): string
    {
        $crops = [];
        foreach (FieldCatalogue::crops() as $k => [$local, $en]) {
            $crops[] = $k . ' (' . ($local !== $en ? $en . ', ' . $local : $en) . ')';
        }
        $words = trim(preg_replace('/\s+/', ' ', mb_substr($words, 0, 600)));

        return 'The farmer asked: "' . str_replace('"', "'", $words) . '"' . "\n"
            . ($seasonCrop ? 'Their season grows: ' . $seasonCrop . ".\n" : '')
            . "Describe the photo(s). Return this JSON object:\n"
            . "{\n"
            . '  "plant": true if the photos show a crop plant, its leaves, fruit or a field, else false,' . "\n"
            . '  "crop": one key from the list below, or "" if you cannot tell,' . "\n"
            . '  "stage": the growth stage in a few words,' . "\n"
            . '  "named": the sign the farmer names in their question (something they see: a color, a shape, a kind of damage), in their own words, or "" when they name none,' . "\n"
            . '  "namedSeen": "yes", "no" or "unclear", whether that sign shows in the photo,' . "\n"
            . '  "namedLooks": how that sign looks: its shape, color, length, whether it runs along the veins or across them, sharp or blurred edges, which leaves (old lower or young upper) and where on the leaf (base, middle, tip, edges, both sides of the midrib),' . "\n"
            . '  "parts": where the change shows, any of: ' . implode(', ', self::PARTS) . ",\n"
            . '  "where": where on the plant it shows first, any of: old (lower leaves), young (upper leaves and the tip), whole, edges (leaf edges and tips), between (between the veins), fruit, roots' . ",\n"
            . '  "signs": only the ones you clearly see, any of: ' . implode(', ', self::SIGNS) . ",\n"
            . '  "creatures": every insect, larva, egg mass, mite, snail, dropping, web or hole you can see, or "none seen",' . "\n"
            . '  "seen": three or four plain sentences of what is visible: which leaves, the pattern and its shape, the colors, the edges, how many plants. No causes.' . "\n"
            . "}\n"
            . 'Crop keys: ' . implode('; ', $crops) . '.';
    }

    /** The reader's JSON, or null. */
    public static function parse(string $text): ?array
    {
        $t = trim($text);
        $a = strpos($t, '{');
        $b = strrpos($t, '}');
        if ($a === false || $b === false || $b <= $a) {
            return null;
        }
        $j = json_decode(substr($t, $a, $b - $a + 1), true);
        if (! is_array($j)) {
            return null;
        }
        foreach (['parts', 'where', 'signs'] as $k) {
            $j[$k] = array_values(array_filter(array_map(fn ($v) => strtolower(trim((string) $v)), (array) ($j[$k] ?? [])), fn ($v) => $v !== ''));
        }

        return $j;
    }

    /**
     * The catalogue's causes on this crop whose signs fit the description, best first, scored as the finders
     * score a farmer's picks (where it shows 2, what it looks like 1) plus the words their identification lines
     * share with the description.
     *
     * @return array<int, array{name:string,kind:string,score:float,line:string}>
     */
    public static function candidates(array $look, ?string $crop, string $words = ''): array
    {
        if (! $crop) {
            return [];
        }
        $seenWords = self::bag(implode(' ', [(string) ($look['seen'] ?? ''), (string) ($look['namedLooks'] ?? ''), (string) ($look['named'] ?? ''), (string) ($look['creatures'] ?? ''), $words]));
        $parts = (array) ($look['parts'] ?? []);
        $where = (array) ($look['where'] ?? []);
        $signs = (array) ($look['signs'] ?? []);
        // The two finders name some signs differently ("yellowing" and "yellow", the Disease Finder's "spots" is
        // "Spots or streaks"): a sign in either's words counts in both.
        foreach (self::ALSO as $sign => $also) {
            if (in_array($sign, $signs, true)) {
                $signs = array_merge($signs, $also);
            }
        }
        $signs = array_values(array_unique($signs));

        $out = [];
        foreach (['pests', 'diseases'] as $section) {
            foreach (FieldCatalogue::problems($section) as $e) {
                if (! in_array($crop, (array) ($e['crops'] ?? []), true)) {
                    continue;
                }
                $hint = (string) ($e['hint'] ?? '');
                $score = 2 * count(array_intersect((array) ($e['parts'] ?? []), $parts))
                    + count(array_intersect((array) ($e['signs'] ?? []), $signs))
                    + 1.5 * count(array_intersect(self::bag($hint), $seenWords));
                $rank = (int) (($e['ranks'] ?? [])[$crop] ?? 99);
                $score += $rank < 10 ? (10 - $rank) * 0.05 : 0;
                $out[] = ['name' => (string) $e['name'], 'kind' => strtolower((string) ($e['kind'] ?? ($section === 'pests' ? 'pest' : 'disease'))), 'score' => $score, 'line' => $hint];
            }
        }
        foreach (DeficiencyCatalogue::forCrop($crop) as $e) {
            $text = trim((string) ($e['hint'] ?? '') . ' ' . (string) ($e['symptoms'] ?? ''));
            $score = 2 * count(array_intersect((array) ($e['where'] ?? []), $where))
                + count(array_intersect((array) ($e['signs'] ?? []), $signs))
                + 1.5 * count(array_intersect(self::bag($text), $seenWords));
            $name = (DeficiencyCatalogue::NUTRIENTS[$e['nutrient']][0] ?? strtoupper((string) $e['nutrient'])) . ' deficiency';
            $line = (string) ($e['hint'] ?? '');
            if (! empty($e['confuse'])) {
                $line .= ' Told apart: ' . self::firstSentences((string) $e['confuse'], 2);
            }
            if (! empty($e['confirm'])) {
                $line .= ' Confirm: ' . self::firstSentences((string) $e['confirm'], 1);
            }
            $out[] = ['name' => $name, 'kind' => 'nutrient shortage', 'score' => $score, 'line' => $line];
        }
        usort($out, fn ($a, $b) => $b['score'] <=> $a['score']);
        // Both kinds get their say: the best three nutrient shortages and the best three pests and diseases, so a
        // strong look of one kind never hides the other from the comparison.
        $short = array_slice(array_values(array_filter($out, fn ($c) => $c['kind'] === 'nutrient shortage' && $c['score'] > 0)), 0, 3);
        $other = array_slice(array_values(array_filter($out, fn ($c) => $c['kind'] !== 'nutrient shortage' && $c['score'] > 0)), 0, 3);
        $list = array_merge($short, $other);
        usort($list, fn ($a, $b) => $b['score'] <=> $a['score']);
        // A cause that fits far worse than the best is noise beside it.
        $top = $list[0]['score'] ?? 0;

        return array_values(array_filter($list, fn ($c) => $c['score'] >= 0.35 * $top));
    }

    /** What Anee reads before the question. */
    public static function block(array $look, ?string $crop, string $words): string
    {
        $cropName = $crop ? (FieldCatalogue::crops()[$crop][1] ?? $crop) : trim((string) ($look['crop'] ?? ''));
        $lines = ['[Before you answer: a second reader looked at the photo first. It was told no causes and wrote:'];
        $lines[] = 'Crop: ' . ($cropName !== '' ? $cropName : 'not sure') . (trim((string) ($look['stage'] ?? '')) !== '' ? ', ' . trim((string) $look['stage']) : '') . '.';
        if (trim((string) ($look['seen'] ?? '')) !== '') {
            $lines[] = 'Seen: ' . trim((string) $look['seen']);
        }
        if (trim((string) ($look['named'] ?? '')) !== '') {
            $lines[] = 'The sign the farmer named, "' . trim((string) $look['named']) . '": ' . (trim((string) ($look['namedSeen'] ?? '')) ?: 'unclear') . ' in the photo.'
                . (trim((string) ($look['namedLooks'] ?? '')) !== '' ? ' How it looks: ' . trim((string) $look['namedLooks']) : '');
        }
        $lines[] = 'Insects, eggs, droppings, webs or holes: ' . (trim((string) ($look['creatures'] ?? '')) ?: 'none seen') . '.';
        $found = self::candidates($look, $crop, $words);
        if ($found) {
            $lines[] = 'The causes on ' . ($cropName ?: 'this crop') . ' in anee.io\'s field catalogue whose signs fit this best, in that order (a list to check, not the answer):';
            foreach ($found as $c) {
                $lines[] = '- ' . $c['name'] . ' (' . $c['kind'] . '): ' . trim($c['line']);
            }
        }
        $lines[] = 'Look at the photo yourself against all this. Where you see it differently from the reader, say what you see. '
            . 'A cause off this list is fine when the photo shows it, but say what you see that points to it.]';

        return implode("\n", $lines) . "\n\n";
    }

    /** The folded content words of a text. */
    private static function bag(string $text): array
    {
        static $fold = null;
        if ($fold === null) {
            $fold = [];
            foreach (self::SAME as $key => $ws) {
                foreach ($ws as $w) {
                    $fold[$w] = $key;
                }
            }
        }
        $out = [];
        foreach (preg_split('/[^a-z]+/', strtolower($text)) as $w) {
            if (strlen($w) < 3 || in_array($w, self::STOP, true)) {
                continue;
            }
            $out[$fold[$w] ?? $w] = true;
        }

        return array_keys($out);
    }

    private static function firstSentences(string $t, int $n): string
    {
        $s = preg_split('/(?<=[.!?])\s+/', trim($t));

        return implode(' ', array_slice($s ?: [], 0, $n));
    }
}
