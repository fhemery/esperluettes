<?php

namespace App\Domains\Shared\Support;

class HtmlLinkUtils
{
    /**
     * Add target="_blank" and safe rel attributes to external http(s) links only.
     * Internal links (same host as app.url), relative links and anchors are left unchanged.
     */
    public static function addTargetBlankToExternalLinks(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        $appUrl = config('app.url');
        $appHost = $appUrl ? parse_url($appUrl, PHP_URL_HOST) : null;

        [$dom, $root] = self::parseFragment($html);

        $links = $root->getElementsByTagName('a');
        /** @var \DOMElement $a */
        foreach ($links as $a) {
            $href = $a->getAttribute('href');
            if (!$href) {
                continue;
            }

            // Only process absolute http(s) links; skip anchors and relative URLs
            if (!preg_match('/^https?:\/\//i', $href)) {
                continue;
            }

            $host = parse_url($href, PHP_URL_HOST);
            $isExternal = $appHost && $host ? strcasecmp($host, $appHost) !== 0 : true;

            if ($isExternal) {
                $a->setAttribute('target', '_blank');
                $rel = $a->getAttribute('rel');
                $existing = $rel ? preg_split('/\s+/', $rel, -1, PREG_SPLIT_NO_EMPTY) : [];
                $merged = array_unique(array_filter(array_merge($existing, ['noopener', 'noreferrer'])));
                $a->setAttribute('rel', implode(' ', $merged));
            }
        }

        return self::saveFragment($dom, $root);
    }

    /**
     * Strip external links: remove <a> tags pointing to external domains but keep their text content.
     * Internal links (same host as app.url), relative links and anchors are preserved.
     */
    public static function stripExternalLinks(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        $appUrl = config('app.url');
        $appHost = $appUrl ? parse_url($appUrl, PHP_URL_HOST) : null;

        [$dom, $root] = self::parseFragment($html);

        $links = $root->getElementsByTagName('a');
        // Collect nodes to remove (modifying during iteration is unsafe)
        $toUnwrap = [];
        /** @var \DOMElement $a */
        foreach ($links as $a) {
            $href = $a->getAttribute('href');
            if (!$href) {
                $toUnwrap[] = $a;
                continue;
            }

            // Relative URLs and anchors are considered internal — keep them
            if (!preg_match('/^https?:\/\//i', $href)) {
                continue;
            }

            $host = parse_url($href, PHP_URL_HOST);
            $isExternal = $appHost && $host ? strcasecmp($host, $appHost) !== 0 : true;

            if ($isExternal) {
                $toUnwrap[] = $a;
            }
        }

        // Replace each external <a> with its child nodes (text content preserved)
        foreach ($toUnwrap as $a) {
            $parent = $a->parentNode;
            while ($a->firstChild) {
                $parent->insertBefore($a->firstChild, $a);
            }
            $parent->removeChild($a);
        }

        return self::saveFragment($dom, $root);
    }

    /**
     * Parse an HTML fragment inside a wrapper element of a full UTF-8 document.
     * Not the `<?xml encoding ?>` prefix with LIBXML_HTML_NOIMPLIED: libxml 2.14+
     * reads that prefix as a comment and drops loose top-level text.
     *
     * @return array{0: \DOMDocument, 1: \DOMElement}
     */
    private static function parseFragment(string $html): array
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div>' . $html . '</div></body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($internalErrors);

        /** @var \DOMElement $root */
        $root = $dom->getElementsByTagName('body')->item(0)->firstChild;
        return [$dom, $root];
    }

    /** The wrapper's children, serialized: the fragment as it now stands. */
    private static function saveFragment(\DOMDocument $dom, \DOMElement $root): string
    {
        $html = '';
        foreach ($root->childNodes as $node) {
            $html .= $dom->saveHTML($node);
        }
        return $html;
    }
}
