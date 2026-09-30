<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class AuthorizationContextUiContractTest extends TestCase
{
    public function test_ribbon_and_role_ui_use_context_not_literal_employee_role_directives(): void
    {
        $root = dirname(__DIR__, 2);
        $parent = file_get_contents($root.'/resources/views/shared/ribbon-parent.blade.php');
        $sub = file_get_contents($root.'/resources/views/shared/ribbon-sub.blade.php');
        $roleUi = file_get_contents($root.'/resources/views/pages/setup/userlevel/index.blade.php');

        $this->assertStringNotContainsString("@hasrole('employee')", $parent.$sub);
        $this->assertStringNotContainsString("@unlessrole('employee')", $parent.$sub);
        $this->assertStringContainsString('$isEmployeeContext', $parent.$sub);
        $this->assertStringContainsString('Employee Pages role', $roleUi);
        $this->assertStringContainsString('confirm_context_change', $roleUi);
    }

    public function test_shared_ajax_handler_distinguishes_authorization_and_readiness_failures(): void
    {
        $root = dirname(__DIR__, 2);
        $utils = file_get_contents($root.'/public/assets/js/custom/utils.js');

        $this->assertStringContainsString('xhr.status === 403', $utils);
        $this->assertStringContainsString('not configured for this application area', $utils);
        $this->assertStringContainsString('xhr.status === 503', $utils);
        $this->assertStringContainsString('temporarily unavailable while access configuration is being completed', $utils);
        $this->assertStringContainsString('An unexpected error occurred. Please try again later.', $utils);
    }

    public function test_transition_ui_exposes_unresolved_integrity_without_defaulting_to_backoffice(): void
    {
        $root = dirname(__DIR__, 2);
        $userLevel = file_get_contents($root.'/public/js/setup/userlevel.js');
        $username = file_get_contents($root.'/public/js/setup/username.js');
        $forbidden = file_get_contents($root.'/resources/views/errors/authorization-context.blade.php');
        $unavailable = file_get_contents($root.'/resources/views/errors/authorization-unavailable.blade.php');

        $this->assertStringContainsString('Unresolved', $userLevel);
        $this->assertStringContainsString('unresolved_permissions', $userLevel);
        $this->assertStringContainsString('Unresolved', $username);
        $this->assertStringContainsString('userModalSubmit', $username);
        $this->assertStringContainsString('{{ $message }}', $forbidden);
        $this->assertStringContainsString('{{ $message }}', $unavailable);
    }

    public function test_role_permission_ui_uses_fname_for_human_readable_permission_labels(): void
    {
        $userLevel = file_get_contents(dirname(__DIR__, 2).'/public/js/setup/userlevel.js');

        $this->assertStringContainsString('p.fname || p.name', $userLevel);
        $this->assertStringContainsString('p.fname || p.sub_name || p.name || p.group', $userLevel);
    }
}
