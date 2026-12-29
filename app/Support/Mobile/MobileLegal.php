<?php

namespace App\Support\Mobile;

use App\Models\AsLegalPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/** A legal page (Privacy, Terms, EULA...) taken apart for the phone app: its blocks in order, each with its own words. */
final class MobileLegal
{
    /** @param array<int,array{id:string,num:?string,text:string}> $toc */
    public static function page(AsLegalPage $page, string $html, array $toc, Collection $pages): JsonResponse
    {
        return response()->json(['success' => true, 'at' => now()->toIso8601String(), 'data' => [
            'slug' => (string) $page->slug, 'title' => (string) $page->title, 'updated' => (string) $page->updated_at?->format('F j, Y'),
            'pages' => $pages->map(fn ($p) => ['key' => (string) $p->slug, 'name' => (string) (AsLegalPage::SHORT[$p->slug] ?? $p->title)])->values()->all(),
            'blocks' => self::blocks($html, collect($toc)->keyBy('id')->all()),
        ]]);
    }

    /** @return array<int,array<string,mixed>> */
    private static function blocks(string $html, array $toc): array
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $root = $doc->getElementById('root');
        $out = [];
        foreach ($root ? iterator_to_array($root->childNodes) : [] as $n) {
            $words = self::inner($n);
            $kind = $n instanceof \DOMElement ? strtolower($n->tagName) : 'p';
            if (trim(strip_tags($words)) === '') {
                continue;
            }
            $out[] = match ($kind) {
                'h2' => ['kind' => 'head', 'id' => $n->getAttribute('id'), 'num' => (string) ($toc[$n->getAttribute('id')]['num'] ?? ''), 'text' => trim(html_entity_decode(strip_tags($words), ENT_QUOTES | ENT_HTML5, 'UTF-8'))],
                'h3' => ['kind' => 'sub', 'text' => trim(html_entity_decode(strip_tags($words), ENT_QUOTES | ENT_HTML5, 'UTF-8'))],
                'ul', 'ol' => ['kind' => $kind === 'ul' ? 'dots' : 'count', 'items' => self::items($n)],
                'blockquote' => ['kind' => 'quote', 'text' => trim($words)],
                default => ['kind' => 'words', 'text' => trim($words)],
            };
        }

        return $out;
    }

    private static function items(\DOMNode $list): array
    {
        $out = [];
        foreach ($list->childNodes as $li) {
            if ($li instanceof \DOMElement && strtolower($li->tagName) === 'li') {
                $out[] = trim(self::inner($li));
            }
        }

        return $out;
    }

    private static function inner(\DOMNode $n): string
    {
        if (! $n instanceof \DOMElement) {
            return e((string) $n->textContent);
        }
        $s = '';
        foreach ($n->childNodes as $c) {
            $s .= $n->ownerDocument->saveHTML($c);
        }

        return $s;
    }
}
