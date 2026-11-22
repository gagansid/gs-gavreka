<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/** Marks a search term inside plain text. The text is escaped first, so only the <mark> wrapper is HTML. */
final class Highlight
{
    public static function html(?string $text, ?string $term): HtmlString
    {
        $text = (string) $text;
        $term = trim((string) $term);
        if (mb_strlen($term) < 2 || $text === '') {
            return new HtmlString(e($text));
        }
        $pattern = '/'.preg_quote($term, '/').'/iu';
        if (! preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            return new HtmlString(e($text));
        }
        $html = '';
        $offset = 0;
        foreach ($matches[0] as [$match, $position]) {
            $html .= e(substr($text, $offset, $position - $offset)).'<mark>'.e($match).'</mark>';
            $offset = $position + strlen($match);
        }

        return new HtmlString($html.e(substr($text, $offset)));
    }
}
