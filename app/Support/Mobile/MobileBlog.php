<?php

namespace App\Support\Mobile;

use App\Models\AsCommunityBlogComment;
use App\Models\AsCommunityBlogPost;
use App\Models\CommunityReaction;
use App\Support\CommunityAvatar;
use App\Support\CommunityText;
use App\Support\MediaStore;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Http\JsonResponse;

/**
 * The Technician's Blog for the phone app: its cards, and an article cut into blocks the app draws itself. The cutting
 * follows what the reading page's own script does to the same words (parts, questions that open, a story's source card,
 * the sources at the foot), so both read alike.
 *
 * Words travel as **strong**, [a name](https://its.place) and \x02slanted\x02.
 */
final class MobileBlog
{
    private static function send(array $data, array $more = []): JsonResponse
    {
        return response()->json(['success' => true, 'at' => now()->toIso8601String(), 'data' => $data] + $more);
    }

    public static function card(AsCommunityBlogPost $p): array
    {
        return [
            'id' => (int) $p->id,
            'title' => (string) $p->title,
            'excerpt' => \Illuminate\Support\Str::limit((string) $p->excerpt, 220),
            'category' => (string) $p->category,
            'hue' => $p->category ? crc32(mb_strtolower((string) $p->category)) % 6 : 0,
            'fresh' => (bool) ($p->publishedAt && $p->publishedAt->gt(now()->subDays(3))),
            'day' => $p->publishedAt?->format('Y-m-d') ?? '',
            'minutes' => $p->readMinutes(),
            'comments' => (int) ($p->comments_count ?? 0),
            'covers' => array_map(fn ($c) => $c['url'], $p->covers()),
        ];
    }

    /** The list, a dozen at a time. */
    public static function index($posts, $cats, int $all): JsonResponse
    {
        $first = $posts->first();

        return self::send([
            'rows' => collect($posts->items())->map(fn ($p) => self::card($p))->values()->all(),
            'cats' => collect($cats)->values()->all(),
            'all' => $all,
            'total' => $posts->total(),
            'next' => $posts->hasMorePages() ? $posts->currentPage() + 1 : null,
            'latest' => (string) $first?->publishedAt?->diffForHumans(),
        ]);
    }

    public static function show(AsCommunityBlogPost $post, $comments, int $minutes, ?string $publicUrl, $next): JsonResponse
    {
        return self::send(self::card($post) + [
            'dek' => (string) $post->excerpt,
            'cover' => (string) $post->coverUrl(),
            'reads' => (int) $post->viewCount,
            'share' => $publicUrl ?: route('community.blog.show', ['id' => $post->id]),
            'open' => (bool) $publicUrl,
            'blocks' => self::blocks($post->body),
            'next' => $next->map(fn ($p) => self::card($p))->values()->all(),
            'talk' => $comments->map(fn ($c) => self::comment($c))->values()->all(),
            'mayTalk' => \App\Support\WorkerContext::canUseCommunity(),
        ]);
    }

    public static function said(AsCommunityBlogComment $c): JsonResponse
    {
        return self::send(self::comment($c), ['message' => 'Comment posted.']);
    }

