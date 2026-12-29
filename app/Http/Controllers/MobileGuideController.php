<?php

namespace App\Http\Controllers;

use App\Models\AsSitePage;
use App\Support\ContentGate;
use App\Support\CropVarieties;
use App\Support\FieldCatalogue;
use App\Support\GovSource;
use App\Support\PictureRights;
use App\Support\SitePages;

/**
 * The site's guides as the phone app reads them: the blocks of one page, drawn by the app itself, so a link inside a
 * guide opens the next guide in the app and never a browser. What the plan holds back on the site is held back here:
 * its words never leave the server, only the card that says what opens them.
 */
class MobileGuideController extends Controller
{
    public function show(string $section, string $slug)
    {
        if ($to = SitePages::movedTo($section, $slug)) {
            [$section, $slug] = explode('/', trim((string) parse_url($to, PHP_URL_PATH), '/'), 2) + [1 => $slug];
        }
        // A crop's own list of varieties, and a pest, disease or weed with no page of its own, live in the field helpers.
        if ($section === 'crop-varieties' && ($crop = CropVarieties::cropBySlug($slug))) {
            return $this->door('varieties', $crop['key']);
        }
        $page = SitePages::find($section, $slug);
        if (! $page) {
            $e = match ($section) {
                'pests', 'diseases' => FieldCatalogue::problem($section, $slug),
                'weeds' => FieldCatalogue::weed($slug),
                default => null,
            };

            return $e ? $this->door($section, $e['crops'][0] ?? null) : response()->json(['success' => false, 'message' => 'This page is not here any more.'], 404);
        }

        $news = ($page->kind ?? null) === 'roundup';
        $blocks = is_array($page->blocks) ? $page->blocks : [];
        $blocks = $news ? $blocks : GovSource::pageBlocks($blocks);
        // A sign up box asks a visitor in: whoever reads here is in already.
        $blocks = array_filter($blocks, fn ($b) => is_array($b) && ($b['type'] ?? '') !== 'cta');
        $lock = null;
        if (ContentGate::solutionLocked($page->section) && ($runs = ContentGate::solutionRuns($blocks)) !== null) {
            $lock = $this->lock($page);
            $blocks = [];
            foreach ($runs as $r) {
                $blocks = array_merge($blocks, $r['locked'] ? [['type' => 'locked']] : array_values($r['blocks']));
            }
        }
        $hero = is_array($page->heroImage) ? $page->heroImage : [];
        $tl = $page->lang === 'tl';
        $twin = SitePages::twin($page);
        $day = ($news && $page->publishedAt ? $page->publishedAt : ($page->updated_at ?? now()))->copy()->timezone('Asia/Manila');

        return response()->json(['success' => true, 'message' => 'ok', 'data' => ['page' => [
            'section' => $page->section, 'slug' => $page->slug, 'label' => SitePages::SECTIONS[$page->section]['label'] ?? 'Guides', 'lang' => $tl ? 'tl' : 'en', 'news' => $news,
            'category' => (string) $page->category, 'title' => $page->title, 'excerpt' => (string) $page->excerpt, 'minutes' => SitePages::readMinutes($page), 'day' => $day->toDateString(),
            'hero' => ($src = SitePages::img($hero['src'] ?? null)) ? ['src' => $src, 'alt' => $hero['alt'] ?? $page->title, 'credit' => (string) PictureRights::credit($hero['src'], $hero['credit'] ?? null)] : null,
            'blocks' => array_map([$this, 'block'], array_values($blocks)), 'lock' => $lock,
            'twin' => $twin ? ['url' => parse_url($twin['url'], PHP_URL_PATH), 'lang' => $twin['lang'], 'title' => $twin['title']] : null,
            'related' => SitePages::related($page, 4)->map(fn ($p) => ['url' => parse_url(SitePages::pageUrl($p), PHP_URL_PATH), 'title' => $p->title, 'category' => (string) $p->category, 'pic' => $this->small($p)])->values(),
        ]]]);
    }

