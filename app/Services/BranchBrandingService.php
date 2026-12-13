<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BranchBranding;
use App\Models\ComBranch;
use App\Models\LeaveFile;
use App\Support\UploadedFileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class BranchBrandingService
{
    private const DEFAULT_LOGO = 'images/company-logo/sfclogo.png';

    /** @return array{logo_exists: bool, logo_data_uri: string, source: string, branch_id: ?int} */
    public function resolveForLeave(LeaveFile $leave): array
    {
        $leave->loadMissing('branchAtFiling.branding');

        return $this->resolveBranding(
            $leave->branchAtFiling?->branding,
            $leave->branch_id_at_filing ? (int) $leave->branch_id_at_filing : null,
        );
    }

    /** @return array{logo_exists: bool, logo_data_uri: string, source: string, branch_id: ?int} */
    public function resolveForBranch(ComBranch $branch): array
    {
        $branch->loadMissing('branding');

        return $this->resolveBranding($branch->branding, (int) $branch->getKey());
    }

    /** @return array{logo_exists: bool, logo_data_uri: string, source: string, branch_id: ?int} */
    public function resolveForBranchId(?int $branchId): array
    {
        if ($branchId === null) {
            return $this->resolveBranding(null);
        }

        $branch = ComBranch::query()->with('branding')->find($branchId);

        return $branch
            ? $this->resolveForBranch($branch)
            : $this->resolveBranding(null, $branchId);
    }

    /**
     * Resolve an already-loaded branding record without a database query.
     * This method is also useful for focused tests and remains read-only.
     *
     * @return array{logo_exists: bool, logo_data_uri: string, source: string, branch_id: ?int}
     */
    public function resolveBranding(?BranchBranding $branding, ?int $branchId = null): array
    {
        if ($branding && ($dataUri = $this->readManagedLogo($branding->logo_path))) {
            return [
                'logo_exists' => true,
                'logo_data_uri' => $dataUri,
                'source' => 'branch',
                'branch_id' => $branchId ?? (int) $branding->branch_id,
            ];
        }

        $default = $this->readDefaultLogo();

        return [
            'logo_exists' => $default !== null,
            'logo_data_uri' => $default ?? '',
            'source' => $default !== null ? 'company_default' : 'none',
            'branch_id' => $branchId,
        ];
    }

    public function saveLogo(ComBranch $branch, UploadedFile $logo, ?int $actorUserId): BranchBranding
    {
        $storedPath = UploadedFileStorage::store($logo, 'branch-logos', 'public', 'Branch logo');
        $oldPath = null;

        try {
            $branding = DB::transaction(function () use ($branch, $storedPath, $actorUserId, &$oldPath): BranchBranding {
                $branding = BranchBranding::query()
                    ->where('branch_id', (int) $branch->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $branding) {
                    $branding = new BranchBranding([
                        'branch_id' => (int) $branch->getKey(),
                        'created_by' => $actorUserId,
                    ]);
                }

                $oldPath = $branding->logo_path;
                $branding->logo_path = $storedPath;
                $branding->updated_by = $actorUserId;
                $branding->save();

                return $branding->fresh() ?? $branding;
            });
        } catch (Throwable $exception) {
            // Only the new, server-generated upload is removed on a failed save.
            // The previously approved logo is deliberately retained.
            try { Storage::disk('public')->delete($storedPath); } catch (Throwable) {}
            throw $exception;
        }

        if (
            filled($oldPath)
            && $oldPath !== $storedPath
            && ! BranchBranding::query()->where('logo_path', $oldPath)->exists()
        ) {
            try { Storage::disk('public')->delete($oldPath); } catch (Throwable) {}
        }

        return $branding;
    }

    private function readManagedLogo(?string $path): ?string
    {
        $path = (string) $path;
        if (
            ! preg_match('#^branch-logos/[A-Za-z0-9][A-Za-z0-9._/-]*$#D', $path)
            || str_contains($path, '..')
        ) {
            return null;
        }

        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($path)) {
                return null;
            }

            $contents = $disk->get($path);
        } catch (Throwable) {
            return null;
        }

        if (! is_string($contents)) {
            return null;
        }

        return $this->imageDataUri($contents);
    }

    private function readDefaultLogo(): ?string
    {
        $path = public_path(self::DEFAULT_LOGO);
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $contents = @file_get_contents($path);

        return is_string($contents) ? $this->imageDataUri($contents) : null;
    }

    private function imageDataUri(string $contents): ?string
    {
        if ($contents === '' || ! function_exists('getimagesizefromstring')) {
            return null;
        }

        $image = @getimagesizefromstring($contents);
        $mime = is_array($image) ? strtolower((string) ($image['mime'] ?? '')) : '';

        if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode($contents);
    }
}
