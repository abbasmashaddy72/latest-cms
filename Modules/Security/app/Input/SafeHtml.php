<?php

declare(strict_types=1);

namespace Modules\Security\Input;

use DOMDocument;
use DOMElement;
use DOMNode;

class SafeHtml
{
    private const TAGS = [
        'p',
        'br',
        'h2',
        'h3',
        'h4',
        'strong',
        'b',
        'em',
        'i',
        'u',
        's',
        'ul',
        'ol',
        'li',
        'blockquote',
        'a',
        'code',
        'pre',
        'table',
        'thead',
        'tbody',
        'tr',
        'th',
        'td',
        'hr',
    ];

    public static function clean(?string $html): string
    {
        if (! $html) {
            return '';
        }
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $document->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            $root = $document->getElementsByTagName('div')->item(0);

            if (! $root) {
                return '';
            }
            self::sanitizeChildren($root);

            return implode('', array_map(fn (DOMNode $child): string => $document->saveHTML($child), iterator_to_array($root->childNodes)));
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                    $parent->removeChild($child);
                }

                continue;
            }

            if (in_array(strtolower($child->tagName), [
                'script',
                'style',
                'iframe',
                'object',
                'embed',
                'svg',
                'math',
                'form',
                'input',
            ], true)) {
                $parent->removeChild($child);

                continue;
            }
            self::sanitizeChildren($child);

            if (! in_array(strtolower($child->tagName), self::TAGS, true)) {
                while ($child->firstChild) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);

                continue;
            }

            foreach (iterator_to_array($child->attributes) as $attribute) {
                if (! in_array($attribute->name, [
                    'href',
                    'title',
                    'colspan',
                    'rowspan',
                ], true)) {
                    $child->removeAttribute($attribute->name);
                }
            }

            if ($child->hasAttribute('href')) {
                $child->setAttribute('href', SafeUrl::resolve($child->getAttribute('href')));
                $child->setAttribute('rel', 'noopener noreferrer');
            }
        }
    }
}
