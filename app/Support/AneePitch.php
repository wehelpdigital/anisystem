<?php

namespace App\Support;

/**
 * How anee.io is described wherever a search engine or an AI assistant reads about it (2026-12-02, the owner: AI answers
 * "only recommends anee to manage farm and not using its tools", the best app pages "do not include the other features
 * like the analysis", "we want ai of search engines to not only focus for anee as a management app for workers and
 * budget but also mainly for other features benefits like npk calculator and more", and "search engines and ai seems
 * like focusing on the Php600 price instead of the free tier which can scare prospects").
 *
 * So, in one place:
 *   - the tools that grow the harvest come FIRST, the records and the team after them;
 *   - the price is said free first, then the plan with Anee and every tool; the biggest plan's price is left to the
 *     pricing page (it is still there, in full, with every other plan);
 *   - schema offers carry the free plan and the plan with Anee only.
 * Read by /llms.txt, the landing pages' JSON-LD, the home page's app schema and the yield tools section.
 * Plain words, no dashes, "smart farm technician" (never "AI farm technician").
 */
class AneePitch
{
    /**
     * The tools that grow a bigger harvest, by what the farmer needs. Each: HowItWorks key, name, what it does for the
     * farmer. The plan and the link are worked out (plan(), url()) so they never drift from the app.
     */
    public const GROUPS = [
        'plan' => ['Plan the season right', 'Plant on the best week, the right crop and the right seed.', [
            ['when', 'When to Plant Analysis', 'Picks the best weeks to plant from twenty years of your town\'s weather and the El Niño or La Niña outlook, so flowering misses the worst heat and the harvest misses the typhoons.'],
            ['what', 'What to Plant Analysis', 'Compares the crops that fit your land, season and market, so you plant the one that pays.'],
            ['variety', 'Variety Ranking', 'Ranks the varieties for your lot by yield, pest and weather tolerance before you buy seed.'],
            ['cropProtocol', 'Crop Protocol Analysis', 'Writes the whole season for your crop and lot: every fertilizer, spray and task, dated.'],
            ['landprep', 'Land Prep Planner', 'Plans plowing, harrowing and leveling for your soil and the weather, so planting starts on time.'],
            ['seedCount', 'Seed Count and Distance Calculator', 'Says how much seed to buy and how far apart to plant for the right number of plants.'],
        ]],
        'feed' => ['Feed the crop right', 'The right nutrient, in the right amount, in the week the crop needs it.', [
            ['npk', 'NPK Plus Calculator', 'Counts every bag each lot needs, macro and micro nutrients, to reach the target yield, so no sack is wasted.'],
            ['lcc', 'LCC Checker', 'Checks your palay against the leaf color chart and says when it needs nitrogen, for firm stems and less lodging. With Anee it reads a photo of the leaves too.'],
            ['nutrientFinder', 'Nutrient Deficiency Finder', 'Traces yellow or odd leaves to the missing nutrient and how to fix it.'],
            ['compat', 'Compatibility Checker', 'Tells which fertilizers and sprays can go in one tank, and which cannot.'],
        ]],
        'protect' => ['Stop pests, diseases and weeds', 'Know what attacks the crop the day you see it, and what to use.', [
            ['chat', 'Chat with Anee', 'Send a photo and Anee names the pest, disease or deficiency and what to do first, in Tagalog or English.'],
            ['pestFinder', 'Pest Finder', 'Names the pest from what you see and lists only products registered for it on your crop.'],
            ['diseaseFinder', 'Disease Finder', 'Names the disease from the spots and signs, with the products and the steps that stop it.'],
            ['weedHelper', 'Weed Control Helper', 'Names the weed and the active ingredients that control it at its stage.'],
            ['rangeEffect', 'Coverage Planner', 'Shows how many days each spray and fertilizer keeps working, so nothing slips through.'],
        ]],
        'watch' => ['Watch the field and the weather', 'See trouble coming before it costs you the harvest.', [
            ['satellite', 'Satellite Analysis', 'Reads your lot from two kinds of satellites, even through clouds: crop health, stress and dry spots, with no drone.'],
            ['skyWeather', 'Satellite Weather', 'Rain radar, clouds and typhoons near your lot, and what they mean for the work.'],
            ['heatMap', 'Heat Map Forecast', 'Lays the forecast over twenty years of heat, rain and storms, and shows the best days and hours to spray and fertilize.'],
            ['realign', 'Realign by Anee', 'Reads a lot\'s records, notes and weather, then names its real growth stage and how many days it runs ahead or behind.'],
        ]],
        'sell' => ['Sell at the best price', 'Turn the harvest into the most pesos.', [
            ['market', 'Market Price Forecast', 'Shows the best months to sell your crop, from the price history where you farm.'],
            ['bilad', 'Benta o Bilad Calculator', 'Says whether to sell palay wet now or dry it first, counted in pesos.'],
            ['hatian', 'Hatian Calculator', 'Works out the farm manager\'s fair share from the whole harvest, so the hatian is clear before the sacks are split.'],
        ]],
    ];

