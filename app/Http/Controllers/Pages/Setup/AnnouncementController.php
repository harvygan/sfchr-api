<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Services\System\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AnnouncementController extends Controller
{
    private const MODULE_KEY = 'announcement_management';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        return view('pages.setup.announcements.index');
    }

    public function employees(): JsonResponse
    {
        $employees = EmployeeModel::query()
            ->with(['department:id,name', 'branchDetail:id,name'])
            ->select(['id', 'fname', 'mname', 'lname', 'ecode', 'branch', 'dept'])
            ->orderBy('lname')
            ->orderBy('fname')
            ->get()
            ->map(function (EmployeeModel $employee) {
                return [
                    'id' => $employee->id,
                    'text' => trim($employee->full_name . ($employee->ecode ? ' (' . $employee->ecode . ')' : '')),
                    'ecode' => (string) ($employee->ecode ?? ''),
                    'name' => $employee->full_name,
                    'branch_id' => $employee->branch,
                    'branch_name' => $employee->branchDetail?->name,
                    'department_id' => $employee->dept,
                    'department_name' => $employee->department?->name,
                ];
            });

        $branches = ComBranch::query()
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get()
            ->map(fn (ComBranch $branch) => [
                'id' => (int) $branch->id,
                'name' => (string) $branch->name,
            ]);

        $departments = DepartmentModel::query()
            ->select(['id', 'name'])
            ->orderBy('name')
            ->get()
            ->map(fn (DepartmentModel $department) => [
                'id' => (int) $department->id,
                'name' => (string) $department->name,
            ]);

        return response()->json([
            'status' => true,
            'data' => [
                'employees' => $employees,
                'branches' => $branches,
                'departments' => $departments,
            ],
        ]);
    }

    public function load(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'digits:4'],
        ]);

        $announcements = Announcement::query()
            ->with('postedBy')
            ->when(isset($validated['month']), fn ($query) => $query->whereMonth('posted_at', (int) $validated['month']))
            ->when(isset($validated['year']), fn ($query) => $query->whereYear('posted_at', (int) $validated['year']))
            ->latest('posted_at')
            ->latest('id')
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'announcements' => $announcements->map(fn (Announcement $announcement) => $this->transformAnnouncement($announcement)),
            ],
        ]);
    }

    public function attachment(int $announcement, int $attachment)
    {
        $announcement = Announcement::query()->findOrFail($announcement);

        $item = $this->setupAttachmentItems($announcement)[$attachment] ?? null;
        abort_if(! $item || empty($item['path']), 404);

        $path = $this->normalizePublicStoragePath($item['path']);

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return redirect()->away($item['url']);
        }

        abort_if(str_starts_with($path, '/'), 404);
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, $item['name'] ?? basename($path));
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $uploadErrors = $this->attachmentUploadErrors($request);

            if ($uploadErrors !== []) {
                throw ValidationException::withMessages($uploadErrors);
            }

            $validated = $request->validate([
                'title' => ['required', 'string', 'max:180'],
                'description' => ['required', 'string', 'max:10000'],
                'posted_at' => ['nullable', 'date'],
                'is_active' => ['required', 'boolean'],
                'employee_ids' => ['nullable', 'array'],
                'employee_ids.*' => ['integer', 'exists:employee,id'],
                'attachments' => ['nullable', 'array'],
                'attachments.*' => ['file', 'max:102400'],
            ]);

            $attachmentPaths = $this->storeAttachments($request);

            Announcement::create([
                'title' => $validated['title'],
                'description' => $validated['description'],
                'images' => $attachmentPaths,
                'target_employee_ids' => $this->normalizeTargetEmployeeIds($validated['employee_ids'] ?? []),
                'posted_by' => auth()->id(),
                'posted_at' => $this->normalizePostedAt($validated['posted_at'] ?? null),
                'is_active' => (bool) $validated['is_active'],
            ]);

            $this->logActivity('create', 'Created announcement: ' . $validated['title'] . '.');

            return response()->json([
                'status' => true,
                'message' => 'Announcement posted successfully.',
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to save announcement.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request): JsonResponse
    {
        try {
            $uploadErrors = $this->attachmentUploadErrors($request);

            if ($uploadErrors !== []) {
                throw ValidationException::withMessages($uploadErrors);
            }

            $validated = $request->validate([
                'id' => ['required', 'integer', 'exists:announcements,id'],
                'title' => ['required', 'string', 'max:180'],
                'description' => ['required', 'string', 'max:10000'],
                'posted_at' => ['nullable', 'date'],
                'is_active' => ['required', 'boolean'],
                'employee_ids' => ['nullable', 'array'],
                'employee_ids.*' => ['integer', 'exists:employee,id'],
                'attachments' => ['nullable', 'array'],
                'attachments.*' => ['file', 'max:102400'],
            ]);

            $announcement = Announcement::findOrFail((int) $validated['id']);
            $oldPaths = $announcement->images ?? [];
            $newPaths = $request->hasFile('attachments') ? $this->storeAttachments($request) : $oldPaths;

            $announcement->update([
                'title' => $validated['title'],
                'description' => $validated['description'],
                'images' => $newPaths,
                'target_employee_ids' => $this->normalizeTargetEmployeeIds($validated['employee_ids'] ?? []),
                'posted_at' => $this->normalizePostedAt($validated['posted_at'] ?? null, $announcement->posted_at),
                'is_active' => (bool) $validated['is_active'],
            ]);

            if ($request->hasFile('attachments')) {
                foreach ($oldPaths as $oldPath) {
                    Storage::disk('public')->delete($oldPath);
                }
            }

            $this->logActivity('update', 'Updated announcement: ' . $announcement->title . '.');

            return response()->json([
                'status' => true,
                'message' => 'Announcement updated successfully.',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to update announcement.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'id' => ['required', 'integer', 'exists:announcements,id'],
            ]);

            $announcement = Announcement::findOrFail((int) $validated['id']);
            $paths = $announcement->images ?? [];
            $title = $announcement->title;
            $announcement->delete();

            foreach ($paths as $path) {
                Storage::disk('public')->delete($path);
            }

            $this->logActivity('delete', 'Deleted announcement: ' . $title . '.');

            return response()->json([
                'status' => true,
                'message' => 'Announcement deleted successfully.',
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to delete announcement.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function storeAttachments(Request $request): array
    {
        return collect($request->file('attachments', []))
            ->map(fn ($file) => $file->store('announcements/attachments', 'public'))
            ->values()
            ->all();
    }

    private function transformAnnouncement(Announcement $announcement): array
    {
        $timezone = config('app.timezone', 'Asia/Manila');
        $postedAt = $announcement->displayPostedAt()?->timezone($timezone);
        $attachments = $this->setupAttachmentItems($announcement);

        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'description' => $announcement->description,
            'image_urls' => collect($attachments)
                ->where('is_image', true)
                ->pluck('url')
                ->filter()
                ->values()
                ->all(),
            'attachments' => $attachments,
            'posted_at' => $postedAt?->format('Y-m-d H:i:s'),
            'posted_at_input' => $postedAt?->format('Y-m-d\TH:i'),
            'posted_at_label' => $postedAt?->format('M d, Y h:i A'),
            'posted_by_name' => $announcement->postedBy?->fullname ?? $announcement->postedBy?->username,
            'is_active' => (bool) $announcement->is_active,
            'target_employee_ids' => $announcement->audience_summary['employee_ids'],
            'audience_count' => $announcement->audience_summary['count'],
            'is_for_all_employees' => $announcement->audience_summary['is_all'],
        ];
    }

    private function normalizePostedAt(?string $value, ?Carbon $fallback = null): Carbon
    {
        $timezone = config('app.timezone', 'Asia/Manila');

        if (blank($value)) {
            return ($fallback?->copy() ?? now($timezone))
                ->timezone($timezone)
                ->seconds(0);
        }

        $value = trim($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1) {
            return Carbon::createFromFormat('Y-m-d\TH:i', $value, $timezone)->seconds(0);
        }

        return Carbon::parse($value, $timezone)->seconds(0);
    }

    private function setupAttachmentItems(Announcement $announcement): array
    {
        return collect($announcement->attachment_items)
            ->values()
            ->map(function (array $item, int $index) use ($announcement) {
                if (! empty($item['path'])
                    && ! str_starts_with($item['path'], 'http://')
                    && ! str_starts_with($item['path'], 'https://')
                    && ! str_starts_with($this->normalizePublicStoragePath($item['path']), '/')) {
                    $item['url'] = route('setup.announcements.attachment', [
                        'announcement' => $announcement->id,
                        'attachment' => $index,
                    ]);
                }

                return $item;
            })
            ->all();
    }

    private function attachmentUploadErrors(Request $request): array
    {
        $errors = [];
        $uploadedFiles = $request->file('attachments', []);
        $rawFiles = $request->allFiles()['attachments'] ?? [];

        foreach ($rawFiles as $index => $file) {
            if (! $file || $file->isValid()) {
                continue;
            }

            $name = $file->getClientOriginalName() ?: 'Attachment #' . ((int) $index + 1);
            $errors["attachments.$index"] = [$this->uploadErrorMessage($name, $file->getError())];
        }

        if ($errors === [] && is_array($uploadedFiles)) {
            foreach ($uploadedFiles as $index => $file) {
                if (! $file || $file->isValid()) {
                    continue;
                }

                $name = $file->getClientOriginalName() ?: 'Attachment #' . ((int) $index + 1);
                $errors["attachments.$index"] = [$this->uploadErrorMessage($name, $file->getError())];
            }
        }

        return $errors;
    }

    private function uploadErrorMessage(string $name, int $errorCode): string
    {
        return match ($errorCode) {
            \UPLOAD_ERR_INI_SIZE => "{$name} exceeds the server upload_max_filesize limit.",
            \UPLOAD_ERR_FORM_SIZE => "{$name} exceeds the form upload size limit.",
            \UPLOAD_ERR_PARTIAL => "{$name} was only partially uploaded. Please try again.",
            \UPLOAD_ERR_NO_FILE => "{$name} was not received by the server.",
            \UPLOAD_ERR_NO_TMP_DIR => 'Server upload temp directory is missing.',
            \UPLOAD_ERR_CANT_WRITE => "{$name} could not be written to disk.",
            \UPLOAD_ERR_EXTENSION => "{$name} was blocked by a PHP extension.",
            default => "{$name} failed to upload due to an unknown server error.",
        };
    }

    private function normalizeTargetEmployeeIds(array $employeeIds): ?array
    {
        $ids = collect($employeeIds)
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $ids === [] ? null : $ids;
    }

    private function logActivity(string $actionKey, string $activity): void
    {
        try {
            $this->activityLogger->write(
                moduleKey: self::MODULE_KEY,
                actionKey: $actionKey,
                activity: $activity,
                employeeId: null
            );
        } catch (\Throwable) {
        }
    }

    private function normalizePublicStoragePath(string $path): string
    {
        $path = trim($path);

        if (str_starts_with($path, '/storage/')) {
            return substr($path, strlen('/storage/'));
        }

        if (str_starts_with($path, 'storage/')) {
            return substr($path, strlen('storage/'));
        }

        return ltrim($path, '/');
    }
}
