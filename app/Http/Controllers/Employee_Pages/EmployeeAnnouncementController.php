<?php

namespace App\Http\Controllers\Employee_Pages;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AnnouncementView;
use App\Models\EmployeeModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeAnnouncementController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:employee']);
    }

    public function index(): View
    {
        abort_if(! $this->resolveEmployee(), 404, 'Employee record not found for the logged-in user.');

        return view('pages.employee_page.announcements.index');
    }

    public function list(Request $request): JsonResponse
    {
        $employee = $this->resolveEmployee();
        abort_if(! $employee, 404, 'Employee record not found for the logged-in user.');

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:180'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $search = trim((string) ($validated['search'] ?? ''));

        $announcements = Announcement::query()
            ->with([
                'postedBy:id,fullname,username',
                'views' => fn ($query) => $query->where('employee_id', $employee->id),
            ])
            ->where('is_active', true)
            ->visibleToEmployee($employee->id)
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($builder) use ($search) {
                    $builder->where('title', 'like', '%' . $search . '%')
                        ->orWhere('description', 'like', '%' . $search . '%');
                });
            })
            ->when(! empty($validated['date_from']), function ($query) use ($validated) {
                $query->whereDate('posted_at', '>=', $validated['date_from']);
            })
            ->when(! empty($validated['date_to']), function ($query) use ($validated) {
                $query->whereDate('posted_at', '<=', $validated['date_to']);
            })
            ->latest('posted_at')
            ->latest('id')
            ->get()
            ->map(fn (Announcement $announcement) => $this->transformAnnouncement($announcement))
            ->values();

        return response()->json([
            'status' => true,
            'data' => [
                'announcements' => $announcements,
                'has_unseen' => $announcements->contains(fn ($announcement) => ! $announcement['is_seen']),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $employee = $this->resolveEmployee();
        abort_if(! $employee, 404, 'Employee record not found for the logged-in user.');

        $announcement = Announcement::query()
            ->with([
                'postedBy:id,fullname,username',
                'views' => fn ($query) => $query->where('employee_id', $employee->id),
            ])
            ->where('is_active', true)
            ->visibleToEmployee($employee->id)
            ->findOrFail($id);

        AnnouncementView::query()->updateOrCreate(
            [
                'announcement_id' => $announcement->id,
                'employee_id' => $employee->id,
            ],
            [
                'seen_at' => now(),
            ]
        );

        $announcement->load([
            'views' => fn ($query) => $query->where('employee_id', $employee->id),
        ]);

        return response()->json([
            'status' => true,
            'data' => [
                'announcement' => $this->transformAnnouncement($announcement),
            ],
        ]);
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

    private function transformAnnouncement(Announcement $announcement): array
    {
        $timezone = config('app.timezone', 'Asia/Manila');
        $view = $announcement->views->first();
        $seenAt = $view?->seen_at;
        $updatedAt = $announcement->updated_at ?? $announcement->posted_at;
        $isSeen = $seenAt && $updatedAt ? $seenAt->greaterThanOrEqualTo($updatedAt) : (bool) $seenAt;

        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'description' => $announcement->description,
            'posted_at' => optional($announcement->posted_at)?->timezone($timezone)?->format('Y-m-d H:i:s'),
            'posted_at_date' => optional($announcement->posted_at)?->timezone($timezone)?->format('Y-m-d'),
            'posted_at_label' => optional($announcement->posted_at)?->timezone($timezone)?->format('M d, Y h:i A'),
            'posted_by_name' => $announcement->postedBy?->fullname ?? $announcement->postedBy?->username,
            'attachments' => $announcement->attachment_items,
            'attachment_count' => count($announcement->attachment_items),
            'is_seen' => $isSeen,
            'seen_at_label' => optional($seenAt)?->timezone($timezone)?->format('M d, Y h:i A'),
        ];
    }
}
