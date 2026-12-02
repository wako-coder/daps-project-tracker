<?php

namespace App\Reports;

use Illuminate\Support\Str;

/** Download names are made from project codes, which users choose: keep only what is safe in a file name. */
final class FileName
{
    public static function part(?string $text): string
    {
        return Str::limit(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii((string) $text)), '-'), 40, '') ?: 'report';
    }
}
