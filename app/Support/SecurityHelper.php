<?php

namespace App\Support;

class SecurityHelper
{
    /**
     * Prevent CSV/Excel formula injection (DDE / =CMD / + / - / @ payloads) while quoting safely.
     */
    public static function escapeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && ! is_numeric($str) && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            $str = "'" . $str;
        }

        return '"' . str_replace('"', '""', $str) . '"';
    }

    /**
     * Server-side HTML sanitizer removing unsafe tags, inline JS handlers, and javascript:/data: URIs.
     */
    public static function sanitizeRichHtml(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return $html;
        }

        $allowedTags = '<p><br><strong><b><em><i><u><s><del><h2><h3><h4><ul><ol><li><blockquote><a><span><div>';
        $stripped = strip_tags($html, $allowedTags);

        // Strip inline event handlers like onclick=..., onload=..., onerror=...
        $stripped = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $stripped ?? '') ?? '';
        // Strip inline style= to avoid CSS expression/url() abuse
        $stripped = preg_replace('/\s+style\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $stripped ?? '') ?? '';
        // Strip dangerous URI schemes in href/src
        $stripped = preg_replace('/(href|src)\s*=\s*(?:"\s*(?:javascript|vbscript|data):[^"]*"|\'\s*(?:javascript|vbscript|data):[^\']*\'|(?:javascript|vbscript|data):[^\s>]+)/i', '$1="#"', $stripped) ?? '';

        return trim($stripped);
    }
}
