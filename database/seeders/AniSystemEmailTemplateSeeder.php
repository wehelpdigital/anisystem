<?php

namespace Database\Seeders;

use App\Models\EmailTemplate;
use App\Support\EmailSkin as S;
use App\Support\Newsletter\Voice;
use App\Support\Plans;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Every email this app sends, in the anee.io design.
 *
 * The bodies are BUILT here and stored whole, rather than assembled at send
 * time, because the mother app's editors edit the stored row — a template
 * that only became itself on the way out could not be edited or previewed.
 * EmailSkin is what keeps them consistent while they are being made.
 *
 * WHAT IS THE OWNER'S AND WHAT IS OURS.
 * Each row also keeps the version we last shipped (`defaultSubject`,
 * `defaultBodyHtml`). A body that still equals it has never been touched by
 * hand, so a new design may replace it; a body that differs is somebody's
 * work and is left exactly as it is — only the stored default moves on, which
 * is what the mother app's "Restore the anee.io design" button offers them.
 * Rows from before those columns existed fall back to the old test: never
 * saved since it was created means nobody has edited it.
 *
 * New keys are always added. Safe to run as often as you like.
 */
class AniSystemEmailTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $hasDefaults = Schema::hasColumn('as_email_templates', 'defaultBodyHtml');

        foreach ($this->templates() as $key => $t) {
            $row = EmailTemplate::withoutGlobalScopes()
                ->where('groupKey', 'AniSystem')
                ->where('templateKey', $key)
                ->first();

            if (! $row) {
                $row = new EmailTemplate([
                    'groupKey' => 'AniSystem',
                    'templateKey' => $key,
                    'templateName' => $t['name'],
                    'subject' => $t['subject'],
                    'bodyHtml' => $t['body'],
                    'availableTags' => $t['tags'],
                    'isActive' => 1,
                    'deleteStatus' => 1,
                ]);
                if ($hasDefaults) {
                    $row->defaultSubject = $t['subject'];
                    $row->defaultBodyHtml = $t['body'];
                }
                if (isset($t['blocks'])) {
                    $row->blocks = json_encode($t['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                $row->save();

                continue;
            }

            $untouchedSince = ! $row->updated_at || ! $row->created_at || $row->updated_at->eq($row->created_at);

            $bodyIsOurs = blank($row->bodyHtml) || ($hasDefaults && $row->defaultBodyHtml !== null
                ? self::same($row->bodyHtml, $row->defaultBodyHtml)
                : $untouchedSince);
            $subjectIsOurs = blank($row->subject) || ($hasDefaults && $row->defaultSubject !== null
                ? self::same($row->subject, $row->defaultSubject)
                : $untouchedSince);

            // The tag list is documentation: always worth keeping current.
            $row->availableTags = $t['tags'];

            if ($bodyIsOurs) {
                $row->bodyHtml = $t['body'];
                // The builder's blocks are the editable form of that same
                // body; a body we replace takes its matching blocks along.
                if (isset($t['blocks'])) {
                    $row->blocks = json_encode($t['blocks'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }
            if ($subjectIsOurs) {
                $row->subject = $t['subject'];
            }
            if ($hasDefaults) {
                $row->defaultSubject = $t['subject'];
                $row->defaultBodyHtml = $t['body'];
            }

            // Not a person's edit, so it does not move updated_at: that
            // stamp is the old "has anybody touched this" signal.
            $row->timestamps = false;
            $row->save();
        }
    }

    private static function same(?string $a, ?string $b): bool
    {
        $n = fn ($s) => trim(str_replace("\r\n", "\n", (string) $s));

        return $n($a) === $n($b);
    }

    /**
     * @return array<string, array{name:string,subject:string,tags:string,body:string,blocks?:array}>
     */
    public function templates(): array
    {
        $contact = 'Questions? Write to <a href="mailto:support@anee.io">support@anee.io</a> and a real person will answer.';

        return [

            /* ------------------------------------------------------------
             | Joining
             * ---------------------------------------------------------- */

            'email_verification' => [
                'name' => 'Sign-up — confirm your email',
                'subject' => 'Confirm your email — {{siteName}}',
                'tags' => '{{firstName}}, {{verifyUrl}}, {{thanks}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>{{thanks}} for signing up! One tap and your anee.io account opens. Then choose your plan, and your cropping '
                    . 'schedules, the activities board and Anee, your smart farm technician, are waiting on the other side.</p>'
                    . S::button('Confirm my email', '{{verifyUrl}}')
                    . S::note('The link works for 3 days. If you did not sign up for anee.io, you can ignore this email and nothing will happen.'),
                    'Confirm your email',
                    ['face' => 'happy', 'eyebrow' => 'One last step', 'preheader' => 'One tap and your anee.io account is open.',
                     'why' => 'You are getting this because this address was used to sign up at anee.io.']
                ),
            ],

            /* The 3 digit code (2026-12-15, the owner: "user pays first before registration ... have a code entered
             * in the verification, not link"). Mailed after the payment, typed on the anee.io page to finish the
             * registration; also asked of an older account that never confirmed its address. App\Support\EmailConfirm
             * ::sendCode fills {{code}}. */
            'email_code' => [
                'name' => 'Sign-up — your 3 digit code',
                'subject' => 'Your anee.io code: {{code}}',
                'tags' => '{{firstName}}, {{code}}, {{thanks}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Here is your code. Type it on the anee.io page to confirm your email and finish your registration.</p>'
                    . S::code('{{code}}')
                    . '<p>Then your farm opens: your cropping calendar, your lots and the tools of your plan.</p>'
                    . S::note('The code works for 24 hours. If you asked for more than one, use the newest. If you did not sign up for anee.io, you can ignore this email and nothing will happen.'),
                    'Your code',
                    ['face' => 'happy', 'eyebrow' => 'Last step', 'preheader' => 'Your anee.io code is {{code}}. Type it on the page to finish.',
                     'why' => 'You are getting this because this address was used to sign up at anee.io.']
                ),
            ],

            /* Three reminders for an address that was never confirmed (2026-12-01, the owner: "emailed when failed
             * to or did not confirm email, up to 3 times, with fomo like last chance mo na in the third").
             * App\Support\ConfirmReminders sends them a day, three days and six days after the first ask, each
             * with a fresh link. Anee's voice, as in the welcome. The last one is honest FOMO: it is the last
             * reminder and the link lasts 3 days; nothing is said to be deleted, because nothing is. */
            'confirm_reminder_1' => [
                'name' => 'Sign-up — reminder 1 of 3, type your code',
                'subject' => '{{firstName}}, ang code mo para matapos ang anee.io account mo',
                'tags' => '{{firstName}}, {{code}}, {{verifyUrl}}, {{siteName}}',
                'body' => S::wrap(
                    S::steps(1, 3, 'Paalala 1 ng 3')
                    . '<p>Hi {{firstName}},</p>'
                    . '<p>Si Anee ito, mula sa anee.io.</p>'
                    . '<p>Salamat sa pag sign up! May isang hakbang pang naiwan: hindi pa verified ang account mo.</p>'
                    . '<p>Baka natabunan lang ng ibang email ang una kong padala. Nangyayari yan. (lalo na kung puno ng promo ang inbox, haha)</p>'
                    . '<p><strong>Ito ang bago mong code. Mag-log in sa anee.io at i-type ito, at tapos na.</strong></p>'
                    . S::code('{{code}}', 'Ang code mo')
                    . S::button('Mag-log in at i-type ang code', '{{verifyUrl}}')
                    . S::panel(S::label('Naghihintay sa loob') . S::ticks([
                        '<b>Cropping calendar.</b> Ang bawat gawain ng season mo, lalabas sa tamang araw.',
                        '<b>Global Lots.</b> Sariling notes, photos at drawing ang bawat lote mo.',
                        '<b>Weather ngayon at bukas,</b> para alam mo kung tuloy ang spray.',
                        '<b>Level Up Farmers,</b> ang exclusive na Facebook group namin.',
                    ]))
                    . S::note('Gagana ang code sa loob ng 24 oras. Kung lumipas na, mag-log in ka lang at magpapadala kami ng bago. Kung hindi ikaw ang nag sign up, huwag mo na itong pansinin at walang mangyayari.')
                    . '<p>' . Voice::signOffHtml('isang code na lang') . '</p>',
                    'Naiwan mo ang isang hakbang',
                    ['face' => 'wave', 'eyebrow' => 'Isang hakbang na lang', 'preheader' => 'Ang code mo ay {{code}}. I-type ito sa anee.io at tapos na ang account mo.',
                     'why' => 'You are getting this because this address was used to sign up at anee.io and is not verified yet. We send three reminders at most, then we stop.']
                ),
            ],

            'confirm_reminder_2' => [
                'name' => 'Sign-up — reminder 2 of 3, account on hold',
                'subject' => 'Naka hold pa ang anee.io account mo, {{firstName}}',
                'tags' => '{{firstName}}, {{code}}, {{verifyUrl}}, {{siteName}}',
                'body' => S::wrap(
                    S::steps(2, 3, 'Paalala 2 ng 3')
                    . '<p>Hi {{firstName}},</p>'
                    . '<p>Isipin mo ang binhi na nabili mo na. Bayad na, maganda ang klase, pero nasa sako pa rin sa bodega. (halimbawa lang ito)</p>'
                    . '<p>Walang tutubo hangga\'t hindi naitatanim, diba?</p>'
                    . '<p>Ganyan ang anee.io account mo ngayon. Nagawa mo na, pero naka hold pa, kasi hindi pa verified ang email mo.</p>'
                    . '<p>Bakit namin ito hinihingi? Para ikaw lang ang makapasok sa account mo, at para siguradong umabot sa iyo ang mga paalala ng season mo.</p>'
                    . S::code('{{code}}', 'Ang code mo')
                    . S::button('Mag-log in at i-type ang code', '{{verifyUrl}}')
                    . S::panel(S::label('Pag verified ka na, tatlong minuto lang ang unang gagawin') . '<ol style="margin:6px 0 0 18px;padding:0;">'
                        . '<li style="margin:0 0 6px;">Piliin ang tanim at ang petsa ng tanim.</li>'
                        . '<li style="margin:0 0 6px;">Idagdag ang lote mo, para may sariling tala ang bawat isa.</li>'
                        . '<li style="margin:0;">Silipin ang gawain mo para bukas.</li></ol>', 'gold')
                    . S::note('Gagana ang code sa loob ng 24 oras. Kung lumipas na, mag-log in ka lang at magpapadala kami ng bago. Kung hindi ikaw ang nag sign up, huwag mo na itong pansinin.')
                    . '<p>' . Voice::signOffHtml('itanim na natin ang binhi') . '</p>'
                    . '<p>P.S. Mali ba ang email na nagamit mo? Mag-log in ka at palitan ito sa pahina ng code, o sumulat sa <a href="mailto:support@anee.io" style="color:#3d6b22;font-weight:700;">support@anee.io</a> at aayusin namin.</p>',
                    'Nakaabang pa ang account mo',
                    ['face' => 'thinking', 'eyebrow' => 'Naka hold pa', 'preheader' => 'Nandiyan na ang lahat. Isang code na lang ang kulang: {{code}}.',
                     'why' => 'You are getting this because this address was used to sign up at anee.io and is not verified yet. We send three reminders at most, then we stop.']
                ),
            ],

            'confirm_reminder_3' => [
                'name' => 'Sign-up — reminder 3 of 3, last chance',
                'subject' => 'Last chance mo na, {{firstName}}',
                'tags' => '{{firstName}}, {{code}}, {{verifyUrl}}, {{siteName}}',
                'body' => S::wrap(
                    S::steps(3, 3, 'Paalala 3 ng 3, ang huli')
                    . '<p>Hi {{firstName}},</p>'
                    . '<p>Diretsahan na ako. Ito na ang huling email ko tungkol dito.</p>'
                    . '<p>Hindi pa rin verified ang account mo, kaya sarado pa rin ang anee.io mo. Pagkatapos nito, hindi na kita kukulitin. (promise)</p>'
                    . S::countdown('24', 'oras', '<strong>na lang gagana ang code sa ibaba.</strong><br>Pag lumampas, mag-log in ka lang at magpapadala kami ng bago.')
                    . S::code('{{code}}', 'Ang code mo')
                    . '<p>Habang sarado ang account mo, ito ang hindi mo pa nagagamit:</p>'
                    . S::ticks([
                        '<b>Ang cropping calendar</b> na nagsasabi ng gawain mo araw araw.',
                        '<b>Ang buong gabay</b> sa peste, sakit, damo at kakulangan sa sustansya.',
                        '<b>Ang weather</b> ngayon at bukas para sa lugar mo.',
                        '<b>Level Up Farmers,</b> ang exclusive na Facebook group namin.',
                    ], 'lock')
                    . S::button('Buksan na ang account ko', '{{verifyUrl}}')
                    . S::note('Kung hindi ka na interesado, ayos lang. Wala ka nang ibang matatanggap na paalala tungkol dito. Kung hindi ikaw ang nag sign up, huwag mo na itong pansinin.')
                    . '<p>' . Voice::signOffHtml('huling katok sa pinto') . '</p>',
                    'Last chance mo na',
                    ['face' => 'worried', 'eyebrow' => 'Huling paalala', 'preheader' => 'Huling paalala ko na ito. Ang code mo ay {{code}}.',
                     'why' => 'You are getting this because this address was used to sign up at anee.io and is not verified yet. This is the last of three reminders.']
                ),
            ],

            /* A signup that stopped before paying (2026-12-15, the owner: "will send abandonment emails if client did
             * not continue to pay or so. note that these emails of abandonment should also be setup in the mother
             * software"). App\Support\SignupReminders sends them 2 hours, a day and three days after the signup;
             * paying stops them. Anee's voice, as in the confirm reminders. Honest: the account stays saved, and
             * nothing is said to be deleted, because nothing is. */
            'signup_pay_reminder_1' => [
                'name' => 'Sign-up — payment reminder 1 of 3, your account is saved',
                'subject' => '{{firstName}}, naka-save na ang anee.io account mo',
                'tags' => '{{firstName}}, {{planName}}, {{finishUrl}}, {{siteName}}',
                'body' => S::wrap(
                    S::steps(1, 3, 'Paalala 1 ng 3')
                    . '<p>Hi {{firstName}},</p>'
                    . '<p>Si Anee ito, mula sa anee.io.</p>'
                    . '<p>Salamat sa pag sign up! Naka-save na ang account mo at ang plan na pinili mo, <strong>{{planName}}</strong>. Pero hindi pa tapos ang registration mo, kasi wala pang bayad.</p>'
                    . '<p>Baka naputol lang ang signal, o may tinapos ka muna. Nangyayari yan.</p>'
                    . S::panel(S::label('Dalawang hakbang na lang') . '<ol style="margin:6px 0 0 18px;padding:0;">'
                        . '<li style="margin:0 0 6px;">Mag-log in at bayaran ang plan mo. I-scan ang QR code gamit ang kahit anong bank o wallet app, tapos i-upload ang resibo at ang reference number.</li>'
                        . '<li style="margin:0;">I-type ang 3 digit code na ipapadala namin sa email mo.</li></ol>', 'gold')
                    . S::button('Tapusin ang sign up ko', '{{finishUrl}}')
                    . S::panel(S::label('Naghihintay sa loob') . S::ticks([
                        '<b>Cropping calendar.</b> Ang bawat gawain ng season mo, lalabas sa tamang araw.',
                        '<b>Weather para sa bukid mo,</b> para alam mo kung tuloy ang spray.',
                        '<b>Workers, gastos at ani,</b> nakatala lote por lote.',
                        '<b>Level Up Farmers,</b> ang exclusive na Facebook group namin.',
                    ]))
                    . S::note('May tanong ka sa pagbabayad? Sumulat sa <a href="mailto:support@anee.io" style="color:#3d6b22;font-weight:700;">support@anee.io</a> at isang tao ang sasagot. Kung hindi ikaw ang nag sign up, huwag mo na itong pansinin.')
                    . '<p>' . Voice::signOffHtml('isang bayad na lang') . '</p>',
                    'Naka-save na ang account mo',
                    ['face' => 'wave', 'eyebrow' => 'Isang hakbang na lang', 'preheader' => 'Naka-save na ang {{planName}} mo. Bayaran lang at i-type ang code, at bukas na ang bukid mo.',
                     'why' => 'You are getting this because this address was used to sign up at anee.io and the sign up is not finished. We send three reminders at most, then we stop.']
                ),
            ],

            'signup_pay_reminder_2' => [
                'name' => 'Sign-up — payment reminder 2 of 3, your plan is waiting',
                'subject' => 'Nakaabang pa ang {{planName}} mo, {{firstName}}',
                'tags' => '{{firstName}}, {{planName}}, {{finishUrl}}, {{siteName}}',
                'body' => S::wrap(
                    S::steps(2, 3, 'Paalala 2 ng 3')
                    . '<p>Hi {{firstName}},</p>'
                    . '<p>Kahapon ka nag sign up sa anee.io. Naka-save pa rin ang account mo at ang <strong>{{planName}}</strong> na pinili mo, naghihintay lang ng bayad.</p>'
                    . '<p>Alam ko, maraming app ang nangangako. Kaya ito ang totoo: ang anee.io ang nagsasabi kung ano ang gagawin sa bawat lote mo, at kailan. Mula sa paghahanda ng lupa hanggang sa ani.</p>'
                    . S::panel(S::label('Ang unang linggo mo sa anee.io') . S::ticks([
                        '<b>Unang araw.</b> Ilagay ang tanim at ang petsa ng tanim. Lalabas ang buong kalendaryo ng season.',
                        '<b>Araw araw.</b> Ang gawain ngayon at ang weather sa lugar mo, bago ka mag spray o mag abono.',
                        '<b>Bawat linggo.</b> Ang gastos at ang trabaho ng workers, nakatala na, hindi na hula.',
                    ]))
                    . S::button('Bayaran at simulan na', '{{finishUrl}}')
                    . S::note('Walang kontrata, at pwede kang huminto kahit kailan. Kung may tanong ka, sumulat sa <a href="mailto:support@anee.io" style="color:#3d6b22;font-weight:700;">support@anee.io</a>.')
                    . '<p>' . Voice::signOffHtml('itanim na natin') . '</p>',
                    'Nakaabang pa ang plan mo',
                    ['face' => 'thinking', 'eyebrow' => 'Naka-save pa', 'preheader' => 'Naka-save pa rin ang account mo. Bayaran lang at bukas na ang bukid mo.',
                     'why' => 'You are getting this because this address was used to sign up at anee.io and the sign up is not finished. We send three reminders at most, then we stop.']
                ),
            ],

            'signup_pay_reminder_3' => [
                'name' => 'Sign-up — payment reminder 3 of 3, last reminder',
                'subject' => 'Huling paalala ko na ito, {{firstName}}',
                'tags' => '{{firstName}}, {{planName}}, {{finishUrl}}, {{siteName}}',
                'body' => S::wrap(
                    S::steps(3, 3, 'Paalala 3 ng 3, ang huli')
                    . '<p>Hi {{firstName}},</p>'
                    . '<p>Diretsahan na ako. Ito na ang huling email ko tungkol sa sign up mo.</p>'
                    . '<p>Naka-save pa rin ang account mo at ang <strong>{{planName}}</strong>. Pero hangga\'t walang bayad, sarado ito. Pagkatapos nito, hindi na kita kukulitin. (promise)</p>'
                    . '<p>Habang sarado ang account mo, ito ang hindi mo pa nagagamit:</p>'
                    . S::ticks([
                        '<b>Ang cropping calendar</b> na nagsasabi ng gawain mo araw araw.',
                        '<b>Ang buong gabay</b> sa peste, sakit, damo at kakulangan sa sustansya.',
                        '<b>Ang weather</b> ngayon at bukas para sa lugar mo.',
                        '<b>Level Up Farmers,</b> ang exclusive na Facebook group namin.',
                    ], 'lock')
                    . S::button('Tapusin na ang sign up ko', '{{finishUrl}}')
                    . S::note('Kung hindi ka na interesado, ayos lang. Wala ka nang ibang matatanggap na paalala tungkol dito. Kung hindi ikaw ang nag sign up, huwag mo na itong pansinin.')
                    . '<p>' . Voice::signOffHtml('huling katok sa pinto') . '</p>',
                    'Huling paalala',
                    ['face' => 'worried', 'eyebrow' => 'Huling paalala', 'preheader' => 'Naka-save pa rin ang account mo. Ito na ang huling paalala ko.',
                     'why' => 'You are getting this because this address was used to sign up at anee.io and the sign up is not finished. This is the last of three reminders.']
                ),
            ],

            /* The welcome (2026-11-16, the owner: "make sure have the email content to explain what is
             * anee.io, make it welcoming, persuasive"). Written as Anee in the newsletter's voice
             * (App\Support\Newsletter\Voice): Taglish, short paragraphs, one column, no dashes, signed
             * "Rooting for you, Anee". It says what every plan opens and that the chat is on the top plan (2026-12-15: no
             * free plan; since the pay first sign up most have paid already, a Google sign up has not); the lowest plan's price comes in as
             * {{plusPrice}} (NewMemberWelcome), so a price change never needs this text changed. */
            'registration_welcome' => [
                'name' => 'Sign-up — welcome, after confirming',
                'subject' => 'Welcome sa anee.io, {{firstName}}! Ganito ito gumagana',
                'tags' => '{{firstName}}, {{lastName}}, {{email}}, {{siteName}}, {{loginUrl}}, {{plusPrice}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Welcome sa anee.io! Ako si Anee. Oo, ako yung kumakaway sa taas. (haha)</p>'
                    . '<p>Confirmed na ang account mo. Kung may plan ka na, bukas na ang bukid mo. Kung wala pa, isang hakbang na lang: pumili ng plan. Nagsisimula ito sa {{plusPrice}} lang, walang kontrata, at pwede kang huminto kahit kailan.</p>'
                    . '<p>Kaya diretsahan na tayo. Ano ba talaga ang anee.io?</p>'
                    . '<p>Isipin mo ang notebook mo sa bukid. Yung may petsa ng tanim, listahan ng abono at mga gastos. Halos lahat ng magsasaka may ganyan, diba?</p>'
                    . '<p>Ngayon, isipin mo na yung notebook na yan ay marunong magpaalala. Alam niya kung ilang araw na ang tanim mo. Sinasabi niya kung kailan mag aabono, kailan babantayan ang peste, at magkano na ang nagastos mo.</p>'
                    . '<p><strong>Yan ang anee.io: ang buong season mo, nakaayos araw araw, sa phone mo.</strong></p>'
                    . S::panel(S::label('Kasama sa bawat plan') . '<ul style="margin:6px 0 0 18px;padding:0;"><li style="margin:0 0 6px;"><b>Cropping calendar.</b> Piliin ang tanim at ang petsa ng tanim, at lalabas ang bawat gawain sa tamang araw.</li><li style="margin:0 0 6px;"><b>Global Lots.</b> Bawat lote mo may sariling notes, photos at drawing.</li><li style="margin:0 0 6px;"><b>Weather ngayon at bukas,</b> para alam mo kung tuloy ang spray.</li><li style="margin:0 0 6px;"><b>How to Plant at ang mga finder</b> para sa peste, sakit, damo at kakulangan sa sustansya.</li><li style="margin:0;"><b>Observations, gastos at farm news,</b> pati offline mode kahit walang signal.</li></ul>')
                    . '<p>Pero aaminin ko na. Ang hinahanap ng karamihan sa anee.io ay ako. (pasensya na, kailangan ko lang sabihin)</p>'
                    . '<p>Ako ang smart farm technician ng anee.io. Pwede mo akong tanungin kahit alas dos ng madaling araw. Kunan mo ng litrato ang dahon na may batik, at sasabihin ko kung ano ito at ano ang gagawin mo.</p>'
                    . '<p>Hindi ako basta sumasagot. Tinitingnan ko muna ang lupa ng lote mo, ang panahon sa lugar mo at ang variety mo.</p>'
                    . '<p>Kasama rin dito ang buong gabay namin sa peste, sakit, damo, binhi at kakulangan sa sustansya, at ang mga field helper na tumutulong pumili ng tamang gamot.</p>'
                    . '<p>Kaya ba ng anee.io na pataasin ang ani mo? <strong>Oo.</strong> Hindi dahil sa magic. Kundi dahil wala nang gawain na nakakalimutan, at may basehan ang bawat desisyon. <a href="https://anee.io/blog/can-anee-io-increase-my-yield" style="color:#3d6b22;font-weight:700;">Basahin kung paano</a>.</p>'
                    . '<p>Ang chat ko ay kasama sa <strong>' . Plans::name('ani') . '</strong> plan. Ang mga gabay at finder ay kasama na sa bawat plan, mula {{plusPrice}} lang.</p>'
                    . S::button('Buksan ang anee.io', '{{loginUrl}}', false)
                    . S::panel(S::label('Ang unang gagawin mo, tatlong minuto lang') . '<ol style="margin:6px 0 0 18px;padding:0;"><li style="margin:0 0 6px;">Piliin ang plan mo, kung wala ka pa.</li><li style="margin:0 0 6px;">Gumawa ng unang season: ang tanim at ang petsa ng tanim.</li><li style="margin:0 0 6px;">Idagdag ang lote mo, para may sariling tala ang bawat isa.</li><li style="margin:0;">Silipin ang gawain mo para bukas.</li></ol>', 'gold')
                    . '<p>Ayan. Hindi mo kailangang matutunan lahat ngayon. Isang season lang muna.</p>'
                    . '<p>' . Voice::signOffHtml('ang notebook na marunong magpaalala') . '</p>'
                    . '<p>P.S. May tanong ka? Sumulat ka lang sa <a href="mailto:support@anee.io" style="color:#3d6b22;font-weight:700;">support@anee.io</a>. Totoong tao ang sasagot.</p>',
                    'Welcome sa anee.io, {{firstName}}',
                    ['face' => 'wave', 'eyebrow' => 'Confirmed na ang account mo', 'preheader' => 'Ano ang anee.io, ano ang kasama sa plan mo, at ang unang gagawin mo.']
                ),
            ],

            /* A worker who set up their login from a farm's invite (2026-11-16). Same voice as the welcome above;
             * WorkerInviteController sends it once, only for an account the invite made. */
            'worker_welcome' => [
                'name' => 'Worker — welcome, after accepting an invite',
                'subject' => 'Welcome sa team, {{firstName}}! Bukas na ang anee.io mo',
                'tags' => '{{firstName}}, {{lastName}}, {{bossName}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Welcome sa anee.io! Ako si Anee.</p>'
                    . '<p>Isinama ka ni <strong>{{bossName}}</strong> sa team ng bukid niya, at bukas na ang login mo.</p>'
                    . '<p>Ganito ang anee.io. Ang buong season ng bukid ay nakaayos araw araw: kailan magtatanim, mag aabono, mag spray at mag aani. Wala nang hulaan kung ano ang gagawin bukas.</p>'
                    . S::panel(S::label('Ano ang makikita mo sa loob') . '<ul style="margin:6px 0 0 18px;padding:0;"><li style="margin:0 0 6px;">Ang mga season na binuksan ni {{bossName}} para sa iyo, at ang mga gawain sa bawat araw.</li><li style="margin:0 0 6px;">Depende sa ibinigay sa iyo, pwede mo ring markahan na tapos ang gawain at maglagay ng notes at photos, para alam agad ng may ari.</li><li style="margin:0;">Ang weather ngayon at bukas, para alam mo kung tuloy ang spray.</li></ul>')
                    . S::button('Buksan ang anee.io', '{{loginUrl}}', false)
                    . '<p>Isa pa. May sarili ka bang lupa, kahit maliit?</p>'
                    . '<p>May sarili ring bukid ang account mo. Pwede kang gumawa ng sarili mong season sa parehong login kapag pumili ka ng plan, at hiwalay ito sa bukid ni {{bossName}}. Pagbukas mo ng anee.io, pipiliin mo lang kung aling bukid ang titingnan.</p>'
                    . '<p>' . Voice::signOffHtml('isang team, isang kalendaryo') . '</p>'
                    . '<p>P.S. Hindi mo alam kung saan magsisimula? Itanong mo kay {{bossName}} kung aling season ang sa iyo, o sumulat sa <a href="mailto:support@anee.io" style="color:#3d6b22;font-weight:700;">support@anee.io</a>.</p>',
                    'Welcome sa team, {{firstName}}',
                    ['face' => 'wave', 'eyebrow' => 'Bukas na ang login mo', 'preheader' => 'Isinama ka sa team ng bukid. Ito ang makikita mo sa loob.',
                     'why' => 'You are getting this because you accepted an invite to a farm team on anee.io.']
                ),
            ],

            'password_reset' => [
                'name' => 'Account — reset your password',
                'subject' => 'Reset your {{siteName}} password',
                'tags' => '{{firstName}}, {{resetUrl}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Someone — we hope you — asked to reset the password on your anee.io account. '
                    . 'Tap the button to choose a new one.</p>'
                    . S::button('Choose a new password', '{{resetUrl}}')
                    . S::panel('The link works for <strong>60 minutes</strong>, and only once. Asking for another is no trouble.', 'gold')
                    . S::note('If you did not ask for this, ignore this email — your password stays as it is.'),
                    'Reset your password',
                    ['face' => 'calm', 'eyebrow' => 'Account security', 'preheader' => 'Choose a new password. The link works for 60 minutes.',
                     'why' => 'You are getting this because a password reset was asked for on your anee.io account.']
                ),
            ],

            /* ------------------------------------------------------------
             | Workers
             * ---------------------------------------------------------- */

            'worker_invite' => [
                'name' => 'Worker — invitation to set a password',
                'subject' => '{{bossName}} has invited you to {{siteName}}',
                'tags' => '{{workerName}}, {{bossName}}, {{inviteUrl}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{workerName}},</p>'
                    . '<p><strong>{{bossName}}</strong> has invited you to work on their farm in anee.io — the app they plan the season in.</p>'
                    . S::panel(
                        S::label('Once you are in, you can')
                        . '<ul style="margin:6px 0 0 18px;padding:0;">'
                        . '<li style="margin:0 0 5px;">see the days you are on,</li>'
                        . '<li style="margin:0 0 5px;">read what each job is and where,</li>'
                        . '<li style="margin:0;">tick things off as you finish them.</li>'
                        . '</ul>'
                    )
                    . '<p>Set a password to get started. The link is yours alone; please do not pass it on.</p>'
                    . S::button('Set my password', '{{inviteUrl}}')
                    . S::note('If you were not expecting this, you can ignore this email and nothing will happen.'),
                    '{{bossName}} invited you to the farm',
                    ['face' => 'wave', 'eyebrow' => 'You are invited', 'preheader' => 'Set a password and see the days you are on.',
                     'why' => 'You are getting this because a farm on anee.io added you as a worker.']
                ),
            ],

            /* The one a boss sends to a worker who ALREADY has a login.
             * A registration link is no use to them — they registered — and
             * what an owner actually reaches for at that point is "let them
             * set a new password", usually because the worker has forgotten
             * theirs and is standing in a field. The link is the ordinary
             * reset link, so the page it opens is the one this app already
             * has and the token expires the way every other one does. */
            'worker_password_change' => [
                'name' => 'Worker — link to change their password',
                'subject' => 'Change your {{siteName}} password',
                'tags' => '{{workerName}}, {{bossName}}, {{resetUrl}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{workerName}},</p>'
                    . '<p><strong>{{bossName}}</strong> has sent you a link to change your anee.io password. '
                    . 'Use it if you have forgotten the one you had, or if you would rather pick a new one.</p>'
                    . S::button('Change my password', '{{resetUrl}}')
                    . S::panel('The link is yours alone; please do not pass it on. It stops working after a while, and asking for another is no trouble.', 'gold')
                    . S::note('If you did not expect this, you can ignore this email — your password stays as it is.'),
                    'Change your password',
                    ['face' => 'calm', 'eyebrow' => 'From {{bossName}}', 'preheader' => 'A link to pick a new anee.io password.',
                     'why' => 'You are getting this because a farm you work with on anee.io sent it.']
                ),
            ],

            'worker_access_ready' => [
                'name' => 'Worker — existing account given farm access',
                'subject' => '{{bossName}} has given you access on {{siteName}}',
                'tags' => '{{workerName}}, {{bossName}}, {{loginUrl}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{workerName}},</p>'
                    . '<p><strong>{{bossName}}</strong> has given your anee.io account access to their farm. '
                    . 'You do not need a new password — the one you already use will do.</p>'
                    . S::panel('<strong>How to open their farm:</strong> log in, then tap the farm switcher next to your profile picture and choose theirs.')
                    . S::button('Log in to anee.io', '{{loginUrl}}', false),
                    'You are on {{bossName}}’s farm',
                    ['face' => 'thumbsup', 'eyebrow' => 'Farm access', 'preheader' => 'Log in with the password you already have.',
                     'why' => 'You are getting this because a farm on anee.io gave your account access.']
                ),
            ],

            /* ------------------------------------------------------------
             | The work
             * ---------------------------------------------------------- */

            'day_schedule' => [
                'name' => "A day's work, sent by hand",
                'subject' => '{{dateLabel}} — {{scheduleTitle}}',
                'tags' => '{{workerName}}, {{scheduleTitle}}, {{dateLabel}}, {{tasksTable}}, {{sentBy}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{workerName}},</p>'
                    . '<p>Here is what is planned for <strong>{{dateLabel}}</strong> on {{scheduleTitle}}.</p>'
                    . '{{tasksTable}}'
                    . S::note('Sent by {{sentBy}} with anee.io. If anything looks off, check with them before you head out.'),
                    '{{dateLabel}}',
                    ['face' => 'salute', 'eyebrow' => 'The day’s work · {{scheduleTitle}}', 'preheader' => 'What is planned for {{dateLabel}}.',
                     'why' => 'You are getting this because {{sentBy}} sent it to you from anee.io.']
                ),
            ],

            'activity_notice' => [
                'name' => 'One activity, sent by hand',
                'subject' => '{{activityTitle}} — {{dateLabel}}',
                'tags' => '{{workerName}}, {{scheduleTitle}}, {{activityTitle}}, {{dateLabel}}, {{activityBody}}, {{sentBy}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{workerName}},</p>'
                    . '<p>This one is for you on <strong>{{dateLabel}}</strong>, on {{scheduleTitle}}.</p>'
                    . '{{activityBody}}'
                    . S::note('Sent by {{sentBy}} with anee.io. If anything looks off, check with them before you head out.'),
                    '{{activityTitle}}',
                    ['face' => 'idea', 'eyebrow' => 'A job for you · {{scheduleTitle}}', 'preheader' => '{{activityTitle}} on {{dateLabel}}.',
                     'why' => 'You are getting this because {{sentBy}} sent it to you from anee.io.']
                ),
            ],

            /* The morning email. The mother app's builder edits it as blocks,
             * so it ships with the blocks that draw this same body. */
            'daily_digest' => [
                'name' => 'Daily Schedule Digest',
                'subject' => '{{today_date}} — {{schedule_title}}',
                'tags' => '{{recipient_name}}, {{schedule_title}}, {{today_date}}, {{tomorrow_date}}, {{today_count}}, {{tomorrow_count}}, {{app_name}}, {{activities_list}}',
                'body' => S::wrap(
                    self::p('Good morning {{recipient_name}}.')
                    . self::p('Here is what is on for {{today_date}}, and what is coming tomorrow.')
                    . '{{activities_list}}'
                    . self::callout('Before you head out', 'Check the weather on the day in the app — a forecast written last night can be wrong by sunrise.')
                    . S::note('Sent by {{app_name}} because this schedule has the daily email switched on. Turn it off in the schedule’s Settings → Notifications.'),
                    '{{today_date}}',
                    ['face' => 'salute', 'eyebrow' => 'Good morning · {{schedule_title}}', 'preheader' => 'Today and tomorrow on {{schedule_title}}.',
                     'why' => 'You are getting this because a schedule on anee.io has the daily email switched on for you.']
                ),
                'blocks' => [
                    ['kind' => 'text', 'text' => "Good morning {{recipient_name}}.\n\nHere is what is on for {{today_date}}, and what is coming tomorrow."],
                    ['kind' => 'activities'],
                    ['kind' => 'callout', 'title' => 'Before you head out', 'text' => 'Check the weather on the day in the app — a forecast written last night can be wrong by sunrise.'],
                    ['kind' => 'note', 'text' => 'Sent by {{app_name}} because this schedule has the daily email switched on. Turn it off in the schedule’s Settings → Notifications.'],
                ],
            ],

            /* Anee Auto's morning (2026-10-12): the day's work Anee planned,
             * to the owner and to each worker with an email. */
            'auto_daily' => [
                'name' => 'Anee Auto, the morning plan',
                'subject' => '{{today_date}}: your day with Anee Auto · {{season_title}}',
                'tags' => '{{recipient_name}}, {{season_title}}, {{today_date}}, {{today_count}}, {{week_count}}, {{tasks_list}}, {{week_list}}, {{weather_line}}, {{moved_line}}, {{auto_url}}, {{app_name}}',
                'body' => S::wrap(
                    self::p('Magandang umaga, {{recipient_name}}.')
                    . self::p('Here is what Anee planned for {{today_date}}. She checked the weather and who can work before she wrote it.')
                    . '{{weather_line}}'
                    . '{{tasks_list}}'
                    . '{{moved_line}}'
                    . '{{week_list}}'
                    . S::button('Open Anee Auto', '{{auto_url}}', false)
                    . self::callout('Cannot do something today?', 'Tap “Can’t today” on the task and say why. Anee moves it to the best day near it and plans around it.')
                    . S::note('Sent by {{app_name}} for the Anee Auto season {{season_title}}.'),
                    'Your day with Anee',
                    ['face' => 'salute', 'eyebrow' => 'Anee Auto · {{season_title}}', 'preheader' => '{{today_count}} tasks today, planned around the weather.',
                     'why' => 'You are getting this because you are part of an Anee Auto season on anee.io.']
                ),
            ],

            /* Anee Auto asks a quiet farmer back (2026-10-28, the owner: "if user is not active in the anee auto, user
             * should be receiving email asking user reminder (have this email template in the mother app editable)"). */
            'auto_inactive' => [
                'name' => 'Anee Auto, a reminder after a few quiet days',
                'subject' => 'Kumusta ang bukid? {{waiting_count}} tasks are waiting on {{season_title}}',
                'tags' => '{{recipient_name}}, {{season_title}}, {{days_away}}, {{waiting_count}}, {{tasks_list}}, {{auto_url}}, {{app_name}}',
                'body' => S::wrap(
                    self::p('Kumusta, {{recipient_name}}?')
                    . self::p('Anee has not heard from you on {{season_title}} for {{days_away}} days. The season keeps going, and she plans each morning from what you tell her.')
                    . self::p('These are waiting:')
                    . '{{tasks_list}}'
                    . S::button('Open Anee Auto', '{{auto_url}}', false)
                    . self::callout('Two taps is enough', 'Done? Tap Done. Could not do it? Tap Can’t today and say why. Anee moves the work to the best day near it and plans around it.')
                    . S::note('Sent by {{app_name}} because an Anee Auto season of yours has been quiet for a few days.'),
                    'Anee misses you',
                    ['face' => 'wave', 'eyebrow' => 'Anee Auto · {{season_title}}', 'preheader' => '{{waiting_count}} tasks are waiting. Tell Anee what was done.',
                     'why' => 'You are getting this because your Anee Auto season on anee.io has been quiet for a few days.']
                ),
            ],

            /* ------------------------------------------------------------
             | Plans and payments
             * ---------------------------------------------------------- */

            'payment_submitted' => [
                'name' => 'Payment — details received',
                'subject' => 'We received your payment details — Order {{orderNumber}}',
                'tags' => '{{firstName}}, {{orderNumber}}, {{planName}}, {{price}}, {{currency}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Thank you! Your payment details reached us.</p>'
                    . S::facts(['Order' => '{{orderNumber}}', 'Plan' => '{{planName}}', 'Amount' => '{{currency}}{{price}}'])
                    . '<p>Our team checks every payment by hand, usually within a business day. '
                    . 'You will get another email the moment your plan is switched on.</p>'
                    . S::note($contact),
                    'We have your payment details',
                    ['face' => 'thumbsup', 'eyebrow' => 'Payment received', 'preheader' => 'Order {{orderNumber}} is with our team for checking.']
                ),
            ],

            'payment_approved' => [
                'name' => 'Payment — approved, plan active',
                'subject' => 'Your {{siteName}} subscription is now active!',
                'tags' => '{{firstName}}, {{orderNumber}}, {{planName}}, {{price}}, {{currency}}, {{expiresAt}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Great news — your payment is verified and your plan is switched on.</p>'
                    . S::facts(['Plan' => '{{planName}}', 'Order' => '{{orderNumber}}', 'Active until' => '{{expiresAt}}'])
                    . '<p>Everything in your plan is open now. Enjoy the season!</p>'
                    . S::button('Open my farm', '{{loginUrl}}', false)
                    . S::note($contact),
                    'Your {{planName}} plan is active',
                    ['face' => 'cheer', 'eyebrow' => 'You are all set', 'preheader' => 'Your plan is active until {{expiresAt}}.']
                ),
            ],

            'payment_rejected' => [
                'name' => 'Payment — could not be verified',
                'subject' => 'Payment issue on order {{orderNumber}}',
                'tags' => '{{firstName}}, {{orderNumber}}, {{planName}}, {{price}}, {{currency}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>We are sorry — we could not verify your payment for this order.</p>'
                    . S::facts(['Order' => '{{orderNumber}}', 'Plan' => '{{planName}}'], 'alert')
                    . '<p>This happens most often when the reference number or the amount does not match what arrived. '
                    . 'Check your details and send them again, or write to us and we will sort it out together.</p>'
                    . S::button('Review my account', '{{loginUrl}}', false)
                    . S::note($contact),
                    'We could not verify your payment',
                    ['face' => 'concerned', 'eyebrow' => 'Payment issue', 'preheader' => 'Order {{orderNumber}} needs another look.']
                ),
            ],

            /* Orders paid by hand (2026-09-30): GCash, bank or PayPal, with
               the proof sent in the app. payment_approved above still says a
               plan is on; these cover the rest. */
            'order_received' => [
                'name' => 'Order — payment received, being reviewed',
                'subject' => 'We received your payment — Order {{orderNumber}}',
                'tags' => '{{firstName}}, {{orderNumber}}, {{itemName}}, {{price}}, {{currency}}, {{method}}, {{reviewHours}}, {{orderUrl}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Thank you! Your {{method}} payment details reached us, and a person is checking them now.</p>'
                    . S::facts(['Order' => '{{orderNumber}}', 'For' => '{{itemName}}', 'Amount' => '{{currency}}{{price}}', 'Paid by' => '{{method}}'])
                    . '<p>This usually takes less than {{reviewHours}} hours. The moment it is approved, you will get another email and it is switched on by itself.</p>'
                    . S::button('See my order', '{{orderUrl}}', false)
                    . S::note($contact),
                    'We have your payment',
                    ['face' => 'thumbsup', 'eyebrow' => 'Payment received', 'preheader' => 'Order {{orderNumber}} is being reviewed.']
                ),
            ],

            'credits_approved' => [
                'name' => 'Order — credits added',
                'subject' => '{{credits}} AI credits are in your account',
                'tags' => '{{firstName}}, {{orderNumber}}, {{itemName}}, {{credits}}, {{price}}, {{currency}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Your payment is verified and your credits are in. Anee is ready when you are.</p>'
                    . S::facts(['Credits added' => '{{credits}}', 'Order' => '{{orderNumber}}', 'Amount' => '{{currency}}{{price}}'])
                    . '<p>Credits never expire. Ask her anything about your crops, or run an analysis.</p>'
                    . S::button('Ask Anee', '{{loginUrl}}', false)
                    . S::note($contact),
                    'Your credits are in',
                    ['face' => 'cheer', 'eyebrow' => 'Payment approved', 'preheader' => '{{credits}} AI credits are waiting in your account.']
                ),
            ],

            'order_rejected' => [
                'name' => 'Order — payment not approved',
                'subject' => 'We could not verify your payment — Order {{orderNumber}}',
                'tags' => '{{firstName}}, {{orderNumber}}, {{itemName}}, {{price}}, {{currency}}, {{method}}, {{reason}}, {{orderUrl}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>We are sorry — we could not verify the payment for this order, so nothing was switched on.</p>'
                    . S::facts(['Order' => '{{orderNumber}}', 'For' => '{{itemName}}', 'Amount' => '{{currency}}{{price}}', 'Why' => '{{reason}}'], 'alert')
                    . '<p>If you did pay, reply to this email with your receipt and we will sort it out together.</p>'
                    . S::button('See my order', '{{orderUrl}}', false)
                    . S::note($contact),
                    'We could not verify your payment',
                    ['face' => 'concerned', 'eyebrow' => 'Payment issue', 'preheader' => 'Order {{orderNumber}} was not approved.']
                ),
            ],

            'order_revoked' => [
                'name' => 'Order — purchase revoked',
                'subject' => 'Your purchase was revoked — Order {{orderNumber}}',
                'tags' => '{{firstName}}, {{orderNumber}}, {{itemName}}, {{price}}, {{currency}}, {{reason}}, {{orderUrl}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>A closer check found a problem with the payment for this order, so what it switched on has been taken back.</p>'
                    . S::facts(['Order' => '{{orderNumber}}', 'For' => '{{itemName}}', 'Amount' => '{{currency}}{{price}}', 'Why' => '{{reason}}'], 'alert')
                    . '<p>If you believe this is a mistake, reply with your receipt and a person will look at it with you.</p>'
                    . S::note($contact),
                    'Your purchase was revoked',
                    ['face' => 'serious', 'eyebrow' => 'Order revoked', 'preheader' => 'Order {{orderNumber}} was revoked.']
                ),
            ],

            'subscription_expiring' => [
                'name' => 'Plan — ending soon',
                'subject' => 'Your {{siteName}} subscription expires on {{expiresAt}}',
                'tags' => '{{firstName}}, {{planName}}, {{expiresAt}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>A friendly heads-up: your <strong>{{planName}}</strong> plan runs until <strong>{{expiresAt}}</strong>.</p>'
                    . '<p>Renew before then and your schedules, workers and reports carry on without a pause.</p>'
                    . S::button('Renew my plan', '{{loginUrl}}', false)
                    . S::note('Your schedules and records stay safe either way. ' . $contact),
                    'Your plan ends on {{expiresAt}}',
                    ['face' => 'idea', 'eyebrow' => 'A friendly heads-up', 'preheader' => 'Renew before {{expiresAt}} to keep everything running.']
                ),
            ],

            'subscription_expired' => [
                'name' => 'Plan — ended',
                'subject' => 'Your {{siteName}} subscription has expired',
                'tags' => '{{firstName}}, {{planName}}, {{expiresAt}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Your <strong>{{planName}}</strong> plan ended on <strong>{{expiresAt}}</strong>.</p>'
                    . S::panel('<strong>Your schedules and records are safe.</strong> Nothing has been deleted — renew and you pick up exactly where you left off.')
                    . S::button('Renew my plan', '{{loginUrl}}', false)
                    . S::note($contact),
                    'Your plan has ended',
                    ['face' => 'concerned', 'eyebrow' => 'Plan ended', 'preheader' => 'Your records are safe. Renew to pick up where you left off.']
                ),
            ],

            'subscription_suspended' => [
                'name' => 'Plan — suspended',
                'subject' => 'Your {{siteName}} subscription has been suspended',
                'tags' => '{{firstName}}, {{planName}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Your anee.io subscription has been put on hold.</p>'
                    . S::panel('Write to us at <a href="mailto:support@anee.io"><strong>support@anee.io</strong></a> and we will help you restore access. Your schedules and records are safe while it is sorted out.', 'gold')
                    . S::button('Write to support', 'mailto:support@anee.io', false),
                    'Your plan is on hold',
                    ['face' => 'serious', 'eyebrow' => 'Account notice', 'preheader' => 'Write to support and we will help you restore access.']
                ),
            ],

            'subscription_cancelled' => [
                'name' => 'Plan — cancelled',
                'subject' => 'Your {{siteName}} subscription has been cancelled',
                'tags' => '{{firstName}}, {{planName}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Your <strong>{{planName}}</strong> plan has been cancelled.</p>'
                    . '<p>Your account stays open, and you can choose a plan again any time from your account page.</p>'
                    . S::button('Open my account', '{{loginUrl}}', false)
                    . S::note($contact),
                    'Your plan is cancelled',
                    ['face' => 'sad', 'eyebrow' => 'Plan cancelled', 'preheader' => 'Your account stays open. Come back any time.']
                ),
            ],

            'subscription_renewed' => [
                'name' => 'Plan — renewed',
                'subject' => 'Your {{siteName}} subscription has been renewed',
                'tags' => '{{firstName}}, {{orderNumber}}, {{planName}}, {{price}}, {{currency}}, {{expiresAt}}, {{siteName}}, {{loginUrl}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Your plan is renewed. Thank you for staying with us!</p>'
                    . S::facts(['Plan' => '{{planName}}', 'Order' => '{{orderNumber}}', 'Now runs until' => '{{expiresAt}}'])
                    . S::button('Open my farm', '{{loginUrl}}', false)
                    . S::note($contact),
                    'Thank you for staying with us',
                    ['face' => 'heart', 'eyebrow' => 'Plan renewed', 'preheader' => 'Your plan now runs until {{expiresAt}}.']
                ),
            ],

            /* ------------------------------------------------------------
             | Talking to us
             * ---------------------------------------------------------- */

            'contact_received' => [
                'name' => 'Contact form — message received',
                'subject' => 'We received your message — {{siteName}}',
                'tags' => '{{firstName}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Your message reached the anee.io team. A real person reads every one and replies, '
                    . 'usually within a business day.</p>'
                    . S::note('Something urgent? Write to <a href="mailto:support@anee.io">support@anee.io</a>.'),
                    'Thanks for writing to us',
                    ['face' => 'smile', 'eyebrow' => 'Message received', 'preheader' => 'A real person will reply, usually within a business day.',
                     'why' => 'You are getting this because this address was used on the anee.io contact form.']
                ),
            ],

            /* Try and Ask Anee: the answer to a visitor's one free question is
             * behind the button. {{question}} and the farm lines are made safe
             * by the sender. */
            'ask_anee_answer' => [
                'name' => 'Ask Anee — your answer is ready',
                'subject' => 'Anee answered your question 🌾',
                'tags' => '{{firstName}}, {{question}}, {{crop}}, {{farmSize}}, {{location}}, {{answerUrl}}, {{signupUrl}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>Thank you for asking me! I looked at your question together with your farm, and your answer is ready.</p>'
                    . S::label('You asked')
                    . S::panel('<em>“{{question}}”</em>')
                    . S::facts(['Crop' => '{{crop}}', 'Farm size' => '{{farmSize}}', 'Location' => '{{location}}'])
                    . S::button('See my answer', '{{answerUrl}}')
                    . S::panel('<strong style="display:block;margin-bottom:4px;">Want me on your farm every day?</strong>'
                        . 'anee.io plans your whole season day by day, shows the growth stage and the weather for every lot, '
                        . 'and lets you ask me anytime, even with a photo of a sick plant. No contract, and you can stop anytime.', 'gold')
                    . S::button('Start with anee.io', '{{signupUrl}}', false),
                    'Your answer is ready',
                    ['face' => 'happy', 'eyebrow' => 'Try and Ask Anee', 'preheader' => 'Tap the button to read the answer Anee wrote for your farm.',
                     'why' => 'You are getting this because this address was entered on anee.io to receive an answer from Anee.']
                ),
            ],

            /* An answer from the admin's support desk. {{replyBody}} is the
             * answer itself, already made safe by the sender. */
            'support_reply' => [
                'name' => 'Support — a reply to a ticket',
                'subject' => '[{{ticketNumber}}] Re: {{ticketSubject}}',
                'tags' => '{{firstName}}, {{ticketNumber}}, {{ticketSubject}}, {{replyBody}}, {{adminName}}, {{ticketUrl}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Hi {{firstName}},</p>'
                    . '<p>{{adminName}} from the anee.io team answered your ticket “{{ticketSubject}}”:</p>'
                    . S::panel('{{replyBody}}')
                    . S::button('Open the ticket', '{{ticketUrl}}', false)
                    . S::note('To answer, open the ticket and reply there — it reaches the whole team, and the thread stays in one place.'),
                    'We replied to your ticket',
                    ['face' => 'smile', 'eyebrow' => 'Support · {{ticketNumber}}', 'preheader' => '{{adminName}} answered “{{ticketSubject}}”.']
                ),
            ],

            /* ------------------------------------------------------------
             | For the team
             * ---------------------------------------------------------- */

            /* Someone new signed up (2026-12-01, the owner: "send me an email notification ... when someone new
             * registers to the app"). App\Support\SignupAlert sends it once per new account, from the email form
             * or Google, to the address on the settings shelf (alerts.signupTo). Every tag is filled and made safe
             * by the sender. Switch the template off and the notes stop. */
            'team_new_signup' => [
                'name' => 'Team — someone new signed up',
                'subject' => 'New sign up: {{memberName}}, with {{signupWay}}',
                'tags' => '{{memberName}}, {{memberEmail}}, {{memberPhone}}, {{occupation}}, {{aboutThem}}, {{heardFrom}}, {{signupWay}}, {{confirmState}}, {{planPicked}}, '
                    . '{{guidePage}}, {{cameFrom}}, {{firstPage}}, {{beforeSignup}}, {{device}}, {{signedAt}}, {{todayCount}}, {{monthCount}}, '
                    . '{{membersCount}}, {{clientUrl}}, {{siteName}}',
                'body' => S::wrap(
                    '<p>Someone new just signed up for anee.io with {{signupWay}}.</p>'
                    . S::facts(['Name' => '{{memberName}}', 'Email' => '{{memberEmail}}', 'Mobile' => '{{memberPhone}}',
                        'Who they are' => '{{occupation}}', 'About them' => '{{aboutThem}}', 'Email confirmed' => '{{confirmState}}', 'Plan picked' => '{{planPicked}}',
                        'Signed up' => '{{signedAt}}'])
                    . S::label('How they found us')
                    . S::facts(['They said' => '{{heardFrom}}', 'Came from' => '{{cameFrom}}', 'First page' => '{{firstPage}}', 'Wanted to read' => '{{guidePage}}',
                        'Before signing up' => '{{beforeSignup}}', 'Device' => '{{device}}'])
                    . S::stats(['Today' => '{{todayCount}}', 'This month' => '{{monthCount}}', 'Members' => '{{membersCount}}'])
                    . S::button('Open their client sheet', '{{clientUrl}}', false)
                    . S::note('Today and This month count every sign up; Members counts confirmed accounts only. '
                        . 'An email sign up that is still waiting gets up to three reminders to pay, then up to three to type its code.'),
                    'Someone new signed up',
                    ['face' => 'cheer', 'eyebrow' => 'New sign up', 'preheader' => '{{memberName}} signed up with {{signupWay}}, {{signedAt}}.',
                     'why' => 'You are getting this because this address gets the anee.io team alerts. '
                        . 'To stop them, switch this template off in the mother app: Mail Settings, Templates.']
                ),
            ],
        ];
    }

    /* The daily digest's pieces are drawn exactly as the mother app's block
     * renderer draws them, so the body and its blocks stay one thing. */

    private static function p(string $text): string
    {
        return '<p style="margin:0 0 16px;">' . $text . '</p>';
    }

    private static function callout(string $title, string $text): string
    {
        return S::panel('<strong style="display:block;margin-bottom:3px;">' . $title . '</strong>' . $text, 'gold');
    }
}
