<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('muser') || !Schema::hasTable('emposition')) {
            return;
        }

        if (!Schema::hasColumn('muser', 'position_id')) {
            Schema::table('muser', function (Blueprint $table): void {
                $table->integer('position_id')->nullable()->after('position');
                $table->index('position_id', 'muser_position_id_idx');
            });
        }

        $positions = $this->positionMap();
        $users = DB::table('muser')
            ->orderBy('id')
            ->get(['id', 'employee_id', 'account_context', 'position']);

        foreach ($users as $user) {
            $positionId = null;

            if ((string) $user->account_context === 'employee' && $user->employee_id && Schema::hasTable('employee')) {
                $employeePositionId = (int) (DB::table('employee')
                    ->where('id', (int) $user->employee_id)
                    ->value('empos') ?? 0);
                if ($employeePositionId > 0 && DB::table('emposition')->where('id', $employeePositionId)->exists()) {
                    $positionId = $employeePositionId;
                }
            }

            $legacy = $this->cleanName($user->position);
            if (!$positionId && $legacy !== '') {
                if (ctype_digit($legacy) && DB::table('emposition')->where('id', (int) $legacy)->exists()) {
                    $positionId = (int) $legacy;
                } else {
                    $key = $this->normalizedName($legacy);
                    $positionId = $positions[$key] ?? null;

                    if (!$positionId && mb_strlen($legacy) <= 45) {
                        $positionId = (int) DB::table('emposition')->insertGetId(['title' => $legacy]);
                        $positions[$key] = $positionId;
                    }
                }
            }

            if (!$positionId) {
                continue;
            }

            DB::table('muser')->where('id', (int) $user->id)->update(['position_id' => $positionId]);
            $this->alignLinkedEmployee($user->employee_id ? (int) $user->employee_id : null, $positionId, $positions);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('muser') || !Schema::hasColumn('muser', 'position_id')) {
            return;
        }

        Schema::table('muser', function (Blueprint $table): void {
            $table->dropIndex('muser_position_id_idx');
            $table->dropColumn('position_id');
        });

        // Position rows created from legitimate legacy labels are intentionally
        // retained. They may have become referenced by Employee master data.
    }

    /** @return array<string, int> */
    private function positionMap(): array
    {
        $map = [];
        foreach (DB::table('emposition')->orderBy('id')->get(['id', 'title']) as $position) {
            $key = $this->normalizedName($position->title);
            if ($key !== '' && !isset($map[$key])) {
                $map[$key] = (int) $position->id;
            }
        }

        return $map;
    }

    /** @param array<string, int> $positions */
    private function alignLinkedEmployee(?int $employeeId, int $positionId, array $positions): void
    {
        if (!$employeeId || !Schema::hasTable('employee')) {
            return;
        }

        $employee = DB::table('employee')->where('id', $employeeId)->first(['id', 'empos', 'designation']);
        if (!$employee) {
            return;
        }

        $currentPositionId = (int) ($employee->empos ?? 0);
        if ($currentPositionId > 0 && DB::table('emposition')->where('id', $currentPositionId)->exists()) {
            return;
        }

        $designation = $this->cleanName($employee->designation ?? null);
        if ($designation !== '') {
            // Existing Employee master data wins, even when it is an
            // unresolved legacy label. Migration must not silently replace a
            // conflicting designation chosen under the old contract.
            return;
        }

        DB::table('employee')->where('id', $employeeId)->update([
            'empos' => $positionId,
            'designation' => (string) $positionId,
        ]);
    }

    private function cleanName(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', trim((string) $value)));
    }

    private function normalizedName(mixed $value): string
    {
        return mb_strtolower($this->cleanName($value));
    }
};
