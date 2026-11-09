<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BackOfficeNotificationContractTest extends TestCase
{
    public function test_hr_dots_are_driven_by_unresolved_work_not_read_receipts(): void
    {
        $service = $this->read('app/Services/BackOfficeNotificationService.php');

        self::assertStringContainsString("'count' => \$pendingCount", $service);
        self::assertStringContainsString("'unread_count' => \$pendingCount", $service);
        self::assertStringContainsString("'has_unread' => \$pendingCount > 0", $service);
        self::assertStringNotContainsString('BackOfficeNotificationRead', $service);
        self::assertStringNotContainsString('readKeys(', $service);
    }

    public function test_opening_an_hr_page_cannot_clear_its_dot(): void
    {
        $middleware = $this->read('app/Http/Middleware/MarkBackOfficeNotificationRead.php');
        $service = $this->read('app/Services/BackOfficeNotificationService.php');

        self::assertStringNotContainsString('BackOfficeNotificationService', $middleware);
        self::assertStringContainsString('// Intentionally empty. Viewing/acknowledging is not completion.', $service);
    }

    private function read(string $relative): string
    {
        return file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
    }
}
