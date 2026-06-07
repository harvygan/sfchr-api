<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\ComBranch;
use App\Models\DepartmentModel;
use App\Models\EmployeeModel;
use App\Models\Memo;
use App\Models\MemoDecision;
use App\Models\MemoOffenseCategory;
use App\Models\MemoResponse;
use App\Models\MemoSeverityLevel;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MemoController extends Controller
{
    private const MODULE_KEY = 'memo_management';

    public function __construct(
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware('auth');
    }

    public function index()
    {
        return view('pages.setup.memos.index');
    }

    public function load(): JsonResponse
    {
        $memos = Memo::query()
            ->with(['employee', 'assignedBy', 'offenseCategory', 'severityLevel', 'response', 'decision.decidedBy'])
            ->latest('assigned_at')
            ->latest('id')
            ->get()
            ->map(fn (Memo $memo) => $this->transformMemo($memo));

        return response()->json([
            'status' => true,
            'data' => [
                'memos' => $memos,
            ],
        ]);
    }

    public function employees(): JsonResponse
    {
        $validated = request()->validate([
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
        ]);

        $employees = EmployeeModel::query()
            ->with(['department:id,name', 'branchDetail:id,name'])
            ->select(['id', 'fname', 'mname', 'lname', 'ecode', 'branch', 'dept'])
            ->when(!empty($validated['branch_id']), fn ($query) => $query->where('branch', (int) $validated['branch_id']))
            ->when(!empty($validated['department_id']), fn ($query) => $query->where('dept', (int) $validated['department_id']))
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

    public function store(Request $request): JsonResponse
    {
        try {
            $uploadErrors = $this->attachmentUploadErrors($request);

            if ($uploadErrors !== []) {
                throw ValidationException::withMessages($uploadErrors);
            }

            $validated = $request->validate([
                'title' => ['required', 'string', 'max:180'],
                'description' => ['required', 'string', 'max:5000'],
                'employee_ids' => ['required', 'array', 'min:1'],
                'employee_ids.*' => ['integer', 'exists:employee,id'],
                'offense_category_id' => ['required', 'integer', Rule::exists('memo_offense_categories', 'id')->where('is_active', true)],
                'severity_level_id' => ['required', 'integer', Rule::exists('memo_severity_levels', 'id')->where('is_active', true)],
                'attachments' => ['nullable', 'array'],
                'attachments.*' => ['file', 'max:102400'],
            ]);

            $category = MemoOffenseCategory::findOrFail((int) $validated['offense_category_id']);
            $severityLevel = MemoSeverityLevel::findOrFail((int) $validated['severity_level_id']);
            $attachmentPaths = $this->storeAttachments($request);

            $batchKey = (string) Str::uuid();
            $assignedAt = now();
            $created = collect();

            DB::transaction(function () use ($validated, $category, $severityLevel, $attachmentPaths, $batchKey, $assignedAt, $created) {
                foreach ($validated['employee_ids'] as $employeeId) {
                    $created->push(Memo::create([
                        'batch_key' => $batchKey,
                        'employee_id' => (int) $employeeId,
                        'assigned_by' => auth()->id(),
                        'title' => $validated['title'],
                        'description' => $validated['description'],
                        'offense_category_id' => $category->id,
                        'severity_level_id' => $severityLevel->id,
                        'severity' => $this->legacySeverity($severityLevel),
                        'attachment_path' => $attachmentPaths[0]['path'] ?? null,
                        'attachment_paths' => $attachmentPaths,
                        'assigned_at' => $assignedAt,
                    ]));
                }
            });

            $this->logActivity(
                'create',
                sprintf(
                    'Created memo batch %s for %d employee(s): title=%s, offense_category=%s, severity=%s.',
                    $batchKey,
                    $created->count(),
                    $validated['title'],
                    $category->name,
                    $severityLevel->name
                )
            );

            return response()->json([
                'status' => true,
                'message' => 'Memo assigned successfully.',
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
                'message' => 'Failed to assign memo.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function decide(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'memo_id' => ['required', 'integer', 'exists:memos,id'],
                'decision_type' => ['required', 'in:approved,under_review,suspended,rejected'],
                'remarks' => ['nullable', 'string', 'max:5000', 'required_if:decision_type,suspended,rejected'],
                'decided_at' => ['nullable', 'date'],
            ]);

            $memo = Memo::query()
                ->with(['response', 'employee'])
                ->findOrFail((int) $validated['memo_id']);

            $decision = MemoDecision::updateOrCreate(
                ['memo_id' => $memo->id],
                [
                    'employee_id' => $memo->employee_id,
                    'memo_response_id' => $memo->response?->id,
                    'decided_by' => auth()->id(),
                    'decision_type' => $validated['decision_type'],
                    'remarks' => $validated['remarks'] ?? null,
                    'decided_at' => $validated['decided_at'] ?? now(),
                ]
            );

            $this->logActivity(
                'decision',
                sprintf(
                    'Memo decision updated: memo_id=%d, employee_id=%d, decision=%s.',
                    $memo->id,
                    $memo->employee_id,
                    $decision->decision_type
                )
            );

            return response()->json([
                'status' => true,
                'message' => 'Memo decision saved successfully.',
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
                'message' => 'Failed to save decision.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'memo_id' => ['required', 'integer', 'exists:memos,id'],
            ]);

            $memo = Memo::query()
                ->with(['response', 'decision'])
                ->findOrFail((int) $validated['memo_id']);

            $attachmentPaths = collect($memo->attachment_items)->pluck('path')->filter()->values()->all();
            $summary = sprintf('memo_id=%d, title=%s, employee_id=%d', $memo->id, $memo->title, $memo->employee_id);
            $memo->delete();

            foreach ($attachmentPaths as $attachmentPath) {
                $stillUsed = Memo::query()
                    ->where('attachment_path', $attachmentPath)
                    ->orWhereJsonContains('attachment_paths', $attachmentPath)
                    ->exists();

                if (! $stillUsed) {
                    Storage::disk('public')->delete($attachmentPath);
                }
            }

            $this->logActivity('delete', 'Deleted memo: ' . $summary . '.');

            return response()->json([
                'status' => true,
                'message' => 'Memo deleted successfully.',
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
                'message' => 'Failed to delete memo.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function attachment(int $memo, int $attachment)
    {
        $memo = Memo::query()->findOrFail($memo);

        $item = $this->setupAttachmentItems($memo)[$attachment] ?? null;
        abort_if(! $item || empty($item['path']), 404);

        $path = $this->normalizePublicStoragePath($item['path']);

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return redirect()->away($item['url']);
        }

        abort_if(str_starts_with($path, '/'), 404);
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, $item['name'] ?? basename($path));
    }

    public function responseAttachment(int $memo, int $attachment)
    {
        $memo = Memo::query()->with('response')->findOrFail($memo);
        $item = $this->setupResponseAttachmentItems($memo)[$attachment] ?? null;
        abort_if(! $item || empty($item['path']), 404);

        $path = $this->normalizePublicStoragePath($item['path']);
        abort_if(str_starts_with($path, '/'), 404);
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, $item['name'] ?? basename($path));
    }

    private function transformMemo(Memo $memo): array
    {
        $response = $memo->response;
        $decision = $memo->decision;
        $timezone = config('app.timezone', 'Asia/Manila');
        $attachments = $this->setupAttachmentItems($memo);

        return [
            'id' => $memo->id,
            'batch_key' => $memo->batch_key,
            'title' => $memo->title,
            'description' => $memo->description,
            'severity' => $memo->severity,
            'severity_name' => $memo->severityLevel?->name ?? Str::headline((string) $memo->severity),
            'severity_color' => $memo->severityLevel?->color,
            'severity_level_id' => $memo->severity_level_id,
            'offense_category_id' => $memo->offense_category_id,
            'offense_category_name' => $memo->offenseCategory?->name ?? 'Uncategorized',
            'attachment_url' => collect($attachments)->pluck('url')->filter()->first(),
            'attachments' => $attachments,
            'assigned_at' => optional($memo->assigned_at)?->timezone($timezone)?->format('Y-m-d H:i:s'),
            'assigned_at_label' => optional($memo->assigned_at)?->timezone($timezone)?->format('M d, Y h:i A'),
            'acknowledged_at' => optional($memo->acknowledged_at)?->timezone($timezone)?->format('Y-m-d H:i:s'),
            'employee' => [
                'id' => $memo->employee?->id,
                'name' => $memo->employee?->full_name,
                'ecode' => $memo->employee?->ecode,
            ],
            'assigned_by_name' => $memo->assignedBy?->fullname ?? $memo->assignedBy?->username,
            'response' => $memo->hasSubmittedResponse() ? [
                'id' => $response->id,
                'response_text' => $response->response_text,
                'status' => $response->status,
                'attachments' => $this->setupResponseAttachmentItems($memo),
                'responded_at' => optional($response->responded_at)?->timezone($timezone)?->format('Y-m-d H:i:s'),
                'responded_at_label' => optional($response->responded_at)?->timezone($timezone)?->format('M d, Y h:i A'),
            ] : null,
            'decision' => $decision ? [
                'id' => $decision->id,
                'decision_type' => $decision->decision_type,
                'remarks' => $decision->remarks,
                'decided_at' => optional($decision->decided_at)?->timezone($timezone)?->format('Y-m-d'),
                'decided_at_label' => optional($decision->decided_at)?->timezone($timezone)?->format('M d, Y h:i A'),
                'decided_by_name' => $decision->decidedBy?->fullname ?? $decision->decidedBy?->username,
            ] : null,
            'response_status' => $memo->response_status,
            'decision_status' => $decision?->decision_type ?? 'pending',
            'effective_status' => $memo->effective_status,
        ];
    }

    private function setupAttachmentItems(Memo $memo): array
    {
        return collect($memo->attachment_items)
            ->values()
            ->map(function (array $item, int $index) use ($memo) {
                if (! empty($item['path'])
                    && ! str_starts_with($item['path'], 'http://')
                    && ! str_starts_with($item['path'], 'https://')
                    && ! str_starts_with($this->normalizePublicStoragePath($item['path']), '/')) {
                    $item['url'] = route('setup.memos.attachment', [
                        'memo' => $memo->id,
                        'attachment' => $index,
                    ]);
                }

                return $item;
            })
            ->all();
    }

    private function setupResponseAttachmentItems(Memo $memo): array
    {
        return collect($memo->response?->attachment_items ?? [])
            ->values()
            ->map(function (array $item, int $index) use ($memo) {
                if (! empty($item['path'])) {
                    $item['url'] = route('setup.memos.response-attachment', [
                        'memo' => $memo->id,
                        'attachment' => $index,
                    ]);
                }

                return $item;
            })
            ->all();
    }

    private function storeAttachments(Request $request): array
    {
        return collect($request->file('attachments', []))
            ->map(function ($file) {
                $storedPath = $file->store('memos/attachments', 'public');

                return [
                    'path' => $storedPath,
                    'name' => $file->getClientOriginalName() ?: basename($storedPath),
                ];
            })
            ->values()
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

        // Covers edge cases where Symfony filtered invalid files out of request->file().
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
            \UPLOAD_ERR_NO_TMP_DIR => "Server upload temp directory is missing.",
            \UPLOAD_ERR_CANT_WRITE => "{$name} could not be written to disk.",
            \UPLOAD_ERR_EXTENSION => "{$name} was blocked by a PHP extension.",
            default => "{$name} failed to upload due to an unknown server error.",
        };
    }

    private function legacySeverity(MemoSeverityLevel $severityLevel): string
    {
        $code = strtolower(trim((string) $severityLevel->code));

        return in_array($code, ['info', 'warning', 'violation'], true) ? $code : 'info';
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
