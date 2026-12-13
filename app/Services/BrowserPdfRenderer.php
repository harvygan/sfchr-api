<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use RuntimeException;
use Throwable;

final class BrowserPdfRenderer implements PdfRenderer
{
    public function __construct(
        private readonly ExecutableFinder $executableFinder,
        private readonly PdfHtmlAssetInliner $assets,
    ) {
    }

    public function render(string $html): string
    {
        $browsers = $this->browserBinaries();
        if ($browsers === []) {
            return $this->renderDompdfFallback($html, [
                'reason' => 'No supported browser binary was found.',
            ]);
        }

        $browserFailures = [];
        foreach ($browsers as $browser) {
            try {
                return $this->renderWithBrowser($html, $browser);
            } catch (Throwable $exception) {
                $browserFailures[] = [
                    'binary' => $browser,
                    'error' => substr($exception->getMessage(), 0, 4000),
                ];
            }
        }

        return $this->renderDompdfFallback($html, [
            'browser_attempts' => $browserFailures,
        ]);
    }

    private function renderWithBrowser(string $html, string $browser): string
    {
        $temporaryRoot = config('services.pdf_browser.temp_directory');
        if (! is_string($temporaryRoot) || trim($temporaryRoot) === '') {
            $temporaryRoot = storage_path('app/private/pdf-render');
        }

        if (! is_dir($temporaryRoot) && ! @mkdir($temporaryRoot, 0700, true) && ! is_dir($temporaryRoot)) {
            throw new RuntimeException('Unable to create the temporary PDF rendering storage directory.');
        }

        if (! is_writable($temporaryRoot)) {
            throw new RuntimeException('The temporary PDF rendering storage directory is not writable.');
        }

        $directory = rtrim($temporaryRoot, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . 'hrmis-pdf-'
            . bin2hex(random_bytes(12));

        if (! @mkdir($directory, 0700) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create temporary PDF rendering directory.');
        }

        $htmlPath = $directory . DIRECTORY_SEPARATOR . 'document.html';
        $pdfPath = $directory . DIRECTORY_SEPARATOR . 'document.pdf';
        $profilePath = $directory . DIRECTORY_SEPARATOR . 'browser-profile';

        try {
            if (file_put_contents($htmlPath, $html, LOCK_EX) === false) {
                throw new RuntimeException('Unable to prepare PDF document for rendering.');
            }

            if (! @mkdir($profilePath, 0700) && ! is_dir($profilePath)) {
                throw new RuntimeException('Unable to create temporary browser profile.');
            }

            $arguments = [
                $browser,
                '--headless=new',
                '--disable-gpu',
                '--disable-background-networking',
                '--disable-component-update',
                '--disable-extensions',
                '--no-first-run',
                '--no-default-browser-check',
                '--no-pdf-header-footer',
                '--enable-logging=stderr',
            ];

            if (PHP_OS_FAMILY === 'Windows') {
                // Chromium's print-compositor LPAC sandbox can prevent headless
                // PDF printing when Chrome runs as an IIS/Windows service identity.
                $arguments[] = '--disable-features=PrintCompositorLPAC';
            }

            $arguments[] = '--user-data-dir=' . $profilePath;
            $arguments[] = '--print-to-pdf=' . $pdfPath;
            $arguments[] = $this->fileUrl($htmlPath);

            $process = new Process($arguments);
            $process->setTimeout(60);
            $process->run();

            if (! $process->isSuccessful() || ! is_file($pdfPath)) {
                $stderr = trim($process->getErrorOutput());
                $stdout = trim($process->getOutput());

                throw new RuntimeException(sprintf(
                    'PDF browser failed (exit %s; PDF created: %s; stderr: %s; stdout: %s).',
                    $process->getExitCodeText() ?: (string) $process->getExitCode(),
                    is_file($pdfPath) ? 'yes' : 'no',
                    $stderr === '' ? '(empty)' : substr($stderr, 0, 1500),
                    $stdout === '' ? '(empty)' : substr($stdout, 0, 1500),
                ));
            }

            $pdf = file_get_contents($pdfPath);
            if (! is_string($pdf) || ! str_starts_with($pdf, '%PDF-')) {
                throw new RuntimeException('The browser produced an invalid PDF document.');
            }

            return $pdf;
        } finally {
            try {
                File::deleteDirectory($directory);
            } catch (Throwable $exception) {
                // A Windows browser process may briefly retain a handle in its
                // profile directory. Cleanup must not turn a rendered PDF into
                // an HTTP 500 or hide the original rendering exception.
                Log::warning('PDF renderer could not remove its temporary directory.', [
                    'directory' => $directory,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    /** @param array<string, mixed> $browserFailure */
    private function renderDompdfFallback(string $html, array $browserFailure): string
    {
        try {
            $pdf = $this->renderWithDompdf($html);
            Log::warning('PDF rendered with the Dompdf fallback.', $browserFailure);

            return $pdf;
        } catch (Throwable $fallbackException) {
            Log::error('Dompdf PDF fallback failed.', $browserFailure + [
                'fallback_error' => $fallbackException->getMessage(),
            ]);

            throw new RuntimeException(
                'The PDF could not be rendered by either available renderer.',
                0,
                $fallbackException,
            );
        }
    }

    private function renderWithDompdf(string $html): string
    {
        if (! class_exists(\Dompdf\Dompdf::class)) {
            throw new RuntimeException('The Dompdf fallback is not installed.');
        }

        $temporaryDirectory = config('dompdf.options.temp_dir', storage_path('app/private/dompdf'));

        if (! is_dir($temporaryDirectory)
            && ! @mkdir($temporaryDirectory, 0775, true)
            && ! is_dir($temporaryDirectory)) {
            throw new RuntimeException('Unable to create the private Dompdf temporary directory.');
        }

        if (! is_writable($temporaryDirectory)) {
            throw new RuntimeException('The private Dompdf temporary directory is not writable.');
        }

        $dompdf = new \Dompdf\Dompdf([
            'isRemoteEnabled' => false,
            'temp_dir' => $temporaryDirectory,
            'defaultMediaType' => 'print',
        ]);
        $dompdf->loadHtml($this->dompdfCompatibleHtml($this->assets->inline($html)), 'UTF-8');
        $dompdf->render();

        $pdf = $dompdf->output();
        if (! str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('Dompdf produced an invalid PDF document.');
        }

        return $pdf;
    }

    private function dompdfCompatibleHtml(string $html): string
    {
        $style = <<<'HTML'
<style>
body { background: #fff !important; }
.vale-page { width: auto !important; min-height: 0 !important; margin: 0 !important; }
.vale-toolbar { display: none !important; }
.vale-header { display: table !important; width: 100% !important; }
.vale-header > div { display: table-cell !important; vertical-align: top !important; }
.vale-details { display: table !important; width: 100% !important; table-layout: fixed !important; border-collapse: separate !important; border-spacing: 0 9px !important; }
.vale-detail-row { display: table-row !important; }
.vale-detail-row > .vale-detail-column { display: table-cell !important; vertical-align: bottom !important; }
.vale-detail-row > .vale-detail-column:first-child { width: 58% !important; padding-right: 12px !important; }
.vale-detail-row > .vale-detail-column:last-child { width: 42% !important; padding-left: 12px !important; }
.vale-detail-field { display: table !important; width: 100% !important; table-layout: auto !important; }
.vale-detail-field > label, .vale-detail-field > strong { display: table-cell !important; vertical-align: bottom !important; padding: 2px 4px !important; }
.vale-detail-field > label { width: 1% !important; white-space: nowrap !important; }
.vale-detail-field > strong { width: 99% !important; }
.vale-employee-signature { display: table !important; }
.vale-employee-signature > label, .vale-employee-signature > strong { display: table-cell !important; vertical-align: bottom !important; }
.vale-payroll-grid { display: table !important; width: 100% !important; }
.vale-payroll-grid > div { display: table-cell !important; width: 50% !important; vertical-align: top !important; }
.vale-payroll-value { display: table !important; width: 100% !important; }
.vale-payroll-value > label, .vale-payroll-value > span { display: table-cell !important; vertical-align: bottom !important; }
.vale-signatories { display: table !important; width: 100% !important; table-layout: fixed !important; }
.vale-signatories > div { display: table-cell !important; width: 33% !important; vertical-align: top !important; }
</style>
HTML;

        $headEnd = stripos($html, '</head>');
        if ($headEnd === false) {
            return $style . $html;
        }

        return substr($html, 0, $headEnd) . $style . substr($html, $headEnd);
    }

    /** @return list<string> */
    private function browserBinaries(): array
    {
        $binaries = [];
        $configured = config('services.pdf_browser.binary');
        if (is_string($configured) && trim($configured) !== '') {
            if (is_file($configured)) {
                $binaries[] = $configured;
            } else {
                $found = $this->executableFinder->find($configured);
                if ($found !== null) {
                    $binaries[] = $found;
                }
            }
        }

        foreach ($this->windowsBrowserCandidates() as $candidate) {
            if (is_file($candidate)) {
                $binaries[] = $candidate;
            }
        }

        foreach (['chrome', 'google-chrome', 'google-chrome-stable', 'msedge', 'chromium', 'chromium-browser'] as $name) {
            $found = $this->executableFinder->find($name);
            if ($found !== null) {
                $binaries[] = $found;
            }
        }

        $unique = [];
        foreach ($binaries as $binary) {
            $identity = strtolower(realpath($binary) ?: $binary);
            $unique[$identity] = $binary;
        }

        return array_values($unique);
    }

    /** @return list<string> */
    private function windowsBrowserCandidates(): array
    {
        $candidates = [];
        $programFiles = getenv('PROGRAMFILES');
        $programFilesX86 = getenv('PROGRAMFILES(X86)');
        $localAppData = getenv('LOCALAPPDATA');

        if (is_string($programFiles) && $programFiles !== '') {
            $candidates[] = $programFiles . '\\Google\\Chrome\\Application\\chrome.exe';
            $candidates[] = $programFiles . '\\Microsoft\\Edge\\Application\\msedge.exe';
        }

        if (is_string($programFilesX86) && $programFilesX86 !== '') {
            $candidates[] = $programFilesX86 . '\\Google\\Chrome\\Application\\chrome.exe';
            $candidates[] = $programFilesX86 . '\\Microsoft\\Edge\\Application\\msedge.exe';
        }

        if (is_string($localAppData) && $localAppData !== '') {
            $candidates[] = $localAppData . '\\Google\\Chrome\\Application\\chrome.exe';
            $candidates[] = $localAppData . '\\Microsoft\\Edge\\Application\\msedge.exe';
        }

        return $candidates;
    }

    private function fileUrl(string $path): string
    {
        $normalizedPath = str_replace('\\', '/', $path);
        $encodedPath = str_replace(
            ['%2F', '%3A'],
            ['/', ':'],
            rawurlencode($normalizedPath)
        );

        return 'file:///' . ltrim($encodedPath, '/');
    }
}
