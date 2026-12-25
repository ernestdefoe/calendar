<?php

/*
 * This file is part of ernestdefoe/calendar.
 *
 * Calendar & Events for Flarum 2.
 */

namespace ErnestDefoe\Calendar\Follow;

/** Text from another site, as plain text: no markup, no control characters. */
class Text
{
    /** On one line, such as a title. */
    public static function line(string $text, int $length): string
    {
        return self::cut(trim((string) preg_replace('/\s+/u', ' ', self::plain($text))), $length);
    }

    public static function block(string $text, int $length): string
    {
        return self::cut(trim((string) preg_replace(['/[^\S\n]+/u', '/ ?\n ?/', '/\n{3,}/'], [' ', "\n", "\n\n"], self::plain($text))), $length);
    }

    private static function plain(string $text): string
    {
        // Some sites write their line breaks as "\n" twice over, and one stays.
        $text = str_replace(["\r\n", "\r", '\n'], "\n", mb_strcut($text, 0, 20000));

        // Google's and Outlook's descriptions can be HTML; "5 < 7" is not.
        if (preg_match('~</?[a-z!][^<>]*>~i', $text)) {
            $text = (string) preg_replace(['~<(script|style)\b.*?(</\1\s*>|$)~is', '~<(br|/p|/div|/li|/tr|/h[1-6])\b[^<>]*>~i'], ['', "\n"], $text);
            $text = strip_tags($text);
        }
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Control characters, and the ones that turn the text after them around.
        return (string) preg_replace('/[^\P{Cc}\n\t]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text);
    }

    private static function cut(string $text, int $length): string
    {
        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1)).'…' : $text;
    }
}
