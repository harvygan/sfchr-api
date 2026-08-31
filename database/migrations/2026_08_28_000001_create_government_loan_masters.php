<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('government_loan_agencies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->boolean('active')->default(true)->index();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('government_loan_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('government_loan_agency_id')->constrained('government_loan_agencies')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('active')->default(true)->index();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->timestamps();
            $table->unique(['government_loan_agency_id', 'code'], 'gl_type_agency_code_unique');
        });

        $now = now();
        foreach ([
            ['code' => 'SSS', 'name' => 'Social Security System', 'display_order' => 10],
            ['code' => 'PAGIBIG', 'name' => 'Pag-IBIG Fund', 'display_order' => 20],
        ] as $agency) {
            DB::table('government_loan_agencies')->updateOrInsert(
                ['code' => $agency['code']],
                $agency + ['active' => true, 'created_at' => $now, 'updated_at' => $now]
            );
        }

        $agencies = DB::table('government_loan_agencies')->whereIn('code', ['SSS', 'PAGIBIG'])->pluck('id', 'code');
        foreach ([
            ['agency' => 'SSS', 'code' => 'SALARY', 'name' => 'Salary Loan', 'display_order' => 10],
            ['agency' => 'SSS', 'code' => 'CALAMITY', 'name' => 'Calamity Loan', 'display_order' => 20],
            ['agency' => 'PAGIBIG', 'code' => 'MPL', 'name' => 'Multi-Purpose Loan', 'display_order' => 10],
            ['agency' => 'PAGIBIG', 'code' => 'CALAMITY', 'name' => 'Calamity Loan', 'display_order' => 20],
        ] as $type) {
            DB::table('government_loan_types')->updateOrInsert(
                ['government_loan_agency_id' => $agencies[$type['agency']], 'code' => $type['code']],
                ['name' => $type['name'], 'description' => null, 'active' => true, 'display_order' => $type['display_order'], 'created_at' => $now, 'updated_at' => $now]
            );
        }

        foreach ($this->permissions() as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name'], 'guard_name' => 'web'],
                $permission + ['guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]
            );
        }
        Cache::forget('spatie.permission.cache');
    }

    public function down(): void
    {
        Schema::dropIfExists('government_loan_types');
        Schema::dropIfExists('government_loan_agencies');
        DB::table('permissions')
            ->where('guard_name', 'web')
            ->whereIn('name', array_column($this->permissions(), 'name'))
            ->delete();
        Cache::forget('spatie.permission.cache');
    }

    private function permissions(): array
    {
        return [
            ['name' => 'employee government loan filing', 'fname' => 'Government Loan Filing', 'sub_name' => 'Government Loan', 'group' => 'filling', 'sub_group' => 'Page', 'permission_context' => 'employee'],
            ['name' => 'employee government loan view', 'fname' => 'Government Loans', 'sub_name' => 'Government Loan', 'group' => 'others', 'sub_group' => 'Page', 'permission_context' => 'employee'],
            ['name' => 'employee government loan approvals view', 'fname' => 'Government Loan Requests', 'sub_name' => 'Government Loan', 'group' => 'approval', 'sub_group' => 'Page', 'permission_context' => 'employee'],
            ['name' => 'employee government loan approvals approve', 'fname' => 'Approve Government Loan', 'sub_name' => 'Government Loan', 'group' => 'approval', 'sub_group' => 'Permission', 'permission_context' => 'employee'],
            ['name' => 'employee government loan approvals reject', 'fname' => 'Reject Government Loan', 'sub_name' => 'Government Loan', 'group' => 'approval', 'sub_group' => 'Permission', 'permission_context' => 'employee'],
            ['name' => 'transaction government loan manage', 'fname' => 'Government Loans', 'sub_name' => 'Government Loan', 'group' => 'transaction', 'sub_group' => 'Page', 'permission_context' => 'admin'],
        ];
    }
};
