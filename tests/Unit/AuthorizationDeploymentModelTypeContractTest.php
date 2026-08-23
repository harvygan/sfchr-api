<?php

namespace Tests\Unit;

use App\Models\UserManagement\UserModel;
use Tests\TestCase;

class AuthorizationDeploymentModelTypeContractTest extends TestCase
{
    private const SQL_FILES_WITH_MODEL_TYPE_FILTERS = [
        '02_preflight_read_only.sql',
        '04_deterministic_backfill.sql',
        '06_verify_backfill.sql',
        '07_enforce_constraints.sql',
        '11_authorization_context_one_run_mariadb.sql',
    ];

    public function test_application_and_sql_package_use_the_exact_spatie_user_model_type(): void
    {
        $this->assertSame('App\\Models\\UserManagement\\UserModel', UserModel::class);
        $this->assertSame(UserModel::class, config('auth.providers.users.model'));
        $this->assertSame(UserModel::class, (new UserModel())->getMorphClass());

        foreach (array_slice(self::SQL_FILES_WITH_MODEL_TYPE_FILTERS, 0, -1) as $filename) {
            $sql = file_get_contents(database_path('deployment/authorization_context/'.$filename));

            $this->assertStringContainsString(
                "SET @muser_model='App\\\\Models\\\\UserManagement\\\\UserModel'",
                $sql,
                $filename
            );
        }

        $oneRun = file_get_contents(database_path(
            'deployment/authorization_context/11_authorization_context_one_run_mariadb.sql'
        ));
        $this->assertStringContainsString(
            "SET @auth_ctx_user_model = 'App\\\\Models\\\\UserManagement\\\\UserModel'",
            $oneRun
        );
    }

    public function test_all_deployment_model_type_equalities_are_byte_exact(): void
    {
        foreach (self::SQL_FILES_WITH_MODEL_TYPE_FILTERS as $filename) {
            $sql = file_get_contents(database_path('deployment/authorization_context/'.$filename));

            $this->assertDoesNotMatchRegularExpression(
                '/\bmodel_type\s*=\s*@(?:muser_model|auth_ctx_user_model)\b/i',
                $sql,
                $filename
            );
            $this->assertDoesNotMatchRegularExpression(
                '/\bmodel_type\s*=\s*\'App\\\\\\\\Models\\\\\\\\UserManagement\\\\\\\\UserModel\'/i',
                $sql,
                $filename
            );

            foreach (preg_split('/\R/', $sql) as $line) {
                if (preg_match('/model_type\s*=/i', $line) === 1) {
                    $this->assertStringContainsString('BINARY', $line, $filename.': '.$line);
                }
            }
        }
    }

    public function test_preflight_and_one_run_protect_against_a_wrong_model_type(): void
    {
        $preflight = file_get_contents(database_path(
            'deployment/authorization_context/02_preflight_read_only.sql'
        ));
        $this->assertStringContainsString('MODEL TYPE MISMATCH - ACCOUNT ROLE COUNTS SUPPRESSED', $preflight);
        $this->assertStringContainsString('ACCOUNT_ROLE_COUNTS_SUPPRESSED', $preflight);
        $this->assertStringContainsString('ROLE_PIVOT_MODEL_TYPE', $preflight);
        $this->assertStringContainsString('DIRECT_PERMISSION_MODEL_TYPE', $preflight);

        $oneRun = file_get_contents(database_path(
            'deployment/authorization_context/11_authorization_context_one_run_mariadb.sql'
        ));
        $this->assertStringContainsString('auth_ctx_require_user_model_type', $oneRun);
        $this->assertStringContainsString('MODEL TYPE MISMATCH:', $oneRun);
        $this->assertLessThan(
            strpos($oneRun, "SELECT 'PHASE 1 - STAGE 1 EXPANSION'"),
            strpos($oneRun, 'CALL auth_ctx_require_user_model_type()')
        );
    }

    public function test_deployment_bookkeeping_and_string_parameters_are_collation_independent(): void
    {
        $expand = file_get_contents(database_path('deployment/authorization_context/03_expand_schema.sql'));
        $enforce = file_get_contents(database_path('deployment/authorization_context/07_enforce_constraints.sql'));
        $rollback = file_get_contents(database_path('deployment/authorization_context/09_rollback_constraints.sql'));
        $oneRun = file_get_contents(database_path(
            'deployment/authorization_context/11_authorization_context_one_run_mariadb.sql'
        ));

        $this->assertStringContainsString(
            'BINARY migration=BINARY @expand_migration',
            $expand
        );
        $this->assertStringContainsString(
            'BINARY migration=BINARY @enforce_migration',
            $enforce
        );
        $this->assertStringContainsString(
            'BINARY migration=BINARY @enforce_migration',
            $rollback
        );
        $this->assertStringContainsString(
            'BINARY migration = BINARY @auth_ctx_stage1_migration',
            $oneRun
        );
        $this->assertStringContainsString(
            'BINARY migration = BINARY @auth_ctx_stage2_migration',
            $oneRun
        );
        $this->assertStringContainsString(
            'BINARY TABLE_NAME = BINARY p_table',
            $oneRun
        );
        $this->assertStringContainsString(
            'BINARY INDEX_NAME = BINARY p_index',
            $oneRun
        );

        foreach ([$expand, $enforce, $rollback, $oneRun] as $sql) {
            $this->assertDoesNotMatchRegularExpression(
                '/\bmigration\s*=\s*@(?!auth_ctx_deployment_batch)/i',
                $sql
            );
        }

        $this->assertStringNotContainsString(
            '2026_08_22_000001_add_half_day_mode_to_benefit_table',
            $oneRun
        );
    }

    public function test_one_run_uses_a_direct_fail_closed_assertion_instead_of_preparing_signal(): void
    {
        $oneRun = file_get_contents(database_path(
            'deployment/authorization_context/11_authorization_context_one_run_mariadb.sql'
        ));

        $this->assertStringContainsString('CREATE PROCEDURE auth_ctx_assert_deployment_result(', $oneRun);
        $this->assertStringContainsString('IF COALESCE(p_enforcement_ready, 0) <> 1 THEN', $oneRun);
        $this->assertStringContainsString('IF COALESCE(p_final_ready, 0) <> 1 THEN', $oneRun);
        $this->assertStringContainsString(
            'CALL auth_ctx_assert_deployment_result(',
            $oneRun
        );
        $this->assertStringContainsString(
            'Authorization contexts remain unresolved; Stage 1 completed and Stage 2 was not applied.',
            $oneRun
        );
        $this->assertStringContainsString(
            'Stage 2 did not reach the approved final schema; inspect the reported state.',
            $oneRun
        );
        $this->assertStringNotContainsString('@auth_ctx_stop_sql', $oneRun);
        $this->assertStringNotContainsString('auth_ctx_stop_stmt', $oneRun);
        $this->assertDoesNotMatchRegularExpression(
            '/PREPARE\s+\w+\s+FROM\s+[^;]*SIGNAL/is',
            $oneRun
        );
    }
}
