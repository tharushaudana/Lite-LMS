<?php
declare(strict_types=1);

namespace Lite;

/** Mobile numbers as +<country><national>. Country rules come from config "phone". */
final class Phone
{
    /** "077 123 4567", "+94 77 123 4567" or "0094771234567" to "+94771234567"; null when it is not a mobile number. */
    public static function normalise(string $raw): ?string
    {
        $d = (string)preg_replace('/[\s\-().]/u', '', $raw);
        $cc = (string)App::cfg('phone.country', '');
        $national = (string)App::cfg('phone.national', '');
        if ($cc !== '' && $national !== '' && preg_match('/^(?:\+' . $cc . '|00' . $cc . '|' . $cc . '|0)?(' . $national . ')$/D', $d, $m)) {
            return '+' . $cc . $m[1];
        }
        // Another country: only in full international form.
        return App::cfg('phone.international', false) && preg_match('/^\+[1-9]\d{7,14}$/D', $d) ? $d : null;
    }

    /** The form people type at home: 0771234567. */
    public static function local(?string $p): string
    {
        $cc = '+' . App::cfg('phone.country', '');
        return $p !== null && $cc !== '+' && str_starts_with($p, $cc) ? '0' . substr($p, strlen($cc)) : (string)$p;
    }
}
