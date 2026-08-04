<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\EmployeeModel;
use App\Models\Memo;
use App\Models\MemoDecisionMessage;
use App\Models\MemoOffenseCategory;
use App\Models\MemoResponse;
use App\Models\MemoSeverityLevel;
use App\Services\Memo\MemoRestrictionService;
use App\Services\System\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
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

        $relations = ['response', 'responses', 'decision.decidedBy', 'assignedBy', 'offenseCategory', 'severityLevel'];

        if (Schema::hasTable('memo_decision_messages')) {
            $relations[] = 'decision.messages.decidedBy';
        }

        $query = Memo::query()
            ->with($relations)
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
                'attachments' => ['required', 'array', 'min:1'],
                'attachments.*' => ['file', 'max:102400', 'mimes:pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx,txt'],
            ]);

            $memo = Memo::query()
                ->with(['response', 'responses', 'decision'])
                ->where('employee_id', $employee->id)
                ->findOrFail((int) $validated['memo_id']);

            if ($this->memoRestrictionService->employeeIsSuspended($employee)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Your account is restricted. Memo access is view-only at this time.',
                ], 403);
            }

            // Enforce turn-based conversation: employee cannot respond again until HR replies.
            if ($this->isAwaitingHrReply($memo)) {
                return response()->json([
                    'status' => false,
                    'message' => 'Please wait for HR\/Admin to reply before submitting another response.',
                ], 403);
            }

            $isRejected = $memo->decision?->decision_type === 'rejected';
            $newAttachments = $this->storeResponseAttachments($request);
            $nextSequence = ((int) MemoResponse::query()
                ->where('memo_id', $memo->id)
                ->max('response_sequence')) + 1;

            MemoResponse::create([
                'memo_id' => $memo->id,
                'employee_id' => $employee->id,
                'response_sequence' => $nextSequence,
                'response_text' => $validated['response_text'],
                'attachment_path' => $newAttachments[0]['path'] ?? null,
                'attachment_paths' => $newAttachments,
                'status' => 'responded',
                'responded_at' => now(),
            ]);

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
                    ? 'Memo response submitted successfully.'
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
            ->with('responses')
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
            'awaiting_hr_reply' => $this->isAwaitingHrReply($memo),
            'requires_response' => (! $memo->hasSubmittedResponse() || $memo->effective_status === 'rejected')
                && ! $this->isAwaitingHrReply($memo),
            'response' => $memo->hasSubmittedResponse() ? [
                'response_text' => $memo->response->response_text,
                'attachments' => $this->employeeResponseAttachmentItems($memo),
                'responded_at_label' => optional($memo->response->responded_at)?->timezone($timezone)?->format('M d, Y h:i A'),
                'responded_at_sort' => optional($memo->response->responded_at)?->timezone($timezone)?->toIso8601String(),
            ] : null,
            'responses' => $this->employeeResponseThreadItems($memo),
            'decision' => $memo->decision ? [
                'decision_type' => $memo->decision->decision_type,
                'remarks' => $memo->decision->remarks,
                'decided_at_label' => optional($memo->decision->decided_at)?->timezone($timezone)?->format('M d, Y h:i A'),
                'decided_at_sort' => optional($memo->decision->decided_at)?->timezone($timezone)?->toIso8601String(),
                'suspension_range_label' => $memo->decision->decision_type === 'suspended'
                    ? $this->formatSuspensionRange($memo->decision)
                    : null,
                'decided_by_name' => $memo->decision->decidedBy?->fullname ?? $memo->decision->decidedBy?->username,
            ] : null,
            'decision_messages' => $this->employeeDecisionThreadItems($memo),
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
        return collect($this->employeeResponseThreadItems($memo))
            ->pluck('attachments')
            ->flatten(1)
            ->values()
            ->all();
    }

    private function employeeResponseThreadItems(Memo $memo): array
    {
        $responses = $memo->relationLoaded('responses')
            ? $memo->responses
            : $memo->responses()->get();

        $attachmentIndex = 0;

        return $responses
            ->sortBy([
                ['responded_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values()
            ->map(function (MemoResponse $response) use ($memo, &$attachmentIndex) {
                $attachments = collect($response->attachment_items)
                    ->map(function (array $item) use ($memo, &$attachmentIndex) {
                        if (! empty($item['path'])) {
                            $item['url'] = route('employee_page.memos.response-attachment', [
                                'memo' => $memo->id,
                                'attachment' => $attachmentIndex,
                            ]);
                        }

                        $attachmentIndex++;

                        return $item;
                    })
                    ->values()
                    ->all();

                return [
                    'id' => $response->id,
                    'response_text' => $response->response_text,
                    'attachments' => $attachments,
                    'responded_at_label' => optional($response->responded_at)?->timezone(config('app.timezone', 'Asia/Manila'))?->format('M d, Y h:i A'),
                    'responded_at_sort' => optional($response->responded_at)?->timezone(config('app.timezone', 'Asia/Manila'))?->toIso8601String(),
                ];
            })
            ->all();
    }

    private function formatSuspensionRange($decision): ?string
    {
        if (! $decision->suspension_start_date && ! $decision->suspension_end_date) {
            return 'Ongoing until manually changed';
        }

        $start = optional($decision->suspension_start_date)?->format('M d, Y') ?? 'N/A';
        $end = optional($decision->suspension_end_date)?->format('M d, Y') ?? 'N/A';

        return $start . ' to ' . $end;
    }

    private function employeeDecisionThreadItems(Memo $memo): array
    {
        if (! Schema::hasTable('memo_decision_messages')) {
            return [];
        }

        // Query directly by memo_id — do NOT depend on $memo->decision being loaded
        // so orphaned messages (after rejection/deletion of parent decision) still appear.
        $messages = MemoDecisionMessage::query()
            ->with('decidedBy')
            ->where('memo_id', $memo->id)
            ->get();

        return $messages
            ->sortBy([
                ['decided_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values()
            ->map(function (MemoDecisionMessage $message) {
                return [
                    'id' => $message->id,
                    'decision_type' => $message->decision_type,
                    'remarks' => $message->remarks,
                    'decided_at_label' => optional($message->decided_at)?->timezone(config('app.timezone', 'Asia/Manila'))?->format('M d, Y h:i A'),
                    'decided_at_sort' => optional($message->decided_at)?->timezone(config('app.timezone', 'Asia/Manila'))?->toIso8601String(),
                    'suspension_range_label' => $this->formatSuspensionRange($message),
                    'decided_by_name' => $message->decidedBy?->fullname ?? $message->decidedBy?->username,
                ];
            })
            ->all();
    }

    /**
     * Returns true when the employee has already responded and must wait
     * for HR to post a decision message before they can respond again.
     * This enforces a strict alternating (turn-based) conversation.
     */
    private function isAwaitingHrReply(Memo $memo): bool
    {
        // No responses yet — employee can always submit the first one.
        $responses = $memo->relationLoaded('responses')
            ? $memo->responses
            : $memo->responses()->get();

        if ($responses->isEmpty()) {
            return false;
        }

        // If the current decision is 'rejected', HR has just replied — allow re-response.
        if ($memo->effective_status === 'rejected') {
            return false;
        }

        $latestResponseAt = $responses->max('responded_at');

        if (! Schema::hasTable('memo_decision_messages')) {
            // Table doesn't exist yet — any existing response means awaiting HR.
            return true;
        }

        $latestDecisionAt = MemoDecisionMessage::query()
            ->where('memo_id', $memo->id)
            ->max('decided_at');

        if (! $latestDecisionAt) {
            // Employee has responded but no HR decision message yet.
            return true;
        }

        // Employee is awaiting if their last response is MORE RECENT than the last HR reply.
        return $latestResponseAt > $latestDecisionAt;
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
