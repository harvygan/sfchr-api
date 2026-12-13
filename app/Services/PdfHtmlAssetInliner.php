<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Makes the application's existing printable HTML self-contained for the
 * headless browser renderer. Only local public/storage assets are embedded.
 */
final class PdfHtmlAssetInliner
{
    public function inline(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        // The XML processing instruction above tells libxml to parse the input
        // as UTF-8. It is only a parsing hint; serializing it into the HTML
        // causes Dompdf to produce a valid but completely blank PDF, especially
        // when this inliner is applied more than once in the render pipeline.
        foreach (iterator_to_array($document->childNodes) as $node) {
            if ($node instanceof \DOMProcessingInstruction && strtolower($node->target) === 'xml') {
                $document->removeChild($node);
            }
        }

        $xpath = new DOMXPath($document);

        foreach (iterator_to_array($xpath->query('//link[@href]') ?: []) as $link) {
            if (! $link instanceof DOMElement || ! preg_match('/(?:^|\s)stylesheet(?:\s|$)/i', $link->getAttribute('rel'))) {
                continue;
            }

            $path = $this->resolveAsset($link->getAttribute('href'));
            $css = $path ? @file_get_contents($path) : false;
            if (! is_string($css)) {
                $link->parentNode?->removeChild($link);
                continue;
            }

            $style = $document->createElement('style');
            if ($link->hasAttribute('media')) {
                $style->setAttribute('media', $link->getAttribute('media'));
            }
            $style->appendChild($document->createTextNode($this->inlineCss($css, $path)));
            $link->parentNode?->replaceChild($style, $link);
        }

        foreach (iterator_to_array($xpath->query('//img[@src]') ?: []) as $image) {
            if (! $image instanceof DOMElement) {
                continue;
            }

            $source = $image->getAttribute('src');
            if (str_starts_with(strtolower($source), 'data:')) {
                continue;
            }

            $path = $this->resolveAsset($source);
            $contents = $path ? @file_get_contents($path) : false;
            if (! is_string($contents)) {
                $image->removeAttribute('src');
                continue;
            }

            $mime = function_exists('mime_content_type') ? mime_content_type($path) : false;
            $image->setAttribute('src', 'data:' . ($mime ?: 'application/octet-stream') . ';base64,' . base64_encode($contents));
        }

        foreach (iterator_to_array($xpath->query('//script') ?: []) as $script) {
            $script->parentNode?->removeChild($script);
        }

        return $document->saveHTML() ?: $html;
    }

    private function inlineCss(string $css, string $stylesheetPath): string
    {
        return preg_replace_callback(
            '/url\(\s*(["\']?)(.*?)\1\s*\)/i',
            function (array $match) use ($stylesheetPath): string {
                $url = trim($match[2]);
                if ($url === '' || str_starts_with(strtolower($url), 'data:')) {
                    return $match[0];
                }

                $path = $this->resolveAsset($url, $stylesheetPath);
                if (! $path) {
                    return 'url("data:,")';
                }

                $contents = @file_get_contents($path);
                if (! is_string($contents)) {
                    return 'url("data:,")';
                }

                $mime = function_exists('mime_content_type') ? mime_content_type($path) : false;
                return 'url("data:' . ($mime ?: 'application/octet-stream') . ';base64,' . base64_encode($contents) . '")';
            },
            $css
        ) ?? $css;
    }

    private function resolveAsset(string $url, ?string $stylesheetPath = null): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || str_starts_with($url, '//') || str_starts_with(strtolower($url), 'data:')) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        if (isset($parts['host'])) {
            $allowedHosts = array_filter([
                parse_url((string) config('app.url'), PHP_URL_HOST),
                request()->getHost(),
            ]);
            if (! in_array(strtolower($parts['host']), array_map('strtolower', $allowedHosts), true)) {
                return null;
            }
        } elseif (isset($parts['scheme'])) {
            return null;
        }

        $assetPath = rawurldecode((string) ($parts['path'] ?? ''));
        if ($assetPath === '') {
            return null;
        }

        if (! str_starts_with($assetPath, '/') && $stylesheetPath !== null) {
            $assetPath = dirname($stylesheetPath) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $assetPath);
        } else {
            $assetPath = public_path(ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $assetPath), DIRECTORY_SEPARATOR));
        }

        $resolved = realpath($assetPath);
        if ($resolved === false || ! is_file($resolved)) {
            return null;
        }

        $publicRoot = realpath(public_path());
        $storagePublicRoot = realpath(storage_path('app/public'));
        foreach (array_filter([$publicRoot, $storagePublicRoot]) as $root) {
            $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if ($resolved === $root || str_starts_with($resolved, $prefix)) {
                return $resolved;
            }
        }

        return null;
    }
}
