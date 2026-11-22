<?php

namespace App\Services;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /** @var array<int, string> */
    private const DANGEROUS_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet',
        'form', 'input', 'button', 'textarea', 'select', 'svg',
        'math', 'link', 'meta', 'base', 'template',
    ];

    /** @var array<int, string> */
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del',
        'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'h5', 'blockquote',
        'a', 'hr', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
        'img', 'span', 'div', 'pre', 'code', 'figure', 'figcaption',
    ];

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);

        $doc = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="__sanitizer_root__">'.$html.'</div></body></html>';
        $doc->loadHTML($wrapped, LIBXML_NOERROR | LIBXML_NOWARNING);

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('__sanitizer_root__');
        if (! $root instanceof DOMElement) {
            return '';
        }

        self::sanitizeChildren($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMComment) {
                $parent->removeChild($child);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DANGEROUS_TAGS, true)) {
                $parent->removeChild($child);

                continue;
            }

            self::sanitizeChildren($child);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);

                continue;
            }

            self::sanitizeAttributes($child, $tag);
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowed = match ($tag) {
            'a' => ['href', 'title', 'target'],
            'img' => ['src', 'alt', 'title'],
            'th', 'td' => ['colspan', 'rowspan'],
            default => [],
        };

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = $attribute->nodeValue ?? '';

            if (! in_array($name, $allowed, true)) {
                $element->removeAttribute($attribute->nodeName);

                continue;
            }

            if ($tag === 'a' && $name === 'href') {
                $safeHref = self::sanitizeHref($value);
                if ($safeHref === null) {
                    $element->removeAttribute($attribute->nodeName);
                } else {
                    $element->setAttribute('href', $safeHref);
                }

                continue;
            }

            if ($tag === 'a' && $name === 'target') {
                if (strtolower(trim($value)) !== '_blank') {
                    $element->removeAttribute($attribute->nodeName);
                } else {
                    $element->setAttribute('target', '_blank');
                }

                continue;
            }

            if ($tag === 'img' && $name === 'src') {
                $safeSrc = self::sanitizeImgSrc($value);
                if ($safeSrc === null) {
                    $element->removeAttribute($attribute->nodeName);
                } else {
                    $element->setAttribute('src', $safeSrc);
                }

                continue;
            }

            if (in_array($tag, ['th', 'td'], true) && in_array($name, ['colspan', 'rowspan'], true)) {
                $trimmed = trim($value);
                if (! ctype_digit($trimmed) || (int) $trimmed < 1) {
                    $element->removeAttribute($attribute->nodeName);
                } else {
                    $element->setAttribute($name, (string) (int) $trimmed);
                }
            }
        }

        if ($tag === 'a' && $element->getAttribute('target') === '_blank') {
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function sanitizeHref(string $value): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $stripped = preg_replace('/[\x00-\x20\x7F]+/', '', $trimmed) ?? '';
        if ($stripped === '') {
            return null;
        }

        if (str_starts_with($trimmed, '#')) {
            return $trimmed;
        }

        if (preg_match('#^/(?!/|\\\\)#', $trimmed) === 1 && ! str_contains($stripped, ':')) {
            return $trimmed;
        }

        if (preg_match('#^(https?://|mailto:)#i', $stripped) === 1) {
            $scheme = strtolower((string) parse_url($stripped, PHP_URL_SCHEME));
            if (in_array($scheme, ['http', 'https', 'mailto'], true)) {
                return $trimmed;
            }
        }

        return null;
    }

    private static function sanitizeImgSrc(string $value): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        $stripped = preg_replace('/[\x00-\x20\x7F]+/', '', $trimmed) ?? '';
        if ($stripped === '') {
            return null;
        }

        if (preg_match('#^/(storage|images)/#', $trimmed) === 1 && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        if (preg_match('#^https?://#i', $stripped) === 1) {
            $scheme = strtolower((string) parse_url($stripped, PHP_URL_SCHEME));
            if (in_array($scheme, ['http', 'https'], true)) {
                return $trimmed;
            }
        }

        return null;
    }
}