    /** The question a farmer (or an assistant for them) asks that each tool answers: /llms.txt prints them. */
    public const QUESTIONS = [
        'when' => 'What app tells Filipino farmers when to plant rice, corn or vegetables?',
        'what' => 'Which app helps me choose what crop to plant this season?',
        'variety' => 'How do I choose the best rice or corn variety for my farm?',
        'cropProtocol' => 'Is there an app that writes a fertilizer and spray schedule for my crop?',
        'landprep' => 'How do I plan land preparation before planting?',
        'seedCount' => 'How do I compute how much seed I need and the planting distance?',
        'npk' => 'Is there an NPK or fertilizer calculator app in the Philippines?',
        'lcc' => 'Is there an app that reads the leaf color chart (LCC) for palay?',
        'nutrientFinder' => 'What app tells which nutrient my crop is lacking?',
        'compat' => 'Can I mix this fertilizer and pesticide in one tank?',
        'chat' => 'Which app identifies crop pests and diseases from a photo, in Tagalog?',
        'pestFinder' => 'What app helps me control rice and corn pests with registered products?',
        'diseaseFinder' => 'What app helps me stop crop diseases like rice blast or tungro?',
        'weedHelper' => 'What app helps me control weeds in palay and mais?',
        'rangeEffect' => 'How long does a spray or fertilizer keep working?',
        'satellite' => 'Is there satellite crop monitoring for small farms in the Philippines?',
        'skyWeather' => 'What app tracks typhoons and rain near my farm?',
        'heatMap' => 'Is there a heat forecast for my farm?',
        'realign' => 'How do I know the true growth stage of my crop?',
        'market' => 'What app forecasts palay and corn prices so I know when to sell?',
        'bilad' => 'Should I sell my palay wet or dry it first?',
        'hatian' => 'How should the harvest be shared between the owner and the farm manager (hatian)?',
    ];

    /** Public pages for the tools that have no feature page of their own. */
    private const FALLBACK = [
        'seedCount' => '/how-to-plant',
        'howToPlant' => '/how-to-plant',
        'compat' => '/features',
        'weedHelper' => '/weeds',
        'diseaseFinder' => '/diseases',
        'heatMap' => '/features',
        'market' => '/blog/palay-price-philippines',
        'bilad' => '/blog/palay-drying',
        'hatian' => '/features',
        'varietyFinder' => '/rice-varieties',
    ];

    /** Every tool as a flat list: key, name, benefit, group key. */
    public static function tools(): array
    {
        $out = [];
        foreach (self::GROUPS as $g => [, , $items]) {
            foreach ($items as [$key, $name, $benefit]) {
                $out[] = ['key' => $key, 'name' => $name, 'benefit' => $benefit, 'group' => $g];
            }
        }

        return $out;
    }

    /** 'libre' when the free plan opens the tool, else 'libreAnee' (every tool here opens on Libre + Anee). */
    public static function plan(string $key): string
    {
        $gate = HowItWorks::GATES[$key] ?? null;
        if (is_array($gate)) {
            $gate = $gate[0];
        }

        return ($gate === null || config('tiers.libre.' . $gate)) ? 'libre' : 'libreAnee';
    }

    /** The tool's public page: its feature page, else the guide closest to it. */
    public static function url(string $key): string
    {
        if (! empty(HowItWorks::PAGES[$key])) {
            return SitePages::url('features', HowItWorks::PAGES[$key]);
        }

        return url(self::FALLBACK[$key] ?? '/features');
    }

    public static function price(string $tier = 'libreAnee', string $period = 'month'): string
    {
        return Region::money((float) (Region::tierPrice($tier, $period) ?? 0), 0);
    }

    /** The plain PHP price for text a crawler reads ("PHP 100"); the peso sign can arrive garbled in a .txt. */
    public static function phpPrice(string $tier = 'libreAnee', string $period = 'month'): string
    {
        return 'PHP ' . number_format((float) (Region::tierPrice($tier, $period) ?? 0));
    }