    private static function comment(AsCommunityBlogComment $c): array
    {
        $u = $c->author;
        $top = $u && ! $u->is_assistant ? \App\Support\CommunityRank::podiumFor((int) $u->id) : null;
        $counts = $c->reactionSummary['counts'] ?? [];

        return [
            'id' => (int) $c->id,
            'name' => $u?->full_name ?: 'Member',
            // To hide a member by, and to know one's own.
            'who' => (int) $u?->id,
            'own' => $u && (int) $u->id === (int) auth()->id(),
            'initials' => (string) ($u?->initials ?? '?'),
            'hue' => (int) substr(CommunityAvatar::hue($u?->full_name ?: '?'), 4),
            'photo' => $u?->is_assistant ? \App\Models\AiSetting::current()?->faceUrl() : ($u?->avatarPath ? MediaStore::url($u->avatarPath) : null),
            'top' => $top ? ['key' => (string) $top['key'], 'place' => (int) $top['place'], 'name' => (string) $top['name']] : null,
            'when' => (string) $c->created_at?->diffForHumans(),
            'text' => filled($c->body) ? self::words(self::body(CommunityText::render($c->body)), true) : '',
            'image' => $c->imagePath ? MediaStore::url($c->imagePath) : null,
            'marks' => collect(CommunityReaction::REACTION_META)->map(fn ($m, $k) => ['key' => $k, 'emoji' => $m['emoji'], 'label' => $m['label'], 'n' => (int) ($counts[$k] ?? 0)])->values()->all(),
            'mine' => $c->reactionSummary['mine'] ?? null,
        ];
    }

    private static function body(string $html): DOMElement
    {
        $d = new \DOMDocument();
        $was = libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($was);

        return $d->getElementsByTagName('body')->item(0);
    }

    /** @return list<array> */
    public static function blocks(?string $raw): array
    {
        $html = CommunityText::articleHtml($raw);

        return $html === '' ? [] : self::ended(self::flow(self::body($html)));
    }

    private static function has(DOMNode $n, string $class): bool
    {
        return $n instanceof DOMElement && in_array($class, preg_split('/\s+/', $n->getAttribute('class')) ?: [], true);
    }

    /** @return list<DOMElement> */
    private static function kids(DOMNode $n): array
    {
        return array_values(array_filter(iterator_to_array($n->childNodes), fn ($c) => $c instanceof DOMElement));
    }

    /** The words inside, with their strong parts, links and slants. */
    private static function words(DOMNode $n, bool $lines = false): string
    {
        $out = self::said2($n, $lines, false);
        $out = str_replace(['****', "\x02\x02"], '', $out);

        return trim(preg_replace(["/[ \t]*\n[ \t]*/", "/[ \t]{2,}/"], ["\n", ' '], $out));
    }

    private static function said2(DOMNode $n, bool $lines, bool $strong): string
    {
        $out = '';
        foreach ($n->childNodes as $c) {
            if ($c instanceof DOMText) {
                $out .= $lines ? $c->nodeValue : preg_replace('/\s+/u', ' ', $c->nodeValue);
                continue;
            }
            if (! $c instanceof DOMElement || in_array($c->tagName, ['ul', 'ol', 'table', 'svg'], true)) {
                continue;
            }
            $bold = in_array($c->tagName, ['b', 'strong'], true);
            $in = self::said2($c, $lines, $strong || $bold);
            $out .= match (true) {
                $c->tagName === 'br' => $lines ? '' : "\n",
                trim($in) === '' => $in,
                $bold && ! $strong => preg_replace('/^(\s*)(.*?)(\s*)$/su', '$1**$2**$3', $in),
                in_array($c->tagName, ['i', 'em'], true) => "\x02" . $in . "\x02",
                $c->tagName === 'a' => '[' . str_replace(['[', ']', '**'], ['(', ')', ''], trim($in)) . '](' . str_replace([' ', ')'], ['%20', '%29'], $c->getAttribute('href')) . ')',
                default => $in,
            };
        }

        return $out;
    }

    /** What stands in a stretch of the article, block after block. */
    private static function flow(DOMNode $in): array
    {
        $out = [];
        $loose = '';
        $drop = function () use (&$loose, &$out) {
            if (trim($loose) !== '') {
                $out[] = ['type' => 'text', 'text' => trim($loose)];
            }
            $loose = '';
        };
        foreach ($in->childNodes as $n) {
            if ($n instanceof DOMText) {
                $loose .= preg_replace('/\s+/u', ' ', $n->nodeValue);
                continue;
            }
            if (! $n instanceof DOMElement) {
                continue;
            }
            if (in_array($n->tagName, ['b', 'strong', 'i', 'em', 'u', 's', 'span', 'br'], true) || ($n->tagName === 'a' && ! self::has($n, 'a-btn') && ! self::has($n, 'a-outlet'))) {
                $w = $n->ownerDocument->createElement('p');
                $w->appendChild($n->cloneNode(true));
                $loose .= self::said2($w, false, false);
                continue;
            }
            $drop();
            array_push($out, ...self::block($n));
        }
        $drop();

        return $out;
    }

