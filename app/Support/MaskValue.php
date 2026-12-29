<?php

namespace App\Support;

class MaskValue
{
    /**
     * Mask a string identifier so only the trailing four characters remain visible.
     */
    public static function last4(?string $value): string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return '';
        }

        $len = mb_strlen($trimmed, 'UTF-8');
        if ($len <= 4) {
            return str_repeat('•', $len);
        }

        $maskLen = min(10, max(4, $len - 4));

        return str_repeat('•', $maskLen) . mb_substr($trimmed, -4, null, 'UTF-8');
    }
}