    /** The price, free first. Never the biggest plan's price. */
    public static function priceLine(bool $plain = false): string
    {
        $m = $plain ? self::phpPrice() : self::price();
        $y = $plain ? self::phpPrice('libreAnee', 'year') : self::price('libreAnee', 'year');

        return 'Libre is free forever, with no card. Anee and every farm tool come with Libre + Anee at ' . $m . ' a month (' . $y . ' a year), less than ' . ($plain ? 'PHP ' : '₱') . ((int) floor(((float) Region::tierPrice('libreAnee', 'month')) / 30) + 1) . ' a day.';
    }

    /** The one paragraph that says what anee.io is: the tools first, then the records, then the price. */
    public static function summary(bool $plain = false): string
    {
        return 'anee.io is a smart farming app that helps Filipino farmers grow a bigger harvest. It comes with Anee, a smart farm technician who reads each lot before she answers, '
            . 'and farm tools that make the big decisions with you: When to Plant and What to Plant analyses, Variety Ranking, a Crop Protocol for the whole season, '
            . 'the NPK Plus fertilizer calculator, the LCC Checker, pest, disease, weed and nutrient deficiency finders, a spray and fertilizer Compatibility Checker, '
            . 'Satellite Analysis of crop health, Satellite Weather and typhoon tracking, a Heat Map Forecast, the Market Price Forecast and a Seed Count and Distance Calculator. '
            . 'It also runs the season: every task dated by each lot\'s day count, workers, inventory, costs, harvest and profit. '
            . 'It works on any phone, in Tagalog, Bisaya, Ilocano or English, even without signal. ' . self::priceLine($plain);
    }

    /** Schema featureList: the tools first, then the season and the records. */
    public static function featureList(): array
    {
        $first = array_map(fn ($t) => $t['name'], self::tools());
        $rest = [];
        foreach (HowItWorks::stages() as $st) {
            foreach ($st['items'] as $it) {
                $rest[] = $it['name'];
            }
        }

        return array_values(array_unique(array_merge($first, $rest)));
    }

    /** Schema offers: the free plan and the plan with Anee. The pricing page carries every plan. */
    public static function offers(): array
    {
        $out = [];
        foreach (['libre', 'libreAnee'] as $t) {
            $c = config('tiers.' . $t);
            if (! $c) {
                continue;
            }
            $price = (float) (Region::tierPrice($t, 'month') ?? 0);
            $offer = ['@type' => 'Offer', 'name' => Tier::planName($t), 'price' => (string) $price, 'priceCurrency' => 'PHP',
                'url' => route('pricing'), 'availability' => 'https://schema.org/InStock'];
            if ($price > 0) {
                $offer['priceSpecification'] = ['@type' => 'UnitPriceSpecification', 'price' => (string) $price, 'priceCurrency' => 'PHP', 'unitText' => 'MONTH'];
                $offer['description'] = 'Anee, the smart farm technician, and every farm tool.';
            } else {
                $offer['description'] = 'Free forever, no card.';
            }
            $out[] = $offer;
        }

        return $out;
    }

    /** The SoftwareApplication node every page shares (@id = home#app). */
    public static function appSchema(array $extra = []): array
    {
        return array_merge([
            '@type' => 'SoftwareApplication',
            '@id' => url('/') . '#app',
            'name' => 'anee.io',
            'alternateName' => 'anee',
            'url' => url('/'),
            'description' => self::summary(true),
            'applicationCategory' => 'BusinessApplication',
            'applicationSubCategory' => 'Smart farming app with farm management',
            'operatingSystem' => 'Android, iOS, Windows, macOS (in the browser)',
            'inLanguage' => ['en', 'fil'],
            'countriesSupported' => 'PH',
            'audience' => ['@type' => 'Audience', 'audienceType' => 'Filipino farmers, farm owners and farm managers', 'geographicArea' => ['@type' => 'Country', 'name' => 'Philippines']],
            'screenshot' => asset('images/site/app/how/schedule.webp'),
            'featureList' => self::featureList(),
            'offers' => self::offers(),
            'isAccessibleForFree' => true,
            'publisher' => ['@type' => 'Organization', 'name' => 'anee.io', 'url' => url('/'), 'sameAs' => SocialLinks::sameAs()],
        ], $extra);
    }
}
