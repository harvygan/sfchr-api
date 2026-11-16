<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Mobile\Services\EmployeePortal\EmployeeContextResolver;
use App\Models\EmployeeModel;
use App\Models\UserManagement\UserModel;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmployeeContextResolverTest extends TestCase
{
    public function test_resolves_the_models_and_token_bound_by_mobile_authentication(): void
    {
        [$request, $user, $employee] = $this->authenticatedRequest();
        $resolver = new EmployeeContextResolver();

        self::assertSame($user, $resolver->requireUser($request));
        self::assertSame($employee, $resolver->requireEmployee($request));
        self::assertSame(73, $resolver->tokenId($request));
    }

    public function test_numeric_string_employee_linkage_matches_the_existing_integer_comparison(): void
    {
        [$request, $user, $employee] = $this->authenticatedRequest();
        $user->setAttribute('employee_id', '00041');
        $request->attributes->set('mobile_user', $user);

        self::assertSame($employee, (new EmployeeContextResolver())->requireEmployee($request));
    }
    #[DataProvider('missingAttributes')]
    public function test_missing_mobile_context_attributes_are_rejected(string $attribute): void
    {
        [$request] = $this->authenticatedRequest();
        $request->attributes->remove($attribute);

        $this->expectException(AuthenticationException::class);
        (new EmployeeContextResolver())->requireEmployee($request);
    }

    public static function missingAttributes(): array
    {
        return [
            'user' => ['mobile_user'],
            'employee' => ['mobile_employee'],
            'token' => ['mobile_token_id'],
        ];
    }

    #[DataProvider('incorrectAttributes')]
    public function test_incorrect_context_types_are_rejected(string $attribute, mixed $value): void
    {
        [$request] = $this->authenticatedRequest();
        $request->attributes->set($attribute, $value);

        $this->expectException(AuthenticationException::class);
        (new EmployeeContextResolver())->requireEmployee($request);
    }

    public static function incorrectAttributes(): array
    {
        return [
            'user type' => ['mobile_user', new \stdClass()],
            'employee type' => ['mobile_employee', new \stdClass()],
            'token type' => ['mobile_token_id', '73'],
        ];
    }

    public function test_unlinked_or_inconsistently_linked_employee_is_rejected(): void
    {
        [$request] = $this->authenticatedRequest();
        $employee = $request->attributes->get('mobile_employee');
        $employee->setAttribute('id', 74);

        $this->expectException(AuthenticationException::class);
        (new EmployeeContextResolver())->requireUser($request);
    }

    public function test_nonpositive_link_and_token_identifiers_are_rejected(): void
    {
        [$request, $user, $employee] = $this->authenticatedRequest();
        $user->setAttribute('employee_id', 0);
        $request->attributes->set('mobile_user', $user);

        try {
            (new EmployeeContextResolver())->requireEmployee($request);
            self::fail('Expected malformed employee linkage to be rejected.');
        } catch (AuthenticationException) {
            self::assertTrue(true);
        }

        $user->setAttribute('employee_id', 41);
        $employee->setAttribute('id', 41);
        $request->attributes->set('mobile_employee', $employee);
        $request->attributes->set('mobile_token_id', 0);

        $this->expectException(AuthenticationException::class);
        (new EmployeeContextResolver())->tokenId($request);
    }

    public function test_forged_request_selectors_cannot_override_the_bound_employee(): void
    {
        [$request, , $employee] = $this->authenticatedRequest();
        foreach (['employee_id', 'emid', 'ecode', 'dtrid', 'user_id', 'username'] as $key) {
            $request->query->set($key, 'forged-'.$key);
            $request->request->set($key, 'forged-'.$key);
        }

        self::assertSame($employee, (new EmployeeContextResolver())->requireEmployee($request));
    }

    public function test_resolver_does_not_use_mobile_api_selector_fallbacks(): void
    {
        $sourcePath = dirname(__DIR__, 3).'/app/Http/Mobile/Services/EmployeePortal/EmployeeContextResolver.php';
        $source = file_get_contents($sourcePath);

        self::assertIsString($source);
        self::assertStringNotContainsString('MobileApiService::resolve', $source);
        self::assertStringNotContainsString('$request->input(', $source);
        self::assertStringNotContainsString('$request->query(', $source);
    }

    private function authenticatedRequest(int $employeeId = 41): array
    {
        $user = new UserModel();
        $user->setAttribute('employee_id', $employeeId);
        $employee = new EmployeeModel();
        $employee->setAttribute('id', $employeeId);
        $request = Request::create('/api/me/payslips?employee_id=999');
        $request->attributes->set('mobile_user', $user);
        $request->attributes->set('mobile_employee', $employee);
        $request->attributes->set('mobile_token_id', 73);

        return [$request, $user, $employee];
    }
}