    private static function block(DOMElement $n): array
    {
        $links = fn (string $class) => array_values(array_filter(iterator_to_array($n->getElementsByTagName('a')), fn ($a) => self::has($a, $class)));
        $go = fn (DOMElement $a) => ['label' => trim($a->textContent), 'url' => $a->getAttribute('href'), 'out' => self::has($a, 'a-out')];
        $pic = fn (DOMElement $i) => ['src' => $i->getAttribute('src'), 'alt' => $i->getAttribute('alt')];
        switch ($n->tagName) {
            case 'h2': case 'h3': case 'h4':
                $t = trim($n->textContent);

                return $t === '' ? [] : [['type' => $n->tagName, 'text' => $t]];
            case 'hr':
                return [['type' => 'hr']];
            case 'a':
                return [['type' => 'btn'] + $go($n)];
            case 'img':
                return [['type' => 'pics', 'pics' => [$pic($n)]]];
            case 'iframe':
                return [['type' => 'film', 'url' => $n->getAttribute('src')]];
            case 'blockquote':
                $cite = $n->getElementsByTagName('cite')->item(0);
                $by = $cite ? trim($cite->textContent) : '';
                $cite?->parentNode->removeChild($cite);

                return [['type' => 'quote', 'text' => implode("\n", array_column(self::flow($n), 'text')), 'cite' => $by]];
            case 'ul': case 'ol':
                $items = [];
                foreach (self::kids($n) as $li) {
                    if ($li->tagName !== 'li') {
                        continue;
                    }
                    $sub = [];
                    foreach (self::kids($li) as $k) {
                        if (in_array($k->tagName, ['ul', 'ol'], true)) {
                            array_push($sub, ...self::block($k));
                        }
                    }
                    $items[] = ['text' => self::words($li), 'sub' => $sub];
                }
                $own = $n->tagName === 'ol' && $items && collect($items)->every(fn ($i) => preg_match('/^\s*\W*\d+[.)]\s/', $i['text']));

                return $items ? [['type' => $n->tagName, 'items' => $items, 'own' => $own]] : [];
            case 'table':
                return self::table($n);
            case 'p':
                $btn = $links('a-btn');
                $kids = self::kids($n);
                if ($btn && $kids && in_array($kids[0]->tagName, ['b', 'strong'], true) && self::has($btn[0], 'a-out') && $btn[0]->parentNode->isSameNode($n)) {
                    return [['type' => 'src', 'text' => trim($kids[0]->textContent)] + $go($btn[0])];
                }
                if ($btn) {
                    foreach ($btn as $b) {
                        $b->parentNode->removeChild($b);
                    }
                    $t = self::words($n);

                    return array_merge($t === '' ? [] : [['type' => 'text', 'text' => $t]], array_map(fn ($b) => ['type' => 'btn'] + $go($b), $btn));
                }
                $img = iterator_to_array($n->getElementsByTagName('img'));
                $t = self::words($n);
                $label = count($kids) === 1 && in_array($kids[0]->tagName, ['b', 'strong'], true) && trim($n->textContent) === trim($kids[0]->textContent);

                return array_merge($t === '' ? [] : [['type' => $label ? 'label' : 'text', 'text' => $label ? trim($n->textContent) : $t]], $img ? [['type' => 'pics', 'pics' => array_map($pic, $img)]] : []);
            case 'div':
                if (self::has($n, 'a-cap')) {
                    return [['type' => 'cap', 'text' => self::words($n)]];
                }
                if (self::has($n, 'a-note')) {
                    $title = '';
                    $kids = self::kids($n);
                    if ($kids && in_array($kids[0]->tagName, ['b', 'strong'], true) && trim((string) $n->firstChild?->textContent) !== '' && ($n->firstChild->isSameNode($kids[0]) || trim($n->firstChild->nodeValue ?? '') === '')) {
                        $title = trim($kids[0]->textContent);
                        $n->removeChild($kids[0]);
                    }
                    $both = [];
                    foreach (self::kids($n) as $k) {
                        foreach (['en', 'tl'] as $lang) {
                            if (self::has($k, 'lt-' . $lang)) {
                                $both[$lang] = self::flow($k);
                            }
                        }
                    }

                    return [['type' => 'note', 'warn' => self::has($n, 'is-warn'), 'title' => $title] + (count($both) === 2 ? ['blocks' => $both['en'], 'tl' => $both['tl']] : ['blocks' => self::flow($n)])];
                }
                if (self::has($n, 'a-gallery') || self::has($n, 'a-fig')) {
                    $cap = array_values(array_filter(iterator_to_array($n->getElementsByTagName('div')), fn ($d) => self::has($d, 'a-cap')));
                    $img = array_map($pic, iterator_to_array($n->getElementsByTagName('img')));

                    return $img ? [['type' => self::has($n, 'a-gallery') ? 'gallery' : 'pics', 'pics' => $img, 'text' => $cap ? self::words($cap[0]) : '']] : [];
                }
                if (self::has($n, 'a-outlets')) {
                    return [['type' => 'outlets', 'pics' => array_map(fn ($a) => $go($a) + ['src' => (string) $a->getElementsByTagName('img')->item(0)?->getAttribute('src')], $links('a-outlet'))]];
                }

                return self::flow($n);
            default:
                return self::flow($n);
        }
    }

