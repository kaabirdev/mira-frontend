<?php

namespace App\Support;

/**
 * Build a lightweight table of contents from CMS documentation HTML.
 *
 * Sections are detected from either:
 *  - <section id="..." data-doc-section> ... <h2>Title</h2>
 *  - <h2 id="...">Title</h2>
 *
 * The result feeds the docs sidebar, mobile contents menu and filter.
 */
class DocsOutline
{
    /**
     * @return array<int, array{id: string, title: string}>
     */
    public static function sections(?string $html): array
    {
        if (! is_string($html) || trim($html) === '') {
            return [];
        }

        $sections = [];
        $seen = [];

        if (preg_match_all('/<section\b[^>]*>/i', $html, $tags, PREG_OFFSET_CAPTURE) !== false) {
            foreach ($tags[0] as [$tag, $offset]) {
                if (stripos($tag, 'data-doc-section') === false) {
                    continue;
                }

                if (! preg_match('/\bid=["\']([^"\']+)["\']/', $tag, $idMatch)) {
                    continue;
                }

                $segment = substr($html, $offset, 4000);

                if (! preg_match('/<h2\b[^>]*>(.*?)<\/h2>/is', $segment, $heading)) {
                    continue;
                }

                $id = $idMatch[1];
                $title = self::clean($heading[1]);

                if ($title === '' || isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;
                $sections[] = ['id' => $id, 'title' => $title];
            }
        }

        if ($sections !== []) {
            return $sections;
        }

        // Fallback for content edited without section wrappers.
        if (preg_match_all('/<h2\b([^>]*)>(.*?)<\/h2>/is', $html, $headings, PREG_SET_ORDER) !== false) {
            foreach ($headings as $heading) {
                if (! preg_match('/\bid=["\']([^"\']+)["\']/', $heading[1], $idMatch)) {
                    continue;
                }

                $id = $idMatch[1];
                $title = self::clean($heading[2]);

                if ($title === '' || isset($seen[$id])) {
                    continue;
                }

                $seen[$id] = true;
                $sections[] = ['id' => $id, 'title' => $title];
            }
        }

        return $sections;
    }

    protected static function clean(string $html): string
    {
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
