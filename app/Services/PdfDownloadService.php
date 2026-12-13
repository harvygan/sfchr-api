<?php

declare(strict_types=1);

namespace App\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class PdfDownloadService
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly PdfHtmlAssetInliner $assets,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function download(string $view, array $data, string $filename, ?string $pageSize = null): StreamedResponse
    {
        $data['pdf_mode'] = true;
        $html = view($view, $data)->render();
        $html = $this->assets->inline($html);

        if ($pageSize === null && ! preg_match('/@page\s*[^{}]*\{[^}]*\bsize\s*:/i', $html)) {
            $pageSize = 'A4 portrait';
        }

        $html = $this->applyPageSize($html, $pageSize);
        $pdf = $this->renderer->render($html);

        return response()->streamDownload(
            static function () use ($pdf): void {
                echo $pdf;
            },
            $filename,
            [
                'Content-Type' => 'application/pdf',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    private function applyPageSize(string $html, ?string $pageSize): string
    {
        if ($pageSize === null || trim($pageSize) === '') {
            return $html;
        }

        $pageSize = trim($pageSize);
        if (! preg_match('/\\A(?:(?:A[0-6]|letter|legal)(?:\\s+(?:portrait|landscape))?|\\d+(?:\\.\\d+)?(?:pt|in)\\s+\\d+(?:\\.\\d+)?(?:pt|in))\\z/iD', $pageSize)) {
            throw new \InvalidArgumentException('The requested PDF page size is invalid.');
        }

        $style = '<style>@page { size: ' . $pageSize . '; }</style>';
        if (preg_match('/<\\/head\\s*>/i', $html)) {
            return preg_replace('/<\\/head\\s*>/i', $style . '</head>', $html, 1) ?? $html;
        }

        return $style . $html;
    }
}
