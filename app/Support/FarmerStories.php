<?php

namespace App\Support;

/**
 * The farmers' stories under the plan card (partials.farmer-stories, 2026-12-16).
 *
 * Real farmers come first and only: the testimonials the owner writes in the mother app (AniSystem > Landing page >
 * Testimonials), read through LandingPage. While that list is empty the slider shows SAMPLES, the owner's choice the
 * same day ("just create them and their names for now i will change later", then "Public, labeled as samples" when
 * asked): seven made up farmers on stock portraits, no stars, no review markup, in Tagalog since the same day (the
 * owner: "make it tagalog"). They go away by themselves the moment one real testimonial is saved in the mother.
 * The owner then had every sample label taken off: the per card label, the note line, the heading ("also remove
 * this", three times). With nothing left saying they are examples, the samples are drawn ONLY for admins (a preview
 * of the slider); visitors and members see no slider until a real story is saved, and then it shows to everyone.
 * Never move a sample into the real list, and never show the unlabeled samples to the public.
 */
final class FarmerStories
{
    /** The slider's name for screen readers while the admin preview shows the samples (no heading is drawn). */
    public const SAMPLE_HEAD = 'Halimbawang kuwento ng mga magsasaka';

    /** Seven sample farmers, in Tagalog: name, what they grow, where, the result, their words, the picture in public/images/site/stories. */
    public const SAMPLES = [
        ['name' => 'Ernesto Ramos', 'role' => 'Magsasaka ng palay, 3 ektarya', 'location' => 'Nueva Ecija', 'result' => '7.5 tonelada ng palay kada ektarya',
            'quote' => 'Nagtanim ako sa linggong pinili ng When to Plant at nasunod ko sa oras ang bawat abono. Ito ang pinakamagandang ani ko sa ngayon.', 'photo' => 'rice.jpg'],
        ['name' => 'Domingo Bautista', 'role' => 'Magsasaka ng mais, 5 ektarya', 'location' => 'Isabela', 'result' => '9.2 tonelada ng dilaw na mais kada ektarya',
            'quote' => 'Binilang ng NPK Plus ang sako ng abono para sa ani na gusto ko. Mas kaunti ang nabili kong abono pero mas marami ang inani ko.', 'photo' => 'corn.jpg'],
        ['name' => 'Rosario Garcia', 'role' => 'Nagtatanim ng mangga, 2 ektarya', 'location' => 'Zambales', 'result' => '12 tonelada ng mangga kada ektarya',
            'quote' => 'Dumating ang babala sa panahon bago umulan, kaya naispreyan agad ang mga bulaklak. Ngayon lang kami nakapitas ng ganito karaming bunga.', 'photo' => 'mango.jpg'],
        ['name' => 'Liza Mendoza', 'role' => 'Nagtatanim ng ampalaya, kalahating ektarya', 'location' => 'Pangasinan', 'result' => '22 tonelada ng ampalaya kada ektarya',
            'quote' => 'Sumasagot si Anee sa Tagalog kahit gabi na. Naayos ko ang paninilaw ng dahon bago pa nito masira ang tanim ko.', 'photo' => 'ampalaya.jpg'],
        ['name' => 'Rolando Dela Cruz', 'role' => 'Magsasaka ng niyog, 4 ektarya', 'location' => 'Quezon', 'result' => '90 bunga kada puno sa isang taon',
            'quote' => 'Nasa iisang lugar na ang bawat abono at bawat ani. Kita ko na kung ano ang ibinibigay ng bawat bahagi ng niyugan ko.', 'photo' => 'coconut.jpg'],
        ['name' => 'Jerome Villanueva', 'role' => 'Nagtatanim ng lettuce sa greenhouse', 'location' => 'Benguet', 'result' => '3.5 kilo ng lettuce kada metro kuwadrado bawat tanim',
            'quote' => 'Sinasabi ng kalendaryo kung ano ang kailangan ng bawat kama ngayong araw. Walang batch na nahuhuli, at iisa ang laki ng naibebenta ko bawat linggo.', 'photo' => 'lettuce.jpg'],
        ['name' => 'Maricel Santos', 'role' => 'Magsasaka ng cacao, 1.5 ektarya', 'location' => 'Davao de Oro', 'result' => '1.6 tonelada ng tuyong buto ng cacao kada ektarya',
            'quote' => 'Binubuksan ko ang Disease Finder sa mismong araw na may makita akong batik sa bunga. Iniispreyan ko lang ang kailangan, kaya mas maraming bunga ang umaabot sa anihan.', 'photo' => 'cacao.jpg'],
    ];

    /**
     * The stories to draw: the real testimonials when the owner has written any, else the samples for an admin only,
     * else nothing.
     *
     * @return array{head: string, items: array<int, array>, samples: bool}
     */
    public static function get(): array
    {
        $head = 'Farmers who plan with anee.io';
        $real = [];
        try {
            $lp = LandingPage::content();
            $real = (array) ($lp['testimonials']['items'] ?? []);
            $head = trim((string) ($lp['testimonials']['headline'] ?? '')) ?: $head;
        } catch (\Throwable $e) {
            $real = [];
        }
        $real = self::usable($real);
        if ($real) {
            return ['head' => $head, 'items' => $real, 'samples' => false];
        }
        if (! self::previewer()) {
            return ['head' => $head, 'items' => [], 'samples' => false];
        }

        return [
            'head' => self::SAMPLE_HEAD,
            'items' => array_map(fn ($s) => $s + ['photoUrl' => asset('images/site/stories/' . $s['photo']), 'rating' => 0, 'sample' => true], self::SAMPLES),
            'samples' => true,
        ];
    }

    /** An admin (not a member looked at through impersonation) sees the samples as a preview. */
    private static function previewer(): bool
    {
        try {
            $user = auth()->user();

            return $user && $user->isSuperAdmin();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Only an entry with a name and either words or a result is drawn; at most twelve. */
    public static function usable(array $items): array
    {
        return array_values(array_slice(array_filter($items, fn ($t) => is_array($t) && trim((string) ($t['name'] ?? '')) !== ''
            && (trim((string) ($t['quote'] ?? '')) !== '' || trim((string) ($t['result'] ?? '')) !== '')), 0, 12));
    }
}
