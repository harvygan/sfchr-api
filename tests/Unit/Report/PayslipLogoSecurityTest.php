<?php

declare(strict_types=1);

namespace Tests\Unit\Report;

use App\Http\Controllers\Pages\Report\PayslipController;
use Illuminate\Support\Facades\Storage;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

final class PayslipLogoSecurityTest extends TestCase
{
    private const PNG_BYTES = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        Storage::disk('public')->deleteDirectory('payslip');
        Storage::disk('public')->delete('logo-security-test-outside.png');

        parent::tearDown();
    }

    public function test_valid_existing_logo_files_are_read_from_the_managed_directory(): void
    {
        $storedPath = 'payslip/logos/existing.png';
        Storage::disk('public')->put($storedPath, base64_decode(self::PNG_BYTES, true));

        $media = $this->logoMedia('storage/' . $storedPath);

        self::assertNotNull($media);
        self::assertSame('png', $media['extension']);
        self::assertSame(base64_decode(self::PNG_BYTES, true), $media['contents']);

        $legacyRelativePathMedia = $this->logoMedia($storedPath);
        self::assertNotNull($legacyRelativePathMedia);
        self::assertSame($media['contents'], $legacyRelativePathMedia['contents']);

        $settings = $this->normalizeSettings(['logo_path' => 'storage/' . $storedPath]);
        self::assertSame('storage/' . $storedPath, $settings['logo_path']);
        self::assertStringContainsString('/storage/' . $storedPath, $settings['logo_url']);
    }

    public function test_untrusted_legacy_paths_and_wrappers_are_not_read(): void
    {
        $unsafePaths = [
            '../something.png',
            '../../something.png',
            'storage/payslip/logos/../../something.png',
            '/etc/passwd.png',
            'C:\\Windows\\secret.png',
            'file://C:/secret.png',
            'php://filter/resource=secret.png',
            'http://example.test/logo.png',
            'data://text/plain,logo.png',
        ];

        foreach ($unsafePaths as $path) {
            self::assertNull($this->logoMedia($path), $path);
        }
    }

    public function test_logo_file_must_be_an_image_and_must_fit_the_existing_upload_limit(): void
    {
        Storage::disk('public')->put('payslip/logos/not-image.png', 'not image bytes');
        self::assertNull($this->logoMedia('storage/payslip/logos/not-image.png'));

        Storage::disk('public')->put(
            'payslip/logos/oversized.png',
            str_repeat('x', 2 * 1024 * 1024 + 1)
        );
        self::assertNull($this->logoMedia('storage/payslip/logos/oversized.png'));
    }

    public function test_symlink_escaping_the_logo_directory_is_rejected_when_symlinks_are_available(): void
    {
        $disk = Storage::disk('public');
        $disk->put('logo-security-test-outside.png', base64_decode(self::PNG_BYTES, true));
        $logoDirectory = $disk->path('payslip/logos');
        if (!is_dir($logoDirectory) && !mkdir($logoDirectory, 0777, true) && !is_dir($logoDirectory)) {
            self::markTestSkipped('Unable to create the isolated logo test directory.');
        }

        $target = $disk->path('logo-security-test-outside.png');
        $link = $disk->path('payslip/logos/escape.png');
        if (!function_exists('symlink') || !@symlink($target, $link)) {
            self::markTestSkipped('This environment does not permit creating a test symlink.');
        }

        self::assertNull($this->logoMedia('storage/payslip/logos/escape.png'));
    }

    public function test_settings_save_ignores_submitted_logo_path_and_retains_stored_path_without_replacement(): void
    {
        $controllerSource = file_get_contents(app_path('Http/Controllers/Pages/Report/PayslipController.php'));
        self::assertIsString($controllerSource);
        $start = strpos($controllerSource, 'public function savePrintSettings(');
        $end = strpos($controllerSource, 'private function payslipPrintSettings()', $start ?: 0);
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $saveMethod = substr($controllerSource, $start, $end - $start);

        self::assertStringNotContainsString("'logo_path' =>", $saveMethod);
        self::assertStringNotContainsString('$request->input(\'logo_path\')', $saveMethod);
        self::assertStringContainsString('if ($request->hasFile(\'logo_file\'))', $saveMethod);
        self::assertStringContainsString("\$validated['logo_path'] = 'storage/' . \$path;", $saveMethod);
        self::assertStringContainsString("\$path = \$request->file('logo_file')->store('payslip/logos', 'public');", $saveMethod);
        self::assertStringContainsString("'logo_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']", $saveMethod);
    }

    public function test_bundled_default_outside_the_upload_directory_is_not_read_for_xlsx(): void
    {
        self::assertNull($this->logoMedia('images/company-logo/dgi logo.png'));
    }

    public function test_legacy_invalid_paths_are_omitted_from_preview_and_settings_responses(): void
    {
        foreach (['../../secret.png', 'C:\\internal\\secret.png', 'https://example.test/logo.png'] as $path) {
            $settings = $this->normalizeSettings(['logo_path' => $path]);

            self::assertSame('', $settings['logo_path']);
            self::assertSame('', $settings['logo_url']);
            self::assertSame('', $settings['logo_file_name']);
        }
    }

    public function test_exact_bundled_default_remains_available_for_browser_print(): void
    {
        $settings = $this->normalizeSettings([]);

        self::assertSame('images/company-logo/dgi logo.png', $settings['logo_path']);
        self::assertSame(asset('images/company-logo/dgi logo.png'), $settings['logo_url']);
    }

    private function logoMedia(string $path): ?array
    {
        $method = new ReflectionMethod(PayslipController::class, 'xlsxLogoMedia');
        $method->setAccessible(true);

        return $method->invoke($this->controller(), [
            'show_logo' => true,
            'logo_path' => $path,
        ]);
    }

    private function normalizeSettings(array $settings): array
    {
        $method = new ReflectionMethod(PayslipController::class, 'normalizePayslipPrintSettings');
        $method->setAccessible(true);

        return $method->invoke($this->controller(), $settings);
    }

    private function controller(): PayslipController
    {
        return (new ReflectionClass(PayslipController::class))->newInstanceWithoutConstructor();
    }
}
