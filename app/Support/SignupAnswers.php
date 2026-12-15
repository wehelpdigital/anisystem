<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * What the signup form asks beyond the account (2026-12-15, the owner: "if farmer is selected, ask the location of
 * farm (province) and how many hectares are being planted, and if the crop is rice, corn, vegetables, fruits
 * (checkboxes). if student ask the purpose if assignment, research, thesis, or others with dynamic textbox. for other
 * add purpose of joining with textbox. also add in the form where did you hear us").
 *
 * One row per account in as_signup_answers, written when the form is sent and again when a pending signup sends it
 * once more. The team's new signup email shows them (SignupAlert).
 */
final class SignupAnswers
{
    public const TABLE = 'as_signup_answers';

    /** The Philippines' provinces, and Metro Manila, for "Where is your farm?". */
    public const PROVINCES = [
        'Abra', 'Agusan del Norte', 'Agusan del Sur', 'Aklan', 'Albay', 'Antique', 'Apayao', 'Aurora', 'Basilan', 'Bataan',
        'Batanes', 'Batangas', 'Benguet', 'Biliran', 'Bohol', 'Bukidnon', 'Bulacan', 'Cagayan', 'Camarines Norte',
        'Camarines Sur', 'Camiguin', 'Capiz', 'Catanduanes', 'Cavite', 'Cebu', 'Cotabato', 'Davao de Oro', 'Davao del Norte',
        'Davao del Sur', 'Davao Occidental', 'Davao Oriental', 'Dinagat Islands', 'Eastern Samar', 'Guimaras', 'Ifugao',
        'Ilocos Norte', 'Ilocos Sur', 'Iloilo', 'Isabela', 'Kalinga', 'La Union', 'Laguna', 'Lanao del Norte',
        'Lanao del Sur', 'Leyte', 'Maguindanao del Norte', 'Maguindanao del Sur', 'Marinduque', 'Masbate', 'Metro Manila',
        'Misamis Occidental', 'Misamis Oriental', 'Mountain Province', 'Negros Occidental', 'Negros Oriental',
        'Northern Samar', 'Nueva Ecija', 'Nueva Vizcaya', 'Occidental Mindoro', 'Oriental Mindoro', 'Palawan', 'Pampanga',
        'Pangasinan', 'Quezon', 'Quirino', 'Rizal', 'Romblon', 'Samar', 'Sarangani', 'Siquijor', 'Sorsogon',
        'South Cotabato', 'Southern Leyte', 'Sultan Kudarat', 'Sulu', 'Surigao del Norte', 'Surigao del Sur', 'Tarlac',
        'Tawi-Tawi', 'Zambales', 'Zamboanga del Norte', 'Zamboanga del Sur', 'Zamboanga Sibugay',
    ];

    public const CROPS = ['rice' => 'Rice (palay)', 'corn' => 'Corn (mais)', 'vegetables' => 'Vegetables (gulay)', 'fruits' => 'Fruits (prutas)'];

    public const STUDENT_PURPOSES = ['assignment' => 'Assignment', 'research' => 'Research', 'thesis' => 'Thesis', 'others' => 'Others'];

    public const HEARD = [
        'facebook' => 'Facebook', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'google' => 'Google search',
        'friend' => 'A friend, family or neighbor', 'store' => 'An agri store or technician',
        'group' => 'A farmers group or cooperative', 'school' => 'A school or teacher', 'others' => 'Others',
    ];

    /** The rules for the answers of this occupation (the form shows only that one's questions). */
    public static function rules(string $occupation): array
    {
        $rules = [
            'heardFrom' => ['required', Rule::in(array_keys(self::HEARD))],
            'heardText' => ['nullable', 'required_if:heardFrom,others', 'string', 'max:150'],
        ];

        return $rules + match ($occupation) {
            'farmer' => [
                'farmProvince' => ['required', Rule::in(self::PROVINCES)],
                'farmHectares' => ['required', 'numeric', 'min:0.01', 'max:100000'],
                'crops' => ['required', 'array', 'min:1'],
                'crops.*' => [Rule::in(array_keys(self::CROPS))],
            ],
            'student' => [
                'studentPurpose' => ['required', Rule::in(array_keys(self::STUDENT_PURPOSES))],
                'purposeText' => ['nullable', 'required_if:studentPurpose,others', 'string', 'max:300'],
            ],
            'other' => [
                'joinPurpose' => ['required', 'string', 'max:300'],
            ],
            default => [],
        };
    }

    /** The words a refused answer gets. */
    public const MESSAGES = [
        'heardFrom.required' => 'Please tell us where you heard about us.',
        'heardFrom.in' => 'Please tell us where you heard about us.',
        'heardText.required_if' => 'Please tell us where you heard about us.',
        'farmProvince.required' => 'Please choose the province where your farm is.',
        'farmProvince.in' => 'Please choose the province where your farm is.',
        'farmHectares.required' => 'Please enter how many hectares you plant.',
        'farmHectares.numeric' => 'Please enter the hectares as a number, like 1.5.',
        'farmHectares.min' => 'Please enter how many hectares you plant.',
        'farmHectares.max' => 'Please check the hectares you entered.',
        'crops.required' => 'Please tick at least one crop you plant.',
        'crops.min' => 'Please tick at least one crop you plant.',
        'studentPurpose.required' => 'Please choose what it is for.',
        'studentPurpose.in' => 'Please choose what it is for.',
        'purposeText.required_if' => 'Please tell us what it is for.',
        'joinPurpose.required' => 'Please tell us why you are joining.',
    ];

    /** Keep this account's answers (the form's, for the occupation it chose). */
    public static function record(int $userId, string $occupation, Request $request): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }
        $farmer = $occupation === 'farmer';
        $student = $occupation === 'student';
        $crops = $farmer ? array_values(array_intersect(array_keys(self::CROPS), (array) $request->input('crops', []))) : [];
        $heard = (string) $request->input('heardFrom');
        $row = [
            'occupation' => $occupation,
            'farmProvince' => $farmer ? (string) $request->input('farmProvince') : null,
            'farmHectares' => $farmer ? round((float) $request->input('farmHectares'), 2) : null,
            'crops' => $farmer ? implode(',', $crops) : null,
            'purpose' => $student ? (string) $request->input('studentPurpose') : ($occupation === 'other' ? 'join' : null),
            'purposeText' => $student
                ? ($request->input('studentPurpose') === 'others' ? self::clip($request->input('purposeText'), 300) : null)
                : ($occupation === 'other' ? self::clip($request->input('joinPurpose'), 300) : null),
            'heardFrom' => array_key_exists($heard, self::HEARD) ? $heard : null,
            'heardText' => $heard === 'others' ? self::clip($request->input('heardText'), 150) : null,
            'updated_at' => now(),
        ];
        rescue(fn () => DB::table(self::TABLE)->updateOrInsert(['userId' => $userId], $row + ['created_at' => now()]), null, true);
    }

    /** This account's answers, or null. */
    public static function of(int $userId): ?object
    {
        return rescue(fn () => Schema::hasTable(self::TABLE) ? DB::table(self::TABLE)->where('userId', $userId)->first() : null, null, false);
    }

    /** "Farm in Nueva Ecija, 2.5 ha of rice and corn", "Student, for a thesis", in plain words. */
    public static function about(?object $a): string
    {
        if (! $a) {
            return 'Not given';
        }
        if ($a->occupation === 'farmer') {
            $crops = array_map(fn ($k) => strtolower(explode(' (', self::CROPS[$k] ?? $k)[0]), array_filter(explode(',', (string) $a->crops)));
            $list = count($crops) > 1 ? implode(', ', array_slice($crops, 0, -1)) . ' and ' . end($crops) : ($crops[0] ?? 'crops');
            $ha = rtrim(rtrim(number_format((float) $a->farmHectares, 2, '.', ''), '0'), '.');

            return 'Farm in ' . ($a->farmProvince ?: 'a province not given') . ', ' . $ha . ' ha of ' . $list;
        }
        if ($a->occupation === 'student') {
            $what = $a->purpose === 'others' ? trim((string) $a->purposeText) : strtolower(self::STUDENT_PURPOSES[$a->purpose] ?? '');

            return 'Student, for ' . ($what !== '' ? ($a->purpose === 'others' ? $what : 'a ' . $what) : 'a purpose not given');
        }

        return 'Joining to: ' . (trim((string) $a->purposeText) ?: 'not given');
    }

    /** Where they heard of anee.io, in their words when they wrote some. */
    public static function heard(?object $a): string
    {
        if (! $a || ! $a->heardFrom) {
            return 'Not given';
        }

        return $a->heardFrom === 'others' ? (trim((string) $a->heardText) ?: 'Others') : (self::HEARD[$a->heardFrom] ?? $a->heardFrom);
    }

    private static function clip($v, int $max): ?string
    {
        $v = trim(strip_tags((string) $v));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
