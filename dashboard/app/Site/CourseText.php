<?php

namespace App\Site;

use Illuminate\Support\Str;

/* The two descriptions of a course: a short one for the top of its page, and all of it for under the video */
class CourseText
{
    /* Two lines on a computer, four or five on a phone */
    public const SHORT = 160;

    /* What was typed as short, or the first sentences of the description, or as many words as there is room for */
    public static function short(?string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
        if (mb_strlen($text) <= self::SHORT) {
            return $text;
        }
        $start = mb_substr($text, 0, self::SHORT);
        if (preg_match('/^.{50,}[.?!।](?=\s)/us', $start.' ', $sentences) && mb_strlen($sentences[0]) < self::SHORT) {
            return $sentences[0];
        }

        return Str::limit($text, self::SHORT - 1, '…', true);
    }

    /* The description in pieces, because the website shows text and not HTML: [{ kind: title, item or text, text }] */
    public static function pieces(?string $html): array
    {
        $marked = preg_replace(
            ['~<(script|style)\b.*?</\1>~is', '~<h[1-6]\b[^>]*>~i', '~<li\b[^>]*>~i', '~<(br|/?(p|div|ul|ol|li|h[1-6]|blockquote|tr|table|hr))\b[^>]*>~i'],
            ['', "\n\x02", "\n\x01", "\n"],
            // The lines of the HTML itself are no new lines, the ones of a typed text are
            preg_match('~<\w+[^>]*>~', (string) $html) ? preg_replace('/\s+/u', ' ', (string) $html) : (string) $html
        );
        $pieces = [];
        $kind = null; // <li><p>…</p></li>: the mark is on a line of its own
        foreach (explode("\n", html_entity_decode(strip_tags($marked), ENT_QUOTES | ENT_HTML5)) as $line) {
            $kind = match (true) {
                str_contains($line, "\x02") => 'title',
                str_contains($line, "\x01") => 'item',
                default => $kind,
            };
            $text = trim(preg_replace('/[\s\x{00A0}\x01\x02]+/u', ' ', $line));
            if ($text === '') {
                continue;
            }
            $isPoint = $kind === null && preg_match('/^[•●▪✓✔*-]\s+(.+)$/u', $text, $point);
            $pieces[] = ['kind' => $isPoint ? 'item' : $kind ?? 'text', 'text' => $isPoint ? $point[1] : $text];
            $kind = null;
        }

        return $pieces;
    }
}
