<?php

use App\Support\SitePages;
use App\Support\TechBlog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two guides from the SEO plan, batch 17 (2027-01-02). Both were edited on the live site, so their files no longer hold
 * their words and the sync leaves them alone: the change is made to the live blocks here, once, and only where the part
 * it moves is still as expected.
 *  - Bigante Plus (NSIC Rc 548H): "Bigante Plus Maturity Days", with its days, now opens the page.
 *  - 16 20 0 fertilizer: opens with what 16 20 fertilizer is used for, and answers its name.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('as_site_pages')) {
            return;
        }
        $this->change('rice-varieties', 'nsic-rc-548h', fn (array $b) => $this->bigante($b), 'bigante plus maturity days');
        $this->change('blog', '16-20-0-fertilizer', fn (array $b) => $this->ammophos($b), null);
        SitePages::forgetCaches();
        rescue(fn () => TechBlog::sync());
    }

    private function change(string $section, string $slug, callable $edit, ?string $keyword): void
    {
        $row = DB::table('as_site_pages')->where('section', $section)->where('slug', $slug)->first(['id', 'blocks', 'keywords']);
        $blocks = $row ? json_decode((string) $row->blocks, true) : null;
        $new = is_array($blocks) ? $edit($blocks) : null;
        if (! $new) {
            return;
        }
        $words = json_decode((string) $row->keywords, true) ?: [];
        if ($keyword !== null && ! in_array($keyword, $words, true)) {
            $words[] = $keyword;
        }
        $keep = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        DB::table('as_site_pages')->where('id', $row->id)
            ->update(['blocks' => json_encode($new, $keep), 'keywords' => json_encode($words, $keep), 'updated_at' => now()]);
    }

    private function at(array $blocks, string $type, string $field, string $value): ?int
    {
        foreach ($blocks as $i => $b) {
            if (($b['type'] ?? '') === $type && ($b[$field] ?? '') === $value) {
                return $i;
            }
        }

        return null;
    }

    public function bigante(array $b): ?array
    {
        $at = $this->at($b, 'heading', 'text', 'Bigante Plus maturity: how many days?');
        if ($at === null || ($b[$at + 1]['type'] ?? '') !== 'text' || ($b[$at + 2]['type'] ?? '') !== 'table' || ($b[$at + 3]['type'] ?? '') !== 'text') {
            return null;
        }
        [, , $table, $after] = array_splice($b, $at, 4);
        $plant = $this->at($b, 'heading', 'text', 'When should you plant Bigante Plus?');
        if ($plant !== null) {
            $b[$plant]['level'] = 2;
        }
        if (($b[0]['type'] ?? '') === 'callout') {
            $b[0]['text'] = str_replace('Maturity: about 115 days after sowing. ', '', $b[0]['text']);
        }
        foreach ($b as &$block) {
            if (($block['type'] ?? '') === 'faq') {
                foreach ($block['items'] as &$item) {
                    if ($item['q'] === 'How many days does NSIC Rc 548H take to harvest?') {
                        $item['q'] = 'How many days does Bigante Plus take to harvest?';
                    }
                }
                unset($item);
            }
        }
        unset($block);

        return array_merge([
            ['type' => 'heading', 'level' => 2, 'text' => 'Bigante Plus Maturity Days'],
            $table,   // before the words: a guest reads up to the first words (ContentGate::split)
            ['type' => 'text', 'text' => 'Bigante Plus matures in **about 115 days** from sowing to harvest. In trials it took about 111 days in the dry season and about 117 days in the wet season. Bayer, the seed company, gives 111 to 115 days.'],
            ['text' => $after['text'] . "\n\n" . 'Varieties of 100 to 120 days count as short duration, so this one does too, even if Bayer calls it medium maturing.'] + $after,
        ], $b);
    }

    public function ammophos(array $b): ?array
    {
        if (($b[0]['text'] ?? '') !== 'Benefits of 16 20 0 fertilizer') {
            return null;
        }
        $old = $this->at($b, 'heading', 'text', 'Questions about 16 20 0');
        if ($old !== null && ($b[$old + 1]['type'] ?? '') === 'faq') {
            array_splice($b[$old + 1]['items'], 1, 0, [
                ['q' => 'What is the name of 16 20 0 fertilizer?', 'a' => 'Its common name is ammophos, short for ammonium phosphate. Many farmers just say 16 20. The brand name on the sack differs from one maker to another, so look for the grade 16 20 0.'],
            ]);
        }

        return array_merge([
            ['type' => 'heading', 'level' => 2, 'text' => 'What is 16 20 fertilizer used for?'],
            ['type' => 'text', 'text' => '16 20 fertilizer, in full 16 20 0, is used at planting to feed the roots of a young crop. Farmers put it on palay as the first abono and in the furrow for corn. It gives nitrogen and phosphorus together, but no potassium. How much to use depends on your soil test, your crop and your target yield, so [NPK Plus](/features/npk-plus-calculator) in anee.io counts it for each lot.'],
            ['type' => 'table', 'caption' => 'Quick facts about 16 20 fertilizer', 'rows' => [
                ['What to know', 'Answer'],
                ['Common name', 'Ammophos, or ammonium phosphate'],
                ['In a 50 kg bag', '8 kg of nitrogen, 10 kg of phosphate, no potash'],
                ['When it goes on', 'At or near planting, mixed into the soil'],
                ['Crops', 'Palay, corn and other crops on soil short of phosphorus'],
                ['What it lacks', 'Potassium, which must come from the soil, straw or another fertilizer'],
            ]],
        ], $b);
    }

    public function down(): void
    {
        // The pages stay.
    }
};
