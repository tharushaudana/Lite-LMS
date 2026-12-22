<?php
declare(strict_types=1);

namespace Lite;

/**
 * Allow-list cleaner for text written by organisers (announcements, summaries, pages). Everything is parsed and rebuilt:
 * unknown tags keep only their text, unknown attributes are dropped. Clean when saving AND treat other sources as raw.
 */
final class Html
{
    private const TAGS = ['p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'ul' => [], 'ol' => [],
        'li' => [], 'h3' => [], 'h4' => [], 'blockquote' => [], 'code' => [], 'pre' => [], 'hr' => [], 'small' => [], 'a' => ['href'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => [], 'td' => []];
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'head', 'title', 'form', 'select', 'textarea'];

    public static function clean(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        // "5V < 12V" or "x<y" is text, not a tag.
        $known = implode('|', [...array_keys(self::TAGS), ...self::DROP, 'h[1-6]', 'html', 'body', 'div', 'span', 'font', 'center', 'section', 'article', 'header', 'footer', 'main', 'nav', 'aside', 'figure',
            'figcaption', 'img', 'picture', 'source', 'video', 'audio', 'button', 'input', 'label', 'option', 'fieldset', 'legend', 'link', 'meta', 'base', 'tfoot', 'caption', 'colgroup', 'col', 'dl', 'dt', 'dd',
            'sub', 'sup', 'del', 'ins', 'mark', 'abbr', 'cite', 'q', 'details', 'summary', 'canvas', 'applet', 'frame', 'frameset', 'marquee', 'time', 'address', 'xml', 'xmp', 'plaintext', 'noembed', 'noframes', 'slot', 'dialog']);
        $html = (string)preg_replace('#<(?!/?(?:' . $known . ')(?:[\s>/]|$)|!--)#i', '&lt;', $html);
        $doc = new \DOMDocument();
        $old = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="lite-root">' . $html . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        $body = $doc->getElementsByTagName('body')->item(0);
        return $body ? trim(self::children($body, 0)) : '';
    }

    /**
     * Text as typed in an editor field to simple HTML. Blank line = paragraph, "- " or "1. " = list, "### " = heading,
     * **bold**, [text](https://...), plain addresses become links.
     */
    public static function fromText(string $text): string
    {
        $out = '';
        foreach (preg_split('/(?:\r\n|\n|\r){2,}/', trim($text)) ?: [] as $block) {
            $lines = preg_split('/\r\n|\n|\r/', $block) ?: [];
            if (preg_match('/^(#{3,4})\s+(.+)$/su', $block, $m) && count($lines) === 1) {
                $t = 'h' . strlen($m[1]);
                $out .= "<$t>" . self::inline($m[2]) . "</$t>";
                continue;
            }
            foreach (['ul' => '/^\s*[-*•]\s+/u', 'ol' => '/^\s*\d{1,3}[.)]\s+/'] as $list => $rx) {
                if ($block !== '' && !array_filter($lines, static fn($l) => !preg_match($rx, $l))) {
                    $out .= "<$list>" . implode('', array_map(static fn($l) => '<li>' . self::inline((string)preg_replace($rx, '', $l)) . '</li>', $lines)) . "</$list>";
                    continue 2;
                }
            }
            $out .= $block === '' ? '' : '<p>' . implode('<br>', array_map(self::inline(...), $lines)) . '</p>';
        }
        return $out;
    }

    private static function inline(string $l): string
    {
        // Links first, kept aside so that the other rules cannot touch them.
        $keep = [];
        $l = (string)preg_replace_callback('#\[([^\[\]\n]+)\]\((https?://[^\s()<>"]+|mailto:[^\s()<>"]+)\)|https?://[^\s<>"]*[^\s<>".,;:!?)*]#', static function (array $m) use (&$keep): string {
            $keep[] = '<a href="' . e($m[2] ?? $m[0]) . '">' . e(($m[1] ?? '') !== '' ? $m[1] : $m[0]) . '</a>';
            return "\x01" . (count($keep) - 1) . "\x02";
        }, str_replace(["\x01", "\x02"], '', trim($l)));
        $l = (string)preg_replace(['/\*\*(.+?)\*\*/u', '/`([^`]+)`/'], ['<strong>$1</strong>', '<code>$1</code>'], e($l));
        return (string)preg_replace_callback("/\x01(\d+)\x02/", static fn($m) => $keep[(int)$m[1]], $l);
    }