    private static function table(DOMElement $n): array
    {
        $heads = [];
        $rows = [];
        foreach ($n->getElementsByTagName('tr') as $tr) {
            $cells = array_map(fn ($c) => self::words($c), self::kids($tr));
            if ($tr->parentNode instanceof DOMElement && $tr->parentNode->tagName === 'thead') {
                $heads = $cells;
            } else {
                $rows[] = $cells;
            }
        }

        return $rows ? [['type' => 'table', 'heads' => $heads, 'rows' => $rows]] : [];
    }

    /** What the reading page's script does once the words are drawn: dividers, sources, questions that open. */
    private static function ended(array $b): array
    {
        $out = [];
        $faq = false;
        for ($i = 0, $n = count($b); $i < $n; $i++) {
            $x = $b[$i];
            $next = $b[$i + 1]['type'] ?? '';
            if ($x['type'] === 'hr' && in_array($next, ['', 'h2', 'hr'], true)) {
                continue;
            }
            if ($x['type'] === 'h2') {
                $faq = (bool) preg_match('/question|faq|tanong/i', $x['text']);
            }
            if ($x['type'] === 'label' && in_array($next, ['ul', 'ol'], true) && preg_match('/^(sources?|mga pinagkunan|pinagkunan|references?)$/i', $x['text'])) {
                $out[] = ['type' => 'sources', 'title' => $x['text'], 'items' => $b[++$i]['items'], 'own' => $next === 'ul'];
                continue;
            }
            if ($x['type'] === 'h4' && $faq) {
                $in = [];
                while (isset($b[$i + 1]) && ! in_array($b[$i + 1]['type'], ['h2', 'h3', 'h4', 'hr', 'note', 'label'], true)) {
                    $in[] = $b[++$i];
                }
                $out[] = ['type' => 'qa', 'title' => $x['text'], 'blocks' => $in];
                continue;
            }
            $out[] = $x;
        }

        return $out;
    }
}
