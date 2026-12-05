<?php

namespace App\Services;

use App\Support\VideoEmbed;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * Markdown to safe HTML for public pages. Raw HTML stays stripped; post-processing only adds attributes and
 * wrappers built here: heading ids (for the table of contents), scrollable tables, captioned figures, and video
 * cards for paragraphs that hold nothing but a whitelisted YouTube/Vimeo link (privacy facade, no embed on load).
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
        $html = Str::markdown($text ?? '', [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 25,
            'max_delimiters_per_line' => 50,
        ]);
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

        foreach (iterator_to_array($xpath->query('.//p[count(*)=1 and a]', $root)) as $paragraph) {
            $link = $paragraph->getElementsByTagName('a')->item(0);
            $video = trim($paragraph->textContent) === trim($link->textContent) ? VideoEmbed::parse($link->getAttribute('href')) : null;
            if ($video) {
                $paragraph->parentNode->replaceChild(self::videoCard($dom, $video), $paragraph);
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

    /** @param  array{provider: string, id: string, embed: string, watch: string}  $video */
    private static function videoCard(DOMDocument $dom, array $video): DOMElement
    {
        $provider = $video['provider'] === 'vimeo' ? 'Vimeo' : 'YouTube';
        $label = __('site.video').' '.$provider;
        $element = function (string $name, array $attributes = [], ?string $text = null) use ($dom): DOMElement {
            $node = $dom->createElement($name);
            foreach ($attributes as $key => $value) {
                $node->setAttribute($key, $value);
            }
            if ($text !== null) {
                $node->appendChild($dom->createTextNode($text));
            }

            return $node;
        };
        $figure = $element('figure', ['class' => 'video-card']);
        $link = $element('a', ['class' => 'video-card-link', 'href' => $video['watch'], 'data-media-trigger' => '', 'data-media-type' => 'video',
            'data-media-src' => $video['embed'], 'data-media-provider' => $video['provider'], 'data-media-title' => $label, 'data-media-group' => 'content',
            'aria-haspopup' => 'dialog', 'aria-label' => __('site.play_video').': '.$label]);
        $link->appendChild($element('img', ['class' => 'video-card-mark', 'src' => asset('brand/mark-white.svg'), 'alt' => '', 'width' => '32', 'height' => '32']));
        $link->appendChild($element('span', ['class' => 'video-card-provider'], $provider));
        $play = $element('span', ['class' => 'btn btn-inverse video-card-play']);
        $icon = $element('svg', ['class' => 'site-icon', 'viewBox' => '0 0 24 24', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => '1.5', 'stroke-linejoin' => 'round', 'aria-hidden' => 'true', 'focusable' => 'false']);
        $icon->appendChild($element('path', ['d' => 'M8 5.5v13l11-6.5-11-6.5Z']));
        $play->appendChild($icon);
        $play->appendChild($element('span', [], __('site.play_video')));
        $link->appendChild($play);
        $figure->appendChild($link);

        return $figure;
    }

    /** Reading time at 200 words per minute, at least one minute for any text. */
    public static function minutes(string $text): int
    {
        $words = count(preg_split('/\s+/u', trim(strip_tags($text)), -1, PREG_SPLIT_NO_EMPTY));

        return $words === 0 ? 0 : max(1, (int) ceil($words / 200));
    }
}
