<?php

declare(strict_types=1);

namespace App\Services\Payroll;

use App\Models\AttendanceSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NightDifferentialCalculator
{
    public function settings(): array
    {
        if (! Schema::hasTable('attendance_settings')) {
            return [
                'enabled' => true,
                'start' => '22:00:00',
                'end' => '05:00:00',
                'rate_percent' => 10.0,
            ];
        }

        return [
            'enabled' => AttendanceSetting::getInt('night_diff_enabled', 1) === 1,
            'start' => $this->normalizeTime(AttendanceSetting::getString('night_diff_start_time', '22:00')),
            'end' => $this->normalizeTime(AttendanceSetting::getString('night_diff_end_time', '05:00')),
            'rate_percent' => max(0.0, AttendanceSetting::getFloat('night_diff_rate_percent', 10.0)),
        ];
    }

    public function hoursForEmployee(object $employee, string $dateFrom, string $dateTo): float
    {
        if (! Schema::hasTable('dtrrec') || ! $employee->dtrid) {
            return 0.0;
        }

        $settings = $this->settings();
        if (! $settings['enabled']) {
            return 0.0;
        }

        $rows = DB::table('dtrrec')
            ->where('emid', (string) $employee->dtrid)
            ->whereBetween('dtrdate', [$dateFrom, $dateTo])
            ->get(['dtrdate', 'amin', 'amout', 'pmin', 'pmout', 'otin', 'otout']);

        $minutes = 0;
        foreach ($rows as $row) {
            foreach ([['amin', 'amout'], ['pmin', 'pmout'], ['otin', 'otout']] as [$inColumn, $outColumn]) {
                $minutes += $this->overlapMinutes(
                    (string) $row->dtrdate,
                    $row->{$inColumn} ?? null,
                    $row->{$outColumn} ?? null,
                    $settings['start'],
                    $settings['end']
                );
            }
        }

        return round($minutes / 60, 3);
    }

    public function amountForEmployee(object $employee, float $dailyRate, string $dateFrom, string $dateTo): float
    {
        $hours = $this->hoursForEmployee($employee, $dateFrom, $dateTo);
        $rate = $this->settings()['rate_percent'];

        return round(($dailyRate / 8) * $hours * ($rate / 100), 2);
    }

    private function overlapMinutes(
        string $date,
        mixed $in,
        mixed $out,
        string $start,
        string $end
    ): int {
        $in = $this->normalizeTime($in);
        $out = $this->normalizeTime($out);
        if ($in === null || $out === null) {
            return 0;
        }

        $workStart = Carbon::parse($date . ' ' . $in);
        $workEnd = Carbon::parse($date . ' ' . $out);
        if ($workEnd->lessThanOrEqualTo($workStart)) {
            $workEnd->addDay();
        }

        $nightStart = Carbon::parse($date . ' ' . $start);
        $nightEnd = Carbon::parse($date . ' ' . $end);
        $nightWindows = [];

        if ($nightEnd->lessThanOrEqualTo($nightStart)) {
            // An overnight NSD window belongs to both the preceding night
            // (for early-morning punches) and the current night.
            $nightWindows[] = [
                $nightStart->copy()->subDay(),
                $nightEnd->copy(),
            ];
            $nightWindows[] = [
                $nightStart->copy(),
                $nightEnd->copy()->addDay(),
            ];
        } else {
            $nightWindows[] = [$nightStart, $nightEnd];
        }

        $minutes = 0;
        foreach ($nightWindows as [$windowStart, $windowEnd]) {
            $overlapStart = $workStart->greaterThan($windowStart) ? $workStart : $windowStart;
            $overlapEnd = $workEnd->lessThan($windowEnd) ? $workEnd : $windowEnd;

            if ($overlapEnd->greaterThan($overlapStart)) {
                $minutes += (int) $overlapStart->diffInMinutes($overlapEnd);
            }
        }

        return $minutes;
    }

    private function normalizeTime(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{1,2}:\d{2}$/', $value)) {
            return strlen($value) === 4 ? '0' . $value . ':00' : $value . ':00';
        }

        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $value)) {
            [$hour, $minute, $second] = array_map('intval', explode(':', $value));
            if ($hour > 23 || $minute > 59 || $second > 59) {
                return null;
            }

            return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
        }

        return null;
    }
}
