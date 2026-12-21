<?php

namespace App\Support\Newsletter;

use App\Models\AsNlEmail;
use Illuminate\Support\Facades\DB;

/**
 * The old list's starter emails (2026-12-14): three short emails over about
 * ten days, in Anee's easy Taglish, for farmers who have not heard from us in
 * a long time. Each says who is writing and why they got it, shows one real
 * thing anee.io does, has one clear button, and an easy way out.
 *
 * Only what anee.io really has (config/tiers.php, the public site's pages).
 * Since 2026-12-15 there is no free plan: four plans by the month, Binhi
 * first. Binhi keeps a season's activities and notes, the weather now, and
 * the guides and finders for pests, diseases and weeds; Benta o Bilad and
 * Hatian come with Uhay. No numbers, no prices (the offer clock is per
 * visitor, an email cannot know it), no promises. The owner edits every word
 * in the builder before anything goes.
 */
final class OnboardTemplates
{
    /**
     * Write the starter emails as the sequence's steps.
     *
     * @return int how many emails were added
     */
    public static function add(string $who): int
    {
        $base = (int) DB::table('as_nl_onboard_steps')->where('deleteStatus', 1)->count();
        $n = 0;
        foreach (self::emails() as $i => $t) {
            $e = AsNlEmail::create([
                'priority' => Onboard::PRIORITY, 'position' => ($base + $i + 1) * 10, 'kind' => 'builder',
                'title' => $t['title'], 'subject' => $t['subject'], 'preheader' => $t['preheader'],
                'blocks' => Renderer::clean($t['content']), 'audience' => [], 'status' => 'draft',
                'note' => $t['note'], 'meta' => ['onboardStarter' => $i + 1],
                'createdBy' => $who, 'updatedBy' => $who, 'deleteStatus' => 1,
            ]);
            Onboard::addStep((int) $e->id, $t['wait'], $who);
            $n++;
        }

        return $n;
    }

