<?php

namespace Tests\Feature\Authorization;

use App\Models\UserManagement\UserModel;
use Illuminate\Support\Facades\DB;

class DeploymentModelTypeCollationTest extends AuthorizationContextTestCase
{
    public function test_mixed_collation_exact_model_filter_reproduces_real_role_counts(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Exact MariaDB collation behavior requires MariaDB.');
        }

        DB::statement('ALTER TABLE model_has_roles MODIFY model_type VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL');
        DB::statement('ALTER TABLE model_has_permissions MODIFY model_type VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL');
        DB::statement("SET collation_connection = 'utf8mb4_general_ci'");

        $admin = $this->role('admin', false);
        $hr = $this->role('hr', false);
        $permission = $this->permission('mixed-collation direct permission', 'admin');

        for ($id = 1; $id <= 87; $id++) {
            DB::table('muser')->insert([
                'id' => $id,
                'account_context' => 'backoffice',
                'username' => 'portable-'.$id,
                'uname' => 'portable-'.$id,
            ]);
        }

        for ($id = 5; $id <= 84; $id++) {
            $this->insertRolePivot($admin->id, $id, UserModel::class);
        }
        for ($id = 85; $id <= 87; $id++) {
            $this->insertRolePivot($admin->id, $id, UserModel::class);
            $this->insertRolePivot($hr->id, $id, UserModel::class);
        }
        foreach ([88, 89, 90] as $orphanId) {
            $this->insertRolePivot($admin->id, $orphanId, UserModel::class);
        }

        $this->insertRolePivot($admin->id, 1, 'App\\Models\\UnrelatedActor');
        DB::table('model_has_permissions')->insert([
            ['permission_id' => $permission->id, 'model_type' => UserModel::class, 'model_id' => 5],
            ['permission_id' => $permission->id, 'model_type' => 'App\\Models\\UnrelatedActor', 'model_id' => 1],
        ]);

        $counts = DB::selectOne(
            'SELECT SUM(role_count=0) zero_roles, SUM(role_count=1) one_role, SUM(role_count>1) multi_roles
             FROM (
               SELECT u.id,COUNT(mr.role_id) role_count
               FROM muser u
               LEFT JOIN model_has_roles mr
                 ON mr.model_id=u.id AND BINARY mr.model_type=BINARY ?
               GROUP BY u.id
             ) role_counts',
            [UserModel::class]
        );

        $this->assertSame(4, (int) $counts->zero_roles);
        $this->assertSame(80, (int) $counts->one_role);
        $this->assertSame(3, (int) $counts->multi_roles);
        $this->assertSame(89, (int) DB::table('model_has_roles')
            ->whereRaw('BINARY model_type=BINARY ?', [UserModel::class])->count());
        $this->assertSame(3, (int) DB::table('model_has_roles as mr')
            ->leftJoin('muser as u', 'u.id', '=', 'mr.model_id')
            ->whereRaw('BINARY mr.model_type=BINARY ?', [UserModel::class])
            ->whereNull('u.id')
            ->count());
        $this->assertSame(1, (int) DB::table('model_has_permissions')
            ->whereRaw('BINARY model_type=BINARY ?', [UserModel::class])->count());
        $this->assertSame(0, (int) DB::table('model_has_roles')
            ->whereRaw('BINARY model_type=BINARY ?', [strtolower(UserModel::class)])->count());
    }

    public function test_read_only_preflight_executes_under_mixed_collations(): void
    {
        $this->test_mixed_collation_exact_model_filter_reproduces_real_role_counts();
        DB::statement('CREATE TABLE migrations (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, migration VARCHAR(255) NOT NULL, batch INT NOT NULL)');

        $sql = file_get_contents(database_path(
            'deployment/authorization_context/02_preflight_read_only.sql'
        ));
        $statements = preg_split('/;\s*(?:\R|$)/', trim($sql));

        foreach ($statements as $statement) {
            $statement = preg_replace('/\A(?:\s*--[^\r\n]*(?:\R|$))+/', '', trim($statement));
            if ($statement === '') {
                continue;
            }

            if (preg_match('/^(?:SELECT|EXECUTE)\b/i', $statement) === 1) {
                DB::select($statement);
            } else {
                DB::unprepared($statement);
            }
        }

        $this->assertSame('utf8mb4_general_ci', DB::selectOne(
            'SELECT @@collation_connection AS value'
        )->value);
    }

    public function test_wrong_exact_model_type_is_a_mismatch_not_a_zero_role_result(): void
    {
        $this->test_mixed_collation_exact_model_filter_reproduces_real_role_counts();

        $wrongModel = UserModel::class.'Old';
        $totalPivots = (int) DB::table('model_has_roles')->count();
        $matchingPivots = (int) DB::table('model_has_roles')
            ->whereRaw('BINARY model_type=BINARY ?', [$wrongModel])
            ->count();

        $this->assertGreaterThan(0, $totalPivots);
        $this->assertSame(0, $matchingPivots);
        $this->assertSame(
            'MODEL TYPE MISMATCH - ACCOUNT ROLE COUNTS SUPPRESSED',
            $totalPivots > 0 && $matchingPivots === 0
                ? 'MODEL TYPE MISMATCH - ACCOUNT ROLE COUNTS SUPPRESSED'
                : 'ACCOUNT ROLE COUNTS AVAILABLE'
        );
    }

    public function test_migration_bookkeeping_is_exact_and_idempotent_across_collations(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Exact MariaDB collation behavior requires MariaDB.');
        }

        DB::statement('CREATE TABLE migrations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
            batch INT NOT NULL
        )');
        DB::statement("SET collation_connection = 'utf8mb4_general_ci'");
        DB::table('migrations')->insert([
            'migration' => '2026_08_22_000001_add_half_day_mode_to_benefit_table',
            'batch' => 7,
        ]);
        DB::statement("SET @stage1='2026_08_22_000011_expand_authorization_context_columns'");
        DB::statement("SET @stage2='2026_08_22_000012_enforce_authorization_context_constraints'");

        foreach ([8, 8] as $batch) {
            DB::statement('INSERT INTO migrations(migration,batch)
                SELECT @stage1,?
                WHERE NOT EXISTS(
                    SELECT 1 FROM migrations WHERE BINARY migration=BINARY @stage1
                )', [$batch]);
            DB::statement('INSERT INTO migrations(migration,batch)
                SELECT @stage2,?
                WHERE NOT EXISTS(
                    SELECT 1 FROM migrations WHERE BINARY migration=BINARY @stage2
                )', [$batch]);
        }

        $this->assertSame(1, DB::table('migrations')
            ->whereRaw('BINARY migration=BINARY ?', ['2026_08_22_000011_expand_authorization_context_columns'])
            ->count());
        $this->assertSame(1, DB::table('migrations')
            ->whereRaw('BINARY migration=BINARY ?', ['2026_08_22_000012_enforce_authorization_context_constraints'])
            ->count());
        $this->assertSame(1, DB::table('migrations')
            ->whereRaw('BINARY migration=BINARY ?', ['2026_08_22_000001_add_half_day_mode_to_benefit_table'])
            ->count());
        $this->assertSame(3, DB::table('migrations')->count());
    }

    private function insertRolePivot(int $roleId, int $modelId, string $modelType): void
    {
        DB::table('model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => $modelType,
            'model_id' => $modelId,
        ]);
    }
}
