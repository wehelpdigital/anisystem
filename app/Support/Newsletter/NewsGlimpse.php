<?php

namespace App\Support\Newsletter;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * "LATEST IN AGRICULTURE" AT THE BOTTOM OF EVERY FUNNEL EMAIL (2026-12-03,
 * the owner: "the farm news is no longer sent as an email ... a division of
 * email on the bottom should provide a dynamic glimpse of the latest news in
 * agriculture and a link to that in the blog page of the site, inside the
 * app, so if they are not logged in, they will be asked to login first").
 *
 * The news roundups keep writing their pages (NewsRoundup); each funnel email
 * shows the newest one at the moment it goes: its picture, its title, its
 * first stories, and one button into the app's Tech Blog article
 * (/app/community/blog/{id}), which asks a visitor to log in first and opens
 * the article after (LoginController, the nl.return the click left).
 */
final class NewsGlimpse
{
    /** How many story titles the card lists. */
    private const STORIES = 3;

    /**
     * The newest roundup, ready to draw, or null when there is none.
     *
     * @return array{pageId: int, title: string, date: string, excerpt: string, picture: string, pictureAlt: string, stories: list<array{title: string, source: string}>, url: string, inApp: bool}|null
     */
    public static function latest(): ?array
    {
        if (! Schema::hasTable('as_site_pages')) {
            return null;
        }
        $page = DB::table('as_site_pages')->where('kind', 'roundup')->where('status', 'published')->where('deleteStatus', 1)
            ->orderByDesc('id')->first(['id', 'title', 'slug', 'section', 'excerpt', 'heroImage', 'blocks', 'created_at']);
        if (! $page) {
            return null;
        }

        return Cache::remember('nl:glimpse:' . $page->id, 3600, function () use ($page) {
            $hero = json_decode((string) $page->heroImage, true) ?: [];
            $stories = [];
            foreach ((array) (json_decode((string) $page->blocks, true) ?: []) as $b) {
                if (($b['type'] ?? '') === 'heading' && (int) ($b['level'] ?? 0) === 3 && trim((string) ($b['text'] ?? '')) !== '') {
                    $stories[] = ['title' => trim((string) $b['text']), 'source' => ''];
                    if (count($stories) >= self::STORIES) {
                        break;
                    }
                }
            }
            // The article in the app (the Tech Blog keeps one per blog page, TechBlog::sync); the app's
            // blog list when this page has none yet.
            $post = Schema::hasTable('as_community_blog_posts')
                ? DB::table('as_community_blog_posts')->where('sitePageId', $page->id)->where('deleteStatus', 1)->value('id') : null;
            $base = rtrim((string) config('app.url'), '/');
            if ($base === '' || str_contains($base, 'localhost') || str_contains($base, '.test')) {
                $base = 'https://anee.io';
            }
            $pic = (string) ($hero['src'] ?? '');

            return [
                'pageId' => (int) $page->id,
                'title' => (string) $page->title,
                'date' => \Carbon\Carbon::parse((string) $page->created_at, 'Asia/Manila')->format('M j, Y'),
                'excerpt' => self::clip(strip_tags((string) $page->excerpt), 190),
                'picture' => self::pictureWorks($pic) ? $pic : '',
                'pictureAlt' => (string) ($hero['alt'] ?? ''),
                'stories' => $stories,
                'url' => $base . ($post ? '/app/community/blog/' . $post : '/app/community/blog'),
                'inApp' => (bool) $post,
            ];
        });
    }

    /**
     * The card, as table rows that sit between the email's card and its footer (Renderer::html's
     * "after" rows). Colors come from the email's own theme, and the dark mode classes are the ones
     * the email already carries, so it reads as part of the same email.
     */
    public static function rows(array $theme, ?array $news = null): string
    {
        $news ??= self::latest();
        if (! $news) {
            return '';
        }
        $t = $theme;
        $font = Theme::fontStack($t);
        $r = (int) $t['radius'];
        $url = e($news['url']);
        $pic = $news['picture'] === '' ? '' :
            '<tr><td style="padding:0 0 16px;"><a href="' . $url . '" target="_blank"><img src="' . e($news['picture']) . '" width="536" alt="' . e($news['pictureAlt']) . '" style="display:block;width:100%;max-width:536px;height:auto;border-radius:' . max(6, $r - 6) . 'px;"></a></td></tr>';
        $list = '';
        foreach ($news['stories'] as $i => $s) {
            $list .= '<tr><td valign="top" width="26" style="padding:0 0 9px;font-family:' . $font . ';font-size:15px;line-height:1.45;font-weight:800;color:' . $t['accent'] . ';">' . ($i + 1) . '</td>'
                . '<td valign="top" style="padding:0 0 9px;font-family:' . $font . ';font-size:15px;line-height:1.45;"><a href="' . $url . '" target="_blank" class="nl-ink" style="color:' . $t['text'] . ';text-decoration:none;font-weight:700;">' . e($s['title']) . '</a></td></tr>';
        }
        $list = $list === '' ? '' : '<tr><td style="padding:2px 0 8px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $list . '</table></td></tr>';
        $btnR = (int) ($t['buttonRadius'] ?? 999);
        // The house button (yellow, dark words): the email's dark mode keeps a .nl-btn's words in buttonText.
        $btn = '<table role="presentation" class="nl-btn" cellpadding="0" cellspacing="0" border="0"><tr><td bgcolor="' . $t['accent'] . '" style="background:' . $t['accent'] . ';border-radius:' . $btnR . 'px;">'
            . '<a href="' . $url . '" target="_blank" style="display:inline-block;padding:12px 22px;font-family:' . $font . ';font-size:15px;line-height:1.2;font-weight:800;color:' . $t['buttonText'] . ';text-decoration:none;border-radius:' . $btnR . 'px;">Basahin sa anee.io app &rarr;</a></td></tr></table>';

        return '<tr><td height="16" style="height:16px;line-height:16px;font-size:0;">&nbsp;</td></tr>'
            . '<tr><td class="nl-card nl-body nl-pad" bgcolor="' . $t['card'] . '" style="background:' . $t['card'] . ';border-radius:' . $r . 'px;padding:24px 32px 26px;border:1px solid ' . $t['line'] . ';">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
            . '<tr><td style="padding:0 0 4px;font-family:' . $font . ';font-size:12px;line-height:1.4;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:' . $t['link'] . ';">&#127806; Latest in Agriculture &middot; ' . e($news['date']) . '</td></tr>'
            . '<tr><td style="padding:0 0 14px;font-family:' . $font . ';font-size:20px;line-height:1.3;font-weight:800;" class="nl-ink"><a href="' . $url . '" target="_blank" class="nl-ink" style="color:' . $t['text'] . ';text-decoration:none;">' . e($news['title']) . '</a></td></tr>'
            . $pic . $list
            . '<tr><td style="padding:6px 0 0;">' . $btn . '</td></tr>'
            . '<tr><td class="nl-muted" style="padding:12px 0 0;font-family:' . $font . ';font-size:12.5px;line-height:1.5;color:' . $t['muted'] . ';">Bubukas ito sa loob ng anee.io app. Kung hindi ka pa naka-login, mag-login muna (o pumili ng plan at gumawa ng account) para mabasa.</td></tr>'
            . '</table></td></tr>';
    }

    /** A newsroom picture shows only when it really answers (a broken box is worse than none), asked once a day. */
    private static function pictureWorks(string $src): bool
    {
        if (! preg_match('~^https://~i', $src) || str_contains($src, 'fbcdn')) {
            return false;
        }

        return (bool) Cache::remember('nl:pic:' . md5($src), 86400, function () use ($src) {
            try {
                $res = Http::timeout(5)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; anee.io mail)'])->get($src);

                return $res->successful() && str_starts_with(strtolower((string) $res->header('Content-Type')), 'image/') ? 1 : 0;
            } catch (\Throwable $e) {
                return 0;
            }
        });
    }

    private static function clip(string $s, int $max): string
    {
        $s = trim(preg_replace('~\s+~', ' ', $s) ?? '');

        return mb_strlen($s) <= $max ? $s : rtrim(mb_substr($s, 0, mb_strrpos(mb_substr($s, 0, $max), ' ') ?: $max), " ,.;:") . '...';
    }
}
