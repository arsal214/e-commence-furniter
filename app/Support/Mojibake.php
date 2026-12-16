<?php

namespace App\Support;

/** Repairs text that was UTF-8, read as Windows-1252 and saved again: "â€“" for "–", "Ã©" for "é". */
class Mojibake
{
    public static function fix(?string $text): ?string
    {
        if ($text === null || ! preg_match('/[ÃÂâ][\x{0080}-\x{00BF}\x{20AC}\x{201A}-\x{2122}\x{0152}\x{0153}\x{0160}\x{0161}\x{0178}\x{017D}\x{017E}\x{0192}\x{02C6}\x{02DC}]/u', $text)) {
            return $text;
        }
        $bytes = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');

        // Characters Windows-1252 cannot hold turn into "?"; if that happened this text was not mojibake.
        return mb_check_encoding($bytes, 'UTF-8') && substr_count($bytes, '?') === substr_count($text, '?') ? $bytes : $text;
    }
}
