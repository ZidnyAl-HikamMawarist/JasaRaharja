<?php

namespace App\Support;

class SpreadsheetSanitizer
{
    public static function cell(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $str = (string) $value;

        if ($str === '-') {
            return '-';
        }

        $trimmed = ltrim($str, "\0");
        if ($trimmed !== '' && preg_match('/^[=+\-@\t\r]/', $trimmed) === 1) {
            return "'".$str;
        }

        return $str;
    }
}