    /** Input from an editor field: HTML when it looks like HTML, else plain text. Always safe to print. */
    public static function input(string $s): string
    {
        return self::clean(preg_match('/<(p|br|ul|ol|h3|h4|a|strong|b|em|table|blockquote|pre)[\s>\/]/i', $s) ? $s : self::fromText($s));
    }

    /** For the editor: typed text when it gives the same HTML again (small print may become normal size), else the HTML. */
    public static function edit(?string $html): string
    {
        $html = (string)$html;
        $s = (string)preg_replace('#</?small>#', '', $html);
        $s = (string)preg_replace_callback('#<ol>(.*?)</ol>#s', static function (array $m): string {
            $n = 0;
            return "\n\n" . preg_replace_callback('#\s*<li>\s*(.*?)\s*</li>\s*#s', static function (array $l) use (&$n): string {
                return "\n" . ++$n . '. ' . $l[1];
            }, $m[1]) . "\n\n";
        }, $s);
        $s = (string)preg_replace(['#\s*<li>\s*(.*?)\s*</li>\s*#s', '#<br>\s*#', '#\s*</?(?:ul|p)>\s*#', '#\s*<h3>\s*(.*?)\s*</h3>\s*#s', '#\s*<h4>\s*(.*?)\s*</h4>\s*#s',
            '#<a href="([^"]+)"[^>]*>\1</a>#', '#<a href="([^"]+)"[^>]*>([^<>\[\]]+)</a>#', '#<(strong|b)>([^<*]+)</\1>#', '#<code>([^<`]+)</code>#'],
            ["\n- $1", "\n", "\n\n", "\n\n### $1\n\n", "\n\n#### $1\n\n", '$1', '[$2]($1)', '**$2**', '`$1`'], $s);
        $s = trim((string)preg_replace('/\n{3,}/', "\n\n", html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $norm = static fn(string $h): string => (string)preg_replace(['#</?small>#', '#(</?)b>#', '/\s+/u', '# ?(</?(?:p|ul|ol|li|h3|h4|br)>) ?#'], ['', '$1strong>', ' ', '$1'], $h);
        return $norm(self::input($s)) === $norm(self::clean($html)) ? $s : $html;
    }

    public static function toText(string $html): string
    {
        $html = (string)preg_replace(['#<li>#i', '#<br\s*/?>|</(p|li|h3|h4|tr)>#i'], ['- ', "\n"], $html);
        return trim((string)preg_replace('/\n{3,}/', "\n\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function children(\DOMNode $n, int $depth): string
    {
        $out = '';
        foreach ($n->childNodes as $c) {
            if ($c instanceof \DOMText) {
                $out .= htmlspecialchars($c->data, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($c instanceof \DOMElement && $depth >= 40) {
                $out .= htmlspecialchars($c->textContent, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($c instanceof \DOMElement) {
                $tag = strtolower($c->tagName);
                if (in_array($tag, self::DROP, true)) {
                    continue;
                }
                if (!isset(self::TAGS[$tag])) {
                    $tag = ['h1' => 'h3', 'h2' => 'h3', 'h5' => 'h4', 'h6' => 'h4'][$tag] ?? null;
                    if ($tag === null) {
                        $out .= self::children($c, $depth + 1);
                        continue;
                    }
                }
                $attr = '';
                if ($tag === 'a') {
                    $href = safe_url($c->getAttribute('href'));
                    $attr = ' href="' . e($href) . '"' . (preg_match('#^https?:#i', $href) ? ' target="_blank" rel="noopener noreferrer"' : '');
                }
                $out .= in_array($tag, ['br', 'hr'], true) ? "<$tag>" : "<$tag$attr>" . self::children($c, $depth + 1) . "</$tag>";
            }
        }
        return $out;
    }
}
