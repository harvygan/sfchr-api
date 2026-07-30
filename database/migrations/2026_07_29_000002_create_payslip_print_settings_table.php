<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payslip_print_settings')) {
            return;
        }

        Schema::create('payslip_print_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->default('A&D GROUP INCORPORATED');
            $table->string('company_address', 500)->nullable()->default('Buenavista, Santiago City');
            $table->string('copy_label', 80)->nullable()->default('OFFICE COPY');
            $table->string('support_email')->nullable()->default('hrsupport@adgi.ph');
            $table->boolean('show_logo')->default(true);
            $table->string('logo_path')->nullable()->default('images/company-logo/dgi logo.png');
            $table->string('prepared_by_name')->nullable()->default('MA. SOCORRO G. SOBERANO, RPm');
            $table->string('prepared_by_position')->nullable()->default('HR/Payroll - Team Lead');
            $table->string('approved_by_name')->nullable()->default('ATTY. ALYSSA DANICA L. TAN, CPA');
            $table->string('approved_by_position')->nullable()->default('ADGI CHO - Managing Director');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslip_print_settings');
    }
};
