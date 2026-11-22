<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * Markdown to safe HTML for public pages. Raw HTML stays stripped; post-processing only adds attributes and
 * wrappers built here: heading ids (for the table of contents), scrollable tables, and captioned figures.
 */
class ContentRenderer
{
    /** Ids already used by the public layout; headings never take them. */
    private const RESERVED_IDS = ['main', 'site-menu', 'content-title', 'hero-title', 'contact-form', 'media-viewer', 'search-results'];

    public static function render(?string $text): string
    {
        return self::document($text)['html'];
    }

    /** @return array{html: string, toc: list<array{id: string, text: string}>, minutes: int} */
    public static function document(?string $text): array
    {
        $html = Str::markdown($text ?? '', ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        if (trim($html) === '') {
            return ['html' => '', 'toc' => [], 'minutes' => 0];
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"?><div data-gv-root>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        $root = $xpath->query('//div[@data-gv-root]')->item(0);
        if (! $root instanceof DOMElement) {
            return ['html' => $html, 'toc' => [], 'minutes' => self::minutes($html)];
        }

        $toc = [];
        $used = array_fill_keys(self::RESERVED_IDS, true);
        foreach ($xpath->query('.//h2|.//h3', $root) as $heading) {
            $base = Str::slug($heading->textContent) ?: 'section';
            $id = $base;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = $base.'-'.$n;
            }
            $used[$id] = true;
            $heading->setAttribute('id', $id);
            if ($heading->nodeName === 'h2') {
                $toc[] = ['id' => $id, 'text' => trim(preg_replace('/\s+/u', ' ', $heading->textContent))];
            }
        }

        foreach (iterator_to_array($xpath->query('.//table', $root)) as $table) {
            $wrapper = $dom->createElement('div');
            $wrapper->setAttribute('class', 'table-scroll');
            $wrapper->setAttribute('role', 'region');
            $wrapper->setAttribute('tabindex', '0');
            $wrapper->setAttribute('aria-label', __('site.table'));
            $table->parentNode->replaceChild($wrapper, $table);
            $wrapper->appendChild($table);
        }

        foreach (iterator_to_array($xpath->query('.//img', $root)) as $image) {
            $image->setAttribute('loading', 'lazy');
            $image->setAttribute('decoding', 'async');
            $paragraph = $image->parentNode;
            // A paragraph holding only an image becomes a figure; the Markdown title becomes its caption.
            if ($paragraph instanceof DOMElement && $paragraph->nodeName === 'p' && $paragraph->childElementCount === 1 && trim($paragraph->textContent) === '') {
                $figure = $dom->createElement('figure');
                $paragraph->parentNode->replaceChild($figure, $paragraph);
                $figure->appendChild($image);
                if (($title = trim($image->getAttribute('title'))) !== '') {
                    $image->removeAttribute('title');
                    $caption = $dom->createElement('figcaption');
                    $caption->appendChild($dom->createTextNode($title));
                    $figure->appendChild($caption);
                }
            }
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return ['html' => $out, 'toc' => $toc, 'minutes' => self::minutes($root->textContent)];
    }

    /** Reading time at 200 words per minute, at least one minute for any text. */
    public static function minutes(string $text): int
    {
        $words = count(preg_split('/\s+/u', trim(strip_tags($text)), -1, PREG_SPLIT_NO_EMPTY));

        return $words === 0 ? 0 : max(1, (int) ceil($words / 200));
    }
}
