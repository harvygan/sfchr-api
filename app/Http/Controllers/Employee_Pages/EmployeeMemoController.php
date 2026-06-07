<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\Memo;
use App\Models\MemoOffenseCategory;
use App\Models\MemoResponse;
use App\Models\MemoSeverityLevel;
use App\Services\Memo\MemoRestrictionService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EmployeeMemoController extends Controller
{
    public function __construct(
        private readonly MemoRestrictionService $memoRestrictionService,
        private readonly ActivityLogger $activityLogger
    ) {
        $this->middleware(['auth', 'role:employee']);
    }

    public function index()
    {
        return view('pages.employee_page.memos.index');
    }

    public function list(): JsonResponse
    {
        $employee = $this->resolveEmployee();
        abort_if(! $employee, 404);

        $validated = request()->validate([
            'offense_category_id' => ['nullable', 'integer', 'exists:memo_offense_categories,id'],
            'severity_level_id' => ['nullable', 'integer', 'exists:memo_severity_levels,id'],
            'status' => ['nullable', 'in:pending,responded,approved,under_review,suspended,rejected'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $query = Memo::query()
            ->with(['response', 'decision.decidedBy', 'assignedBy', 'offenseCategory', 'severityLevel'])
            ->where('employee_id', $employee->id)
            ->latest('assigned_at')
            ->latest('id');

        if (!empty($validated['offense_category_id'])) {
            $query->where('offense_category_id', (int) $validated['offense_category_id']);
        }

        if (!empty($validated['severity_level_id'])) {
            $query->where('severity_level_id', (int) $validated['severity_level_id']);
        }

        if (!empty($validated['date_from'])) {
            $query->where(function ($builder) use ($validated) {
                $builder->whereDate('assigned_at', '>=', $validated['date_from'])
                    ->orWhere(function ($fallback) use ($validated) {
                        $fallback->whereNull('assigned_at')
                            ->whereDate('created_at', '>=', $validated['date_from']);
                    });
            });
        }

        if (!empty($validated['date_to'])) {
            $query->where(function ($builder) use ($validated) {
                $builder->whereDate('assigned_at', '<=', $validated['date_to'])
                    ->orWhere(function ($fallback) use ($validated) {
                        $fallback->whereNull('assigned_at')
                            ->whereDate('created_at', '<=', $validated['date_to']);
                    });
            });
        }

        $memos = $query->get()
            ->map(fn (Memo $memo) => $this->transformMemo($memo))
            ->filter(function (array $memo) use ($validated) {
                if (!empty($validated['status']) && ($memo['effective_status'] ?? null) !== $validated['status']) {
                    return false;
                }

                return true;
            })
            ->values();

        return response()->json([
            'status' => true,
            'data' => [
                'memos' => $memos,
                'suspension' => $this->formatSuspension($employee),
                'action_required_memo_id' => $this->memoRestrictionService->latestActionRequiredMemo($employee->id)?->id,
                'categories' => MemoOffenseCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
                'severity_levels' => MemoSeverityLevel::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'color']),
            ],
        ]);
    }

    public function respond(Request $request): JsonResponse
    {
        try {
            $employee = $this->resolveEmployee();
            abort_if(! $employee, 404);

            $validated = $request->validate([
                'memo_id' => ['required', 'integer', 'exists:memos,id'],
                'response_text' => ['required', 'string', 'max:5000'],
                'attachments' => ['nullable', 'array'],
                'attachments.*' => ['file', 'max:102400', 'mimes:pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx,txt'],
            ]);

            $memo = Memo::query()
                ->with(['response', 'decision'])
                ->where('employee_id', $employee->id)
                ->findOrFail((int) $validated['memo_id']);

            if ($this->memoRestrictionService->employeeIsSuspended($employee)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Your account is restricted. Memo access is view-only at this time.',
                ], 403);
            }

            $isRejected = $memo->decision?->decision_type === 'rejected';
            $hasSubmittedResponse = $memo->hasSubmittedResponse();

            if ($hasSubmittedResponse && ! $isRejected) {
                return response()->json([
                    'status' => false,
                    'message' => 'This memo already has a submitted response.',
                ], 422);
            }

            $newAttachments = $this->storeResponseAttachments($request);
            $existingAttachments = $memo->response?->attachment_paths;
            if ((! is_array($existingAttachments) || $existingAttachments === []) && $memo->response?->attachment_path) {
                $existingAttachments = [['path' => $memo->response->attachment_path]];
            }
            $attachmentPaths = array_values(array_merge(
                is_array($existingAttachments) ? $existingAttachments : [],
                $newAttachments
            ));

            if ($memo->response && $isRejected) {
                $memo->response->update([
                    'response_text' => $validated['response_text'],
                    'attachment_path' => $attachmentPaths[0]['path'] ?? $memo->response->attachment_path,
                    'attachment_paths' => $attachmentPaths,
                    'status' => 'responded',
                    'responded_at' => now(),
                ]);
            } elseif ($memo->response) {
                $memo->response->update([
                    'response_text' => $validated['response_text'],
                    'attachment_path' => $attachmentPaths[0]['path'] ?? $memo->response->attachment_path,
                    'attachment_paths' => $attachmentPaths,
                    'status' => 'responded',
                    'responded_at' => now(),
                ]);
            } else {
                MemoResponse::create([
                    'memo_id' => $memo->id,
                    'employee_id' => $employee->id,
                    'response_text' => $validated['response_text'],
                    'attachment_path' => $attachmentPaths[0]['path'] ?? null,
                    'attachment_paths' => $attachmentPaths,
                    'status' => 'responded',
                    'responded_at' => now(),
                ]);
            }

            if ($isRejected) {
                $memo->decision?->delete();
            }

            if (! $memo->acknowledged_at) {
                $memo->update(['acknowledged_at' => now()]);
            }

            $this->logActivity(
                'respond',
                sprintf(
                    'Employee submitted memo response: memo_id=%d, employee_id=%d, new_attachments=%d.',
                    $memo->id,
                    $employee->id,
                    count($newAttachments)
                ),
                $employee->id
            );

            return response()->json([
                'status' => true,
                'message' => $isRejected
                    ? 'Updated memo response submitted successfully.'
                    : 'Memo response submitted successfully.',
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
                'message' => 'Failed to submit memo response.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function acknowledge(Request $request): JsonResponse
    {
        try {
            $employee = $this->resolveEmployee();
            abort_if(! $employee, 404);

            $validated = $request->validate([
                'memo_id' => ['required', 'integer', 'exists:memos,id'],
            ]);

            $memo = Memo::query()
                ->where('employee_id', $employee->id)
                ->findOrFail((int) $validated['memo_id']);

            if (! $memo->acknowledged_at) {
                $memo->update([
                    'acknowledged_at' => now(),
                ]);
            }

            return response()->json([
                'status' => true,
                'message' => 'Memo acknowledged.',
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
                'message' => 'Failed to acknowledge memo.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function popup(): JsonResponse
    {
        $employee = $this->resolveEmployee();
        abort_if(! $employee, 404);

        $memo = $this->memoRestrictionService->latestActionRequiredMemo($employee->id)
            ?? $this->memoRestrictionService->latestUnacknowledgedMemo($employee->id);

        return response()->json([
            'status' => true,
            'data' => [
                'memo' => $memo ? $this->transformMemo($memo) : null,
            ],
        ]);
    }

    public function attachment(int $memo, int $attachment)
    {
        $employee = $this->resolveEmployee();
        abort_if(! $employee, 404);

        $memo = Memo::query()
            ->where('employee_id', $employee->id)
            ->findOrFail($memo);

        $item = $this->employeeAttachmentItems($memo)[$attachment] ?? null;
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
        $employee = $this->resolveEmployee();
        abort_if(! $employee, 404);

        $memo = Memo::query()
            ->with('response')
            ->where('employee_id', $employee->id)
            ->findOrFail($memo);

        $item = $this->employeeResponseAttachmentItems($memo)[$attachment] ?? null;
        abort_if(! $item || empty($item['path']), 404);

        $path = $this->normalizePublicStoragePath($item['path']);
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, $item['name'] ?? basename($path));
    }

    private function resolveEmployee(): ?EmployeeModel
    {
        $user = Auth::user();

        if (! $user) {
            return null;
        }

        if ($user->employee instanceof EmployeeModel) {
            return $user->employee;
        }

        return EmployeeModel::query()
            ->where('id', $user->employee_id ?? 0)
            ->orWhere('accname', $user->username ?? '')
            ->first();
    }

    private function transformMemo(Memo $memo): array
    {
        $displayDate = $memo->assigned_at ?? $memo->created_at;
        $timezone = config('app.timezone', 'Asia/Manila');

        return [
            'id' => $memo->id,
            'title' => $memo->title,
            'description' => $memo->description,
            'severity' => $memo->severity,
            'severity_name' => $memo->severityLevel?->name ?? str($memo->severity)->headline()->toString(),
            'severity_color' => $memo->severityLevel?->color,
            'severity_level_id' => $memo->severity_level_id,
            'offense_category_id' => $memo->offense_category_id,
            'offense_category_name' => $memo->offenseCategory?->name ?? 'Uncategorized',
            'employee_name' => $memo->employee?->full_name,
            'attachment_url' => collect($this->employeeAttachmentItems($memo))->pluck('url')->filter()->first(),
            'attachments' => $this->employeeAttachmentItems($memo),
            'assigned_at' => optional($displayDate)?->timezone($timezone)?->format('Y-m-d H:i:s'),
            'assigned_at_date' => optional($displayDate)?->timezone($timezone)?->format('Y-m-d'),
            'assigned_at_label' => optional($displayDate)?->timezone($timezone)?->format('M d, Y h:i A'),
            'acknowledged_at' => optional($memo->acknowledged_at)?->timezone($timezone)?->format('Y-m-d H:i:s'),
            'assigned_by_name' => $memo->assignedBy?->fullname ?? $memo->assignedBy?->username ?? 'Admin',
            'response_status' => $memo->response_status,
            'requires_response' => ! $memo->hasSubmittedResponse() || $memo->effective_status === 'rejected',
            'response' => $memo->hasSubmittedResponse() ? [
                'response_text' => $memo->response->response_text,
                'attachments' => $this->employeeResponseAttachmentItems($memo),
                'responded_at_label' => optional($memo->response->responded_at)?->timezone($timezone)?->format('M d, Y h:i A'),
            ] : null,
            'decision' => $memo->decision ? [
                'decision_type' => $memo->decision->decision_type,
                'remarks' => $memo->decision->remarks,
                'decided_at_label' => optional($memo->decision->decided_at)?->timezone($timezone)?->format('M d, Y h:i A'),
                'decided_by_name' => $memo->decision->decidedBy?->fullname ?? $memo->decision->decidedBy?->username,
            ] : null,
            'effective_status' => $memo->effective_status,
        ];
    }

    private function employeeAttachmentItems(Memo $memo): array
    {
        return collect($memo->attachment_items)
            ->values()
            ->map(function (array $item, int $index) use ($memo) {
                if (! empty($item['path'])
                    && ! str_starts_with($item['path'], 'http://')
                    && ! str_starts_with($item['path'], 'https://')
                    && ! str_starts_with($this->normalizePublicStoragePath($item['path']), '/')) {
                    $item['url'] = route('employee_page.memos.attachment', [
                        'memo' => $memo->id,
                        'attachment' => $index,
                    ]);
                }

                return $item;
            })
            ->all();
    }

    private function employeeResponseAttachmentItems(Memo $memo): array
    {
        return collect($memo->response?->attachment_items ?? [])
            ->values()
            ->map(function (array $item, int $index) use ($memo) {
                if (! empty($item['path'])) {
                    $item['url'] = route('employee_page.memos.response-attachment', [
                        'memo' => $memo->id,
                        'attachment' => $index,
                    ]);
                }

                return $item;
            })
            ->all();
    }

    private function storeResponseAttachments(Request $request): array
    {
        return collect($request->file('attachments', []))
            ->map(function ($file) {
                $path = $file->store('memos/responses', 'public');

                return [
                    'path' => $path,
                    'name' => $file->getClientOriginalName() ?: basename($path),
                ];
            })
            ->values()
            ->all();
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

    private function formatSuspension(EmployeeModel $employee): ?array
    {
        $decision = $this->memoRestrictionService->activeSuspensionForEmployee($employee->id);

        if (! $decision) {
            return null;
        }

        return [
            'memo_title' => $decision->memo?->title,
            'memo_description' => $decision->memo?->description,
            'remarks' => $decision->remarks,
            'decided_at_label' => optional($decision->decided_at)?->timezone(config('app.timezone', 'Asia/Manila'))?->format('M d, Y h:i A'),
        ];
    }

    private function logActivity(string $actionKey, string $activity, ?int $employeeId = null): void
    {
        try {
            $this->activityLogger->write('memo_management', $actionKey, $activity, $employeeId);
        } catch (\Throwable) {
        }
    }
}
