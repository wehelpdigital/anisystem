<?php

namespace App\Support;

/**
 * The farmers' stories under the plan card (partials.farmer-stories, 2026-12-16).
 *
 * Real farmers come first and only: the testimonials the owner writes in the mother app (AniSystem > Landing page >
 * Testimonials), read through LandingPage. While that list is empty the slider shows SAMPLES, the owner's choice the
 * same day ("just create them and their names for now i will change later", then "Public, labeled as samples" when
 * asked): seven made up farmers on stock portraits, every card marked "Sample story. Photo is an illustration.", no
 * stars, no review markup. They go away by themselves the moment one real testimonial is saved in the mother.
 * Never move a sample into the real list, and never draw one without its label.
 */
final class FarmerStories
{
    /** What every sample card says about itself. */
    public const SAMPLE_LABEL = 'Sample story. Photo is an illustration.';

    /** Seven sample farmers: name, what they grow, where, the result, their words, the picture in public/images/site/stories. */
    public const SAMPLES = [
        ['name' => 'Ernesto Ramos', 'role' => 'Rice farmer, 3 hectares', 'location' => 'Nueva Ecija', 'result' => '7.5 tons of palay per hectare',
            'quote' => 'I planted on the week When to Plant picked and kept every fertilizer day on time. It was my best harvest so far.', 'photo' => 'rice.jpg'],
        ['name' => 'Domingo Bautista', 'role' => 'Corn farmer, 5 hectares', 'location' => 'Isabela', 'result' => '9.2 tons of yellow corn per hectare',
            'quote' => 'NPK Plus counted the bags for the yield I wanted. I bought less fertilizer and still harvested more.', 'photo' => 'corn.jpg'],
        ['name' => 'Rosario Garcia', 'role' => 'Mango grower, 2 hectares', 'location' => 'Zambales', 'result' => '12 tons of mango per hectare',
            'quote' => 'The weather warning came before the rain, so the flowers were sprayed in time. We picked more fruit than ever.', 'photo' => 'mango.jpg'],
        ['name' => 'Liza Mendoza', 'role' => 'Ampalaya grower, half a hectare', 'location' => 'Pangasinan', 'result' => '22 tons of ampalaya per hectare',
            'quote' => 'Anee answers me in Tagalog even late at night. I fixed the yellow leaves before they cost me the crop.', 'photo' => 'ampalaya.jpg'],
        ['name' => 'Rolando Dela Cruz', 'role' => 'Coconut farmer, 4 hectares', 'location' => 'Quezon', 'result' => '90 nuts per tree in a year',
            'quote' => 'Every fertilizer day and every harvest is in one place now. I can see what each block of trees gives me.', 'photo' => 'coconut.jpg'],
        ['name' => 'Jerome Villanueva', 'role' => 'Lettuce grower, greenhouse', 'location' => 'Benguet', 'result' => '3.5 kg of lettuce per square meter each crop',
            'quote' => 'The calendar tells me what each bed needs today. No batch runs late, and my buyers get the same size every week.', 'photo' => 'lettuce.jpg'],
        ['name' => 'Maricel Santos', 'role' => 'Cacao farmer, 1.5 hectares', 'location' => 'Davao de Oro', 'result' => '1.6 tons of dried cacao beans per hectare',
            'quote' => 'I open the Disease Finder the day I see a spot on the pods. I spray only what is needed, and more pods reach harvest.', 'photo' => 'cacao.jpg'],
    ];

    /**
     * The stories to draw: the real testimonials when the owner has written any, else the labeled samples.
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

        return [
            'head' => 'Farmer stories',
            'items' => array_map(fn ($s) => $s + ['photoUrl' => asset('images/site/stories/' . $s['photo']), 'rating' => 0, 'sample' => true], self::SAMPLES),
            'samples' => true,
        ];
    }

    /** Only an entry with a name and either words or a result is drawn; at most twelve. */
    public static function usable(array $items): array
    {
        return array_values(array_slice(array_filter($items, fn ($t) => is_array($t) && trim((string) ($t['name'] ?? '')) !== ''
            && (trim((string) ($t['quote'] ?? '')) !== '' || trim((string) ($t['result'] ?? '')) !== '')), 0, 12));
    }
}
