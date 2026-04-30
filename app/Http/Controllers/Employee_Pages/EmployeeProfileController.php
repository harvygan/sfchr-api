<?php

declare(strict_types=1);

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeInformationModel;
use App\Models\EmployeeModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmployeeProfileController extends Controller
{
    public function __construct()
    {
        $this->middleware(['role:employee']);
    }

    public function updatePhoto(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'profile_photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $employee = $this->currentEmployee();
        $employeeInfo = EmployeeInformationModel::query()->firstOrNew(['id' => $employee->id]);

        $employeeInfo->image = $this->storeEmployeePhoto(
            file: $validated['profile_photo'],
            employeeCode: (string) ($employee->ecode ?? $employee->id),
            existingPath: $employeeInfo->image
        );
        $employeeInfo->save();

        return response()->json([
            'status' => true,
            'message' => 'Profile photo updated successfully.',
            'photo_url' => $employeeInfo->photo_url,
        ]);
    }

    private function currentEmployee(): EmployeeModel
    {
        $user = Auth::user();
        abort_unless($user, 401);

        if (!empty($user->employee_id)) {
            $employee = EmployeeModel::query()->find($user->employee_id);
            if ($employee) {
                return $employee;
            }
        }

        foreach (array_filter([$user->username ?? null, $user->uname ?? null, $user->fullname ?? null]) as $accountName) {
            $employee = EmployeeModel::query()->where('accname', $accountName)->first();
            if ($employee) {
                return $employee;
            }
        }

        abort(403, 'Authenticated user is not linked to an employee record.');
    }

    private function storeEmployeePhoto(
        \Illuminate\Http\UploadedFile $file,
        string $employeeCode,
        ?string $existingPath = null
    ): string {
        if ($existingPath && Storage::disk('public')->exists($existingPath)) {
            Storage::disk('public')->delete($existingPath);
        }

        $filename = sprintf(
            '%s-%s.%s',
            Str::slug($employeeCode ?: 'employee-photo'),
            now()->format('YmdHis'),
            $file->getClientOriginalExtension()
        );

        return $file->storeAs('employee-photos', $filename, 'public');
    }
}
