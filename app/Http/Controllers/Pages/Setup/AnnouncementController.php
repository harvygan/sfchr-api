<?php

namespace App\Http\Controllers\Pages\Setup;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\System\ActivityLogger;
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

    public function load(): JsonResponse
    {
        $announcements = Announcement::query()
            ->with('postedBy')
            ->latest('posted_at')
            ->latest('id')
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'announcements' => $announcements->map(fn (Announcement $announcement) => [
                    'id' => $announcement->id,
                    'title' => $announcement->title,
                    'description' => $announcement->description,
                    'image_urls' => $announcement->image_urls,
                    'attachments' => $announcement->attachment_items,
                    'posted_at' => optional($announcement->posted_at)->format('Y-m-d H:i:s'),
                    'posted_at_label' => optional($announcement->posted_at)->format('M d, Y h:i A'),
                    'posted_by_name' => $announcement->postedBy?->fullname ?? $announcement->postedBy?->username,
                    'is_active' => (bool) $announcement->is_active,
                ]),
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
                'description' => ['required', 'string', 'max:10000'],
                'posted_at' => ['nullable', 'date'],
                'is_active' => ['required', 'boolean'],
                'attachments' => ['nullable', 'array'],
                'attachments.*' => ['file', 'max:102400'],
            ]);

            $attachmentPaths = $this->storeAttachments($request);

            Announcement::create([
                'title' => $validated['title'],
                'description' => $validated['description'],
                'images' => $attachmentPaths,
                'posted_by' => auth()->id(),
                'posted_at' => $validated['posted_at'] ?? now(),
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
                'posted_at' => $validated['posted_at'] ?? $announcement->posted_at ?? now(),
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
}