    public static function emails(): array
    {
        $sign = fn (string $tag) => ['type' => 'text', 'html' => '<p>' . Voice::signOffHtml($tag) . '</p>'];

        return [
            [
                'wait' => 0,
                'title' => 'Old list 1: Kumusta, at ano ang anee.io',
                'subject' => 'Isang farm app, para sa bukid mo',
                'preheader' => 'Anee ito, mula sa anee.io. Maikli lang ito, promise.',
                'note' => 'The first email to the old list: who is writing, why they got it, what anee.io is, one button to choose a plan. Read it as a stranger would.',
                'content' => [
                    'kicker' => '', 'headline' => '', 'face' => '', 'hero' => ['src' => '', 'alt' => '', 'link' => ''],
                    'blocks' => [
                        ['type' => 'text', 'html' => '<p>Kumusta, *|GREET|*?</p>'
                            . '<p>Anee ito, mula sa anee.io. Sinusulatan kita dahil nasa dati naming listahan ng mga magsasaka ang email mo. Matagal na tayong hindi nagkakausap, kaya diretsahan na ako.</p>'
                            . '<p>Gumawa kami ng farm app para sa magsasakang Pilipino: ang <b>anee.io</b>. Buwan buwan ang bayad, at ikaw ang pipili ng plan na bagay sa bukid mo.</p>'],
                        ['type' => 'heading', 'text' => 'Ano ang kasama sa ' . \App\Support\Plans::name('binhi') . ', ang unang plan', 'size' => 'md'],
                        ['type' => 'list', 'style' => 'check', 'items' => [
                            'Isang talaan ng season mo: mga gawain, notes at yugto ng tanim',
                            'Ang lagay ng panahon ngayon sa bukid mo',
                            'Mga gabay sa pagtatanim ng bawat pananim',
                            'Panghanap ng peste, sakit at damo sa tanim mo',
                        ]],
                        ['type' => 'button', 'label' => 'Piliin ang plan mo', 'url' => 'https://anee.io/signup', 'align' => 'center', 'style' => 'solid'],
                        ['type' => 'text', 'html' => '<p>Kung ayaw mo nang makatanggap ng email mula sa amin, pindutin mo lang ang Unsubscribe sa pinakababa. Hindi ka na namin susulatan, walang tanong.</p>'],
                        $sign('isang season, isang talaan'),
                    ],
                ],
            ],
            [
                'wait' => 4,
                'title' => 'Old list 2: Basa o tuyo',
                'subject' => 'Basa o tuyo: alin ang mas kikita?',
                'preheader' => 'Isang kwentahan para sa susunod mong ani.',
                'note' => 'The second email, 4 days later: one real tool (Benta o Bilad, on Successful Farmer and Success Leader), one button.',
                'content' => [
                    'kicker' => '', 'headline' => '', 'face' => '', 'hero' => ['src' => '', 'alt' => '', 'link' => ''],
                    'blocks' => [
                        ['type' => 'text', 'html' => '<p>Hi *|GREET|*,</p>'
                            . '<p>Anee ulit. Noong isang araw, ipinakilala ko ang anee.io. Ngayon, isang bagay lang ang ipapakita ko.</p>'
                            . '<p>Tuwing anihan, may tanong na paulit-ulit: ibebenta ko na ba ang palay nang basa, diretso mula sa harvester? O patutuyuin ko muna?</p>'],
                        ['type' => 'callout', 'tone' => 'leaf', 'title' => 'Benta o Bilad', 'html' => '<p>Ilagay mo ang dami ng sako, ang hati ng harvester, ang gastos sa pagpapatuyo, at ang presyo ng basa at ng tuyo. Ipapakita nito kung alin ang mas malaki ang maiuuwi mo.</p>'],
                        ['type' => 'text', 'html' => '<p>Kasama ito sa ' . \App\Support\Plans::name('uhay') . ' at ' . \App\Support\Plans::name('ani') . ' plan.</p>'],
                        ['type' => 'button', 'label' => 'Subukan sa anee.io', 'url' => 'https://anee.io/signup', 'align' => 'center', 'style' => 'solid'],
                        ['type' => 'text', 'size' => 'sm', 'html' => '<p>Kung hindi ito para sa\'yo, ayos lang. Nasa ibaba ang Unsubscribe.</p>'],
                        $sign('kwenta muna bago benta'),
                    ],
                ],
            ],
            [
                'wait' => 6,
                'title' => 'Old list 3: Huling sulat',
                'subject' => 'Huling sulat ko na ito, maliban kung gusto mo pa',
                'preheader' => 'Isang pindot lang kung gusto mo pa ng farm tips ni Anee.',
                'note' => 'The last email, 6 days later: says plainly this is the last one unless they click. Nobody who does not click is added to the newsletter.',
                'content' => [
                    'kicker' => '', 'headline' => '', 'face' => '', 'hero' => ['src' => '', 'alt' => '', 'link' => ''],
                    'blocks' => [
                        ['type' => 'text', 'html' => '<p>*|GREET|*, huling sulat ko na ito.</p>'
                            . '<p>Ayokong mapuno ang inbox mo ng email na hindi mo hiningi. Kaya eto ang usapan: kung gusto mo pang makatanggap ng farm tips ni Anee, pindutin mo lang ang kahit anong link dito. Kung hindi, wala kang kailangang gawin. Hindi ka na namin susulatan.</p>'],
                        ['type' => 'heading', 'text' => 'Mababasa sa anee.io', 'size' => 'md'],
                        ['type' => 'list', 'style' => 'dot', 'items' => [
                            '<a href="https://anee.io/crops">Mga gabay sa pananim</a>',
                            'Mga <a href="https://anee.io/pests">peste</a> at <a href="https://anee.io/diseases">sakit ng halaman</a>',
                            '<a href="https://anee.io/how-to-plant">Paano magtanim</a> ng bawat pananim, hakbang hakbang',
                        ]],
                        ['type' => 'button', 'label' => 'Oo, gusto ko pa ng farm tips', 'url' => 'https://anee.io/blog', 'align' => 'center', 'style' => 'solid'],
                        $sign('salamat sa pagbasa'),
                    ],
                ],
            ],
        ];
    }
}