    /** A picture's whole address, and the tables as lists of words whatever they were typed as. */
    private function block(array $b): array
    {
        if (($b['type'] ?? '') === 'image') {
            $b['src'] = SitePages::img($b['src'] ?? ($b['url'] ?? null)) ?? '';
        }
        if (($b['type'] ?? '') === 'table') {
            $b['rows'] = array_map(fn ($r) => array_map(fn ($c) => (string) (is_scalar($c) ? $c : ''), array_values($r)), array_values(array_filter((array) ($b['rows'] ?? []), 'is_array')));
        }

        return $b;
    }

    private function door(string $tool, ?string $crop)
    {
        return response()->json(['success' => true, 'message' => 'ok', 'data' => ['door' => '/app/field-helpers/' . $tool . ($crop ? '?crop=' . urlencode($crop) : '')]]);
    }

    /** The small copy of a page's picture, when it has one. */
    private function small(AsSitePage $p): ?string
    {
        $h = is_array($p->heroImage) ? $p->heroImage : [];
        $src = (string) ($h['src'] ?? '');
        $small = $h['thumb'] ?? preg_replace('#\.(jpe?g|png|webp)$#i', '-480.webp', $src);

        return SitePages::img(preg_match('#^https?://#i', $src) || ! is_file(public_path(ltrim((string) $small, '/'))) ? $src : $small);
    }

    /** What stands where the solution is, for a plan that does not open it (public/site/partials/content-solution). */
    private function lock(AsSitePage $page): array
    {
        $tl = $page->lang === 'tl';
        $subject = ContentGate::subject($page);
        [$mod, $tool] = ContentGate::MODULES[$page->section] ?? ['field helpers', 'pests'];
        $plan = \App\Support\Tier::planName(ContentGate::PLUS_PLAN);
        [$title, $lead] = $tl
            ? ['Nasa ' . $plan . ' ang solusyon', 'Mag-upgrade para mabasa kung paano ito pigilan at kung ano ang gagamitin, at para magamit ang ' . $mod . ' sa loob ng anee.io.']
            : match ($page->section) {
                'pests' => [($subject ? 'How to stop ' . $subject : 'How to stop each pest') . ' comes with ' . $plan,
                    'Upgrade to read how to control it, when it pays to spray and the active ingredients that work. You also get the Pest Finder: pick your crop and the damage you see, and it shows you what to spray.'],
                'diseases' => [($subject ? 'How to stop ' . $subject : 'How to stop each disease') . ' comes with ' . $plan,
                    'Upgrade to read how to control it, what to do before any spray and the active ingredients that work. You also get the Disease Finder: pick your crop and the signs you see, and it shows you what to spray and when.'],
                'weeds' => [($subject ? 'How to control ' . $subject : 'How to control each weed') . ' comes with ' . $plan,
                    'Upgrade to read what to do and what to spray at every age of your crop. You also get the Weed Control Helper: pick your crop and its age, and it shows you the active ingredients that work.'],
                default => ['What to apply comes with ' . $plan,
                    'Upgrade to read what to apply for each deficiency and the fertilizers sold here that supply it. You also get the Nutrient Deficiency Finder: from the leaves you see to the missing nutrient and the fix.'],
            };

        return ['title' => $title, 'lead' => $lead, 'go' => $tl ? 'Mag-upgrade sa ' . $plan : 'Upgrade to ' . $plan, 'open' => ($tl ? 'Buksan ang ' : 'Open the ') . $mod, 'door' => '/app/field-helpers/' . $tool,
            'more' => $tl ? 'Kasama ito sa ' . $plan . ', pati ang ' . $mod . '.' : ($page->section === 'nutrient-deficiencies' ? 'What to apply' : 'This part') . ' comes with ' . $plan . ', and so does the ' . $mod . '.'];
    }
}
