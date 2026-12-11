<?php

namespace Webkul\SmartImport\Listeners;

use Illuminate\Database\Query\Builder;
use Webkul\DataTransfer\Contracts\JobInstances;
use Webkul\SmartImport\Publishing\Publisher;
use Webkul\User\Contracts\Admin;

/**
 * Keeps the import a run publishes, and its jobs, to the admin who owns the run and to admins with full access.
 */
class GuardOwnImports
{
    /**
     * False for a published run of another admin; nothing for every other job instance.
     */
    public function visible(JobInstances $jobInstance): ?bool
    {
        $admin = $this->restricted();

        if ($admin === null || ! str_starts_with((string) $jobInstance->file_path, Publisher::FILE_PREFIX)) {
            return null;
        }

        return (int) $jobInstance->file_uploaded_by === (int) $admin->id ? null : false;
    }

    /**
     * Leave the jobs of other admins' runs out of the job tracker.
     */
    public function tracker(Builder $query): void
    {
        $this->ownJobsOnly($query, 'job.file_path');
    }

    /**
     * Leave the jobs of other admins' runs out of the dashboard's recent data transfers.
     */
    public function dashboard(Builder $query): void
    {
        $this->ownJobsOnly($query, 'job_instances.file_path');
    }

    /**
     * Keep only job tracks that are not a published run, or that the signed-in admin started.
     */
    protected function ownJobsOnly(Builder $query, string $filePath): void
    {
        $admin = $this->restricted();

        if ($admin === null) {
            return;
        }

        $query->where(fn (Builder $query): Builder => $query
            ->whereNull($filePath)
            ->orWhereNotLike($filePath, Publisher::FILE_PREFIX.'%')
            ->orWhere('job_track.user_id', $admin->id));
    }

    /**
     * The signed-in admin, unless the role has full access.
     */
    protected function restricted(): ?Admin
    {
        $admin = auth()->guard('admin')->user();

        return $admin instanceof Admin && $admin->role?->permission_type !== 'all' ? $admin : null;
    }
}
