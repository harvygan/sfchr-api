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
        $this->createDocumentSequencesTable();
        $this->createEmployeeRetentionRequestsTable();
        $this->addRequestLinkToRetentionSettings();
        $this->createEmployeeRetentionRequestHistoriesTable();
        $this->createRetentionPrintSettingsTable();
        $this->backfillExistingRetentionSettings();
    }

    public function down(): void
    {
        if (Schema::hasTable('employee_retention_settings') && Schema::hasColumn('employee_retention_settings', 'retention_request_id')) {
            Schema::table('employee_retention_settings', function (Blueprint $table) {
                $table->dropIndex('ers_request_idx');
                $table->dropColumn('retention_request_id');
            });
        }

        Schema::dropIfExists('retention_print_settings');
        Schema::dropIfExists('employee_retention_request_histories');
        Schema::dropIfExists('employee_retention_requests');
        Schema::dropIfExists('document_sequences');
    }

    private function createDocumentSequencesTable(): void
    {
        if (Schema::hasTable('document_sequences')) {
            return;
        }

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('document_type', 50);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['document_type', 'year'], 'doc_seq_type_year_unique');
        });
    }

    private function createEmployeeRetentionRequestsTable(): void
    {
        if (Schema::hasTable('employee_retention_requests')) {
            return;
        }

        Schema::create('employee_retention_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference_no', 50)->unique('err_reference_no_unique');
            $table->unsignedInteger('employee_id')->index('err_employee_idx');
            $table->unsignedBigInteger('approved_setting_id')->nullable()->index('err_approved_setting_idx');
            $table->unsignedInteger('requested_by_user_id')->nullable()->index('err_requested_by_idx');
            $table->decimal('deduction_amount', 12, 2);
            $table->decimal('total_amount', 12, 2)->nullable();
            $table->string('deduction_type', 30)->default('fixed_amount');
            $table->string('mode_of_payment', 50)->default('payroll_deduction');
            $table->string('payment_schedule', 255)->nullable();
            $table->unsignedTinyInteger('start_month')->nullable();
            $table->unsignedSmallInteger('start_year')->nullable();
            $table->unsignedTinyInteger('start_pay_period')->nullable();
            $table->text('purpose');
            $table->string('status', 30)->default('pending')->index('err_status_idx');
            $table->dateTime('employee_approved_at')->nullable();
            $table->dateTime('employee_rejected_at')->nullable();
            $table->text('employee_rejection_reason')->nullable();
            $table->unsignedInteger('employee_approval_user_id')->nullable()->index('err_approval_user_idx');
            $table->string('employee_approval_ip', 45)->nullable();
            $table->text('employee_approval_user_agent')->nullable();
            $table->text('employee_approval_statement')->nullable();
            $table->unsignedInteger('cancelled_by_user_id')->nullable()->index('err_cancelled_by_idx');
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->string('company_name_snapshot')->nullable();
            $table->text('company_address_snapshot')->nullable();
            $table->string('company_contact_snapshot')->nullable();
            $table->string('company_email_snapshot')->nullable();
            $table->string('employee_name_snapshot')->nullable();
            $table->string('employee_code_snapshot')->nullable();
            $table->string('department_snapshot')->nullable();
            $table->string('position_snapshot')->nullable();
            $table->date('date_hired_snapshot')->nullable();
            $table->string('noted_by_snapshot')->nullable();
            $table->string('operations_manager_snapshot')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status'], 'err_employee_status_idx');
            $table->index(['start_year', 'start_month', 'start_pay_period'], 'err_start_period_idx');
        });
    }

    private function addRequestLinkToRetentionSettings(): void
    {
        if (!Schema::hasTable('employee_retention_settings') || Schema::hasColumn('employee_retention_settings', 'retention_request_id')) {
            return;
        }

        Schema::table('employee_retention_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('retention_request_id')->nullable()->after('id')->index('ers_request_idx');
        });
    }

    private function createEmployeeRetentionRequestHistoriesTable(): void
    {
        if (Schema::hasTable('employee_retention_request_histories')) {
            return;
        }

        Schema::create('employee_retention_request_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_retention_request_id')->index('errh_request_idx');
            $table->unsignedInteger('employee_id')->index('errh_employee_idx');
            $table->string('action', 50)->index('errh_action_idx');
            $table->text('description');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->unsignedInteger('actor_user_id')->nullable()->index('errh_actor_idx');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index('errh_created_idx');
        });
    }

    private function createRetentionPrintSettingsTable(): void
    {
        if (Schema::hasTable('retention_print_settings')) {
            return;
        }

        Schema::create('retention_print_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->default('');
            $table->text('company_address')->nullable();
            $table->string('company_contact')->nullable();
            $table->string('company_email')->nullable();
            $table->string('default_noted_by')->nullable();
            $table->string('default_operations_manager_name')->nullable();
            $table->string('employee_signature_label')->default('Employee Signature over Printed Name');
            $table->string('operations_manager_signature_label')->default('Operations Manager Signature over Printed Name');
            $table->string('paper_size', 20)->default('A4');
            $table->string('orientation', 20)->default('portrait');
            $table->decimal('margin_top', 5, 2)->default(10);
            $table->decimal('margin_right', 5, 2)->default(10);
            $table->decimal('margin_bottom', 5, 2)->default(10);
            $table->decimal('margin_left', 5, 2)->default(10);
            $table->boolean('show_logo')->default(true);
            $table->boolean('auto_print')->default(false);
            $table->boolean('show_signature_lines')->default(true);
            $table->text('footer_notes')->nullable();
            $table->string('header_alignment', 20)->default('center');
            $table->unsignedInteger('created_by')->nullable()->index('rps_created_by_idx');
            $table->unsignedInteger('updated_by')->nullable()->index('rps_updated_by_idx');
            $table->timestamps();
        });
    }

    private function backfillExistingRetentionSettings(): void
    {
        if (
            !Schema::hasTable('employee_retention_settings')
            || !Schema::hasTable('employee_retention_requests')
            || !Schema::hasColumn('employee_retention_settings', 'retention_request_id')
        ) {
            return;
        }

        $settings = DB::table('employee_retention_settings as rs')
            ->leftJoin('employee_retention_requests as rr', 'rr.approved_setting_id', '=', 'rs.id')
            ->leftJoin('employee as e', 'e.id', '=', 'rs.employee_id')
            ->leftJoin('comoffice as d', 'd.id', '=', 'e.dept')
            ->leftJoin('emposition as p', 'p.id', '=', 'e.empos')
            ->whereNull('rs.retention_request_id')
            ->whereNull('rr.id')
            ->orderBy('rs.id')
            ->get([
                'rs.id',
                'rs.employee_id',
                'rs.deduction_amount',
                'rs.deduction_type',
                'rs.status',
                'rs.started_at',
                'rs.created_by',
                'rs.created_at',
                'e.ecode',
                'e.fname',
                'e.mname',
                'e.lname',
                'e.entrydate',
                'e.dateperma',
                'e.dateeffect',
                'e.designation',
                'd.name as department_name',
                'p.title as position_title',
            ]);

        foreach ($settings as $setting) {
            $year = $this->referenceYear($setting->started_at ?? $setting->created_at);
            $referenceNo = $this->nextReferenceNo($year);
            $now = now();
            $status = (string) $setting->status === 'active' ? 'approved' : 'cancelled';
            $employeeName = trim(collect([$setting->fname, $setting->mname, $setting->lname])->filter()->implode(' '));
            $dateHired = $this->dateOnly($setting->entrydate ?? $setting->dateperma ?? $setting->dateeffect ?? null);

            $requestId = DB::table('employee_retention_requests')->insertGetId([
                'reference_no' => $referenceNo,
                'employee_id' => (int) $setting->employee_id,
                'approved_setting_id' => (int) $setting->id,
                'requested_by_user_id' => $setting->created_by ? (int) $setting->created_by : null,
                'deduction_amount' => round((float) $setting->deduction_amount, 2),
                'total_amount' => null,
                'deduction_type' => $setting->deduction_type ?: 'fixed_amount',
                'mode_of_payment' => 'payroll_deduction',
                'payment_schedule' => 'Every payroll period',
                'start_month' => $setting->started_at ? (int) date('m', strtotime((string) $setting->started_at)) : null,
                'start_year' => $setting->started_at ? (int) date('Y', strtotime((string) $setting->started_at)) : null,
                'start_pay_period' => null,
                'purpose' => 'Migrated from legacy retention workflow',
                'status' => $status,
                'employee_approved_at' => $status === 'approved' ? ($setting->started_at ?? $now) : null,
                'employee_rejected_at' => null,
                'employee_rejection_reason' => null,
                'employee_approval_user_id' => null,
                'employee_approval_ip' => null,
                'employee_approval_user_agent' => null,
                'employee_approval_statement' => $status === 'approved' ? 'Legacy active retention setting migrated as approved.' : null,
                'cancelled_by_user_id' => null,
                'cancelled_at' => $status === 'cancelled' ? $now : null,
                'cancelled_reason' => $status === 'cancelled' ? 'Legacy inactive retention setting migrated as cancelled.' : null,
                'completed_at' => null,
                'company_name_snapshot' => config('app.company_name'),
                'company_address_snapshot' => config('app.company_address'),
                'company_contact_snapshot' => null,
                'company_email_snapshot' => null,
                'employee_name_snapshot' => $employeeName ?: null,
                'employee_code_snapshot' => $setting->ecode ?: null,
                'department_snapshot' => $setting->department_name ?: null,
                'position_snapshot' => $setting->position_title ?: ($setting->designation ?: null),
                'date_hired_snapshot' => $dateHired,
                'noted_by_snapshot' => null,
                'operations_manager_snapshot' => null,
                'created_at' => $setting->created_at ?? $now,
                'updated_at' => $now,
            ]);

            DB::table('employee_retention_settings')
                ->where('id', (int) $setting->id)
                ->update([
                    'retention_request_id' => $requestId,
                    'updated_at' => $now,
                ]);

            DB::table('employee_retention_request_histories')->insert([
                'employee_retention_request_id' => $requestId,
                'employee_id' => (int) $setting->employee_id,
                'action' => 'migrated',
                'description' => sprintf(
                    'Migrated legacy retention setting: setting_id=%d, status=%s, deduction_amount=%s.',
                    (int) $setting->id,
                    (string) $setting->status,
                    number_format((float) $setting->deduction_amount, 2, '.', '')
                ),
                'old_values' => null,
                'new_values' => json_encode(['setting_id' => (int) $setting->id, 'request_id' => $requestId]),
                'actor_user_id' => null,
                'ip_address' => null,
                'user_agent' => null,
                'created_at' => $now,
            ]);
        }
    }

    private function nextReferenceNo(int $year): string
    {
        $sequence = DB::table('document_sequences')
            ->where('document_type', 'ATD')
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if (!$sequence) {
            DB::table('document_sequences')->insert([
                'document_type' => 'ATD',
                'year' => $year,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('document_sequences')
                ->where('document_type', 'ATD')
                ->where('year', $year)
                ->lockForUpdate()
                ->first();
        }

        $nextNumber = ((int) $sequence->last_number) + 1;

        DB::table('document_sequences')
            ->where('id', (int) $sequence->id)
            ->update([
                'last_number' => $nextNumber,
                'updated_at' => now(),
            ]);

        return sprintf('ATD-%04d-%06d', $year, $nextNumber);
    }

    private function referenceYear($value): int
    {
        if (!$value) {
            return (int) date('Y');
        }

        $timestamp = strtotime((string) $value);

        return $timestamp ? (int) date('Y', $timestamp) : (int) date('Y');
    }

    private function dateOnly($value): ?string
    {
        if (!$value || $value === '0000-00-00') {
            return null;
        }

        $timestamp = strtotime((string) $value);

        return $timestamp ? date('Y-m-d', $timestamp) : null;
    }
};
