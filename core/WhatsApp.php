<?php
declare(strict_types=1);

namespace Lite;

/** wa.me links with a ready message. Free, needs no account: the organiser presses Send in their own WhatsApp. */
final class WhatsApp
{
    /** Link to one person ($phone) or to the chat picker (null). */
    public static function link(?string $phone, string $text): string
    {
        return 'https://wa.me/' . ($phone ? preg_replace('/\D/', '', $phone) : '') . '?text=' . rawurlencode($text);
    }
}
