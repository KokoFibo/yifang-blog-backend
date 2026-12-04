<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Penyaring HTML isi artikel (hasil editor visual / paste dari Word) sebelum disimpan.
 * Hanya tag, atribut, dan gaya yang diizinkan yang lolos. Skrip, event handler, iframe, dll dibuang.
 * Padanan src/lib/admin/sanitize.ts aplikasi lama (sanitize-html).
 */
final class HtmlSanitizer
{
    private const TAGS = [
        'p', 'br', 'h2', 'h3', 'h4', 'strong', 'em', 'u', 's', 'mark', 'span', 'a',
        'ul', 'ol', 'li', 'blockquote', 'hr', 'img', 'sub', 'sup', 'code', 'pre',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col',
    ];

    /** Tag yang dibuang beserta isinya. Tag lain yang tidak dikenal hanya dibuka bungkusnya. */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'textarea', 'option', 'iframe', 'object', 'embed', 'noscript', 'template',
        'svg', 'math', 'head', 'title', 'xml', 'select', 'button', 'form', 'input', 'link', 'meta',
    ];

    private const VOID = ['br', 'hr', 'img', 'col'];

    private const RENAME = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's'];

    private const ATTRS = [
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'class', 'loading', 'decoding', 'srcset', 'sizes'],
        'span' => ['style'],
        'mark' => ['style', 'data-color'],
        'p' => ['style'],
        'h2' => ['style', 'id'],
        'h3' => ['style', 'id'],
        'h4' => ['style', 'id'],
        'li' => ['style'],
        'blockquote' => ['style'],
        'ol' => ['start'],
        'th' => ['colspan', 'rowspan', 'style', 'colwidth'],
        'td' => ['colspan', 'rowspan', 'style', 'colwidth'],
        'col' => ['style', 'span'],
    ];

    private const COLOR_PATTERNS = [
        '/^#[0-9a-f]{3,8}$/i',
        '/^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*[\d.]+\s*)?\)$/i',
        '/^[a-z]{3,20}$/i',
    ];

    public static function clean(string $dirty): string
    {
        if (trim($dirty) === '') {
            return '';
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div>'.$dirty.'</div></body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementsByTagName('div')->item(0);
        if (! $root) {
            return '';
        }

        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= self::walk($child);
        }

        // paragraf kosong -> buang; nbsp -> spasi biasa; satu blok per baris
        $html = preg_replace('~<p>(?:\s|&nbsp;|\x{00A0}|<br\s*/?>)*</p>~iu', '', $html) ?? $html;
        $html = str_replace("\u{00A0}", ' ', $html);
        $html = preg_replace('~(</(?:p|h[2-4]|ul|ol|table|blockquote|li|tr|thead|tbody)>|<hr\s*/?>)~i', "$1\n", $html) ?? $html;
        $html = preg_replace('/\n{2,}/', "\n", $html) ?? $html;

        return trim($html);
    }

    private static function walk(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            return htmlspecialchars($node->nodeValue ?? '', ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        if (! $node instanceof DOMElement) {
            return ''; // komentar, instruksi pemrosesan, dll.
        }

        $tag = strtolower($node->nodeName);

        if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
            return '';
        }

        $tag = self::RENAME[$tag] ?? $tag;
        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= self::walk($child);
        }

        if (! in_array($tag, self::TAGS, true)) {
            return $inner; // buka bungkus, isi tetap dipertahankan
        }

        $attrs = self::attributes($tag, $node);

        // gambar tanpa sumber yang sah tidak ada gunanya
        if ($tag === 'img' && ! str_contains($attrs, ' src="')) {
            return '';
        }

        $open = '<'.$tag.$attrs.'>';

        if (in_array($tag, self::VOID, true)) {
            return $open;
        }

        return $open.$inner.'</'.$tag.'>';
    }

    private static function attributes(string $tag, DOMElement $el): string
    {
        $allowed = self::ATTRS[$tag] ?? [];
        $out = [];

        foreach ($allowed as $name) {
            if (! $el->hasAttribute($name)) {
                continue;
            }
            $value = trim($el->getAttribute($name));
            $clean = self::attributeValue($tag, $name, $value);
            if ($clean !== null && $clean !== '') {
                $out[$name] = $clean;
            }
        }

        if ($tag === 'a') {
            $href = $out['href'] ?? '';
            if (preg_match('~^https?://~i', $href)) {
                $out['target'] = '_blank';
                $out['rel'] = 'noopener noreferrer';
            } else {
                unset($out['target'], $out['rel']);
            }
        }

        if ($tag === 'img') {
            $out += ['loading' => 'lazy', 'decoding' => 'async'];
        }

        $html = '';
        foreach ($out as $name => $value) {
            $html .= ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
        }

        return $html;
    }

    private static function attributeValue(string $tag, string $name, string $value): ?string
    {
        switch ($name) {
            case 'href':
                return self::safeUrl($value, ['http', 'https', 'mailto', 'tel']);
            case 'src':
                return self::safeUrl($value, ['http', 'https']);
            case 'srcset':
                return self::safeSrcset($value);
            case 'sizes':
                return preg_match('/^[0-9a-z\s,()%:.\-<>=]+$/i', $value) ? $value : null;
            case 'style':
                return self::cleanStyle($value, $tag === 'col');
            case 'class':
                $keep = array_values(array_intersect(preg_split('/\s+/', $value) ?: [], ['img-left', 'img-center', 'img-right']));

                return $keep ? implode(' ', $keep) : null;
            case 'loading':
                return in_array($value, ['lazy', 'eager'], true) ? $value : null;
            case 'decoding':
                return in_array($value, ['async', 'sync', 'auto'], true) ? $value : null;
            case 'width':
            case 'height':
            case 'colspan':
            case 'rowspan':
            case 'start':
            case 'span':
                return preg_match('/^\d{1,5}$/', $value) ? $value : null;
            case 'colwidth':
                return preg_match('/^\d{1,5}(,\d{1,5})*$/', $value) ? $value : null;
            case 'id':
                return preg_match('/^[A-Za-z0-9_\-:.]{1,100}$/', $value) ? $value : null;
            case 'data-color':
                return self::validColor($value) ? $value : null;
            case 'target':
                return in_array($value, ['_blank', '_self'], true) ? $value : null;
            case 'rel':
                return preg_match('/^[a-z\s]+$/i', $value) ? $value : null;
            default: // alt, title
                return mb_substr($value, 0, 500);
        }
    }

    /** URL relatif atau dengan skema yang diizinkan. */
    private static function safeUrl(string $url, array $schemes): ?string
    {
        if ($url === '' || preg_match('/[\x00-\x20]/', $url)) {
            return null;
        }
        if (str_starts_with($url, '//')) {
            return null; // protocol-relative tidak diizinkan
        }
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $m)) {
            return in_array(strtolower($m[1]), $schemes, true) ? $url : null;
        }

        return $url; // relatif (/halaman, #bagian, gambar.webp)
    }

    private static function safeSrcset(string $value): ?string
    {
        $parts = preg_split('/,\s+/', $value) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $bits = preg_split('/\s+/', trim($part)) ?: [];
            if (count($bits) < 1 || self::safeUrl($bits[0], ['http', 'https']) === null) {
                return null;
            }
            if (isset($bits[1]) && ! preg_match('/^\d+(\.\d+)?[wx]$/', $bits[1])) {
                return null;
            }
            $out[] = implode(' ', array_slice($bits, 0, 2));
        }

        return $out ? implode(', ', $out) : null;
    }

    private static function validColor(string $value): bool
    {
        foreach (self::COLOR_PATTERNS as $pattern) {
            if (preg_match($pattern, $value)) {
                return true;
            }
        }

        return false;
    }

    private static function cleanStyle(string $style, bool $isCol): ?string
    {
        $out = [];
        foreach (explode(';', $style) as $decl) {
            $pos = strpos($decl, ':');
            if ($pos === false) {
                continue;
            }
            $prop = strtolower(trim(substr($decl, 0, $pos)));
            $val = trim(substr($decl, $pos + 1));

            if (($prop === 'color' || $prop === 'background-color') && self::validColor($val)) {
                $out[] = "{$prop}: {$val}";
            } elseif ($prop === 'text-align' && preg_match('/^(left|right|center|justify)$/i', $val)) {
                $out[] = 'text-align: '.strtolower($val);
            } elseif ($isCol && $prop === 'width' && preg_match('/^\d{1,4}(px|%)$/', $val)) {
                $out[] = "width: {$val}";
            }
        }

        return $out ? implode('; ', $out) : null;
    }
}
