<?php

declare(strict_types=1);

namespace Tests\Feature\Payroll;

use App\Services\System\ActivityLogger;
use Mockery;
use Tests\TestCase;

final class DtrRecordRenderTest extends TestCase
{
    public function test_dtr_record_page_renders_leave_credit_post_period_controls(): void
    {
        $this->withoutMiddleware();
        $this->app->instance(ActivityLogger::class, Mockery::mock(ActivityLogger::class)->shouldIgnoreMissing());

        $response = $this->get(route('transaction.daily_time_record.dtr_record.index'));

        $response->assertOk()
            ->assertSee('id="lateLeavePostMonth"', false)
            ->assertSee('id="lateLeavePostYear"', false)
            ->assertSee('id="lateLeavePostCutoff"', false)
            ->assertSee('Post Period', false)
            ->assertSee('Allocation Status', false);
    }
}
