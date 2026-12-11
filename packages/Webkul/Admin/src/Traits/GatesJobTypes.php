<?php

namespace Webkul\Admin\Traits;

use Webkul\DataTransfer\Contracts\JobInstances;
use Webkul\DataTransfer\Contracts\JobTrack;
use Webkul\DataTransfer\Enums\JobType;
use Webkul\DataTransfer\Repositories\JobInstancesRepository;
use Webkul\DataTransfer\Repositories\JobTrackRepository;
use Webkul\DataTransfer\Services\JobTypeGate;

trait GatesJobTypes
{
    /**
     * The job types of a registry (`importers`, `exporters`, `quick_exporters`) whose module is switched on.
     *
     * @return array<array-key, mixed>
     */
    protected function visibleJobTypes(string $registry): array
    {
        return app(JobTypeGate::class)->visible($registry);
    }

    /**
     * The visible job types of a registry the current admin may use, dropping entries whose `acl` permission the admin lacks.
     *
     * @return array<array-key, mixed>
     */
    protected function permittedJobTypes(string $registry): array
    {
        return array_filter(
            $this->visibleJobTypes($registry),
            fn (mixed $jobType): bool => ! is_array($jobType) || $this->holdsJobTypePermission($jobType),
        );
    }

    /**
     * The job type keys of a registry whose module is switched off.
     *
     * @return list<array-key>
     */
    protected function hiddenJobTypes(string $registry): array
    {
        return app(JobTypeGate::class)->hidden($registry);
    }

    /**
     * Respond 404 for a job instance or track whose entity type belongs to a switched-off module.
     */
    protected function abortIfHiddenJobType(mixed $entityType): void
    {
        abort_if(app(JobTypeGate::class)->hides($entityType), 404);
    }

    /**
     * Respond 403 for a job instance whose registry entry names an `acl` permission the current admin lacks.
     */
    protected function abortIfForbiddenJobType(JobInstances $jobInstance): void
    {
        $registry = match (JobType::tryFrom((string) $jobInstance->type)) {
            JobType::EXPORT => 'exporters',
            JobType::IMPORT => 'importers',
            default         => null,
        };

        $jobType = $registry === null
            ? null
            : ((array) config($registry, []))[(string) $jobInstance->entity_type] ?? null;

        if (is_array($jobType) && ! $this->holdsJobTypePermission($jobType)) {
            abort(403, trans('admin::app.common.unauthorized'));
        }
    }

    /**
     * Whether the current admin holds the permission a registry entry names in its `acl` key; entries without one are open to all.
     *
     * @param  array<array-key, mixed>  $jobType
     */
    protected function holdsJobTypePermission(array $jobType): bool
    {
        return empty($jobType['acl']) || bouncer()->hasPermission($jobType['acl']);
    }

    /**
     * Find a job instance, responding 404 when it is missing, is not of the given type or its module is switched off,
     * and 403 when the admin lacks the permission its job type requires.
     */
    protected function findVisibleJobInstance(int|string $id, ?JobType $type = null): JobInstances
    {
        $jobInstance = app(JobInstancesRepository::class)->findOrFail($id);

        abort_if($type !== null && $jobInstance->type !== $type->value, 404);

        $this->abortIfHiddenJobType($jobInstance->entity_type);

        $this->abortIfForbiddenJobType($jobInstance);

        return $jobInstance;
    }

    /**
     * Find a job track, responding 404 when it is missing, it or its job instance is not of the given type
     * or its job instance belongs to a switched-off module, and 403 when the admin lacks the permission its job type requires.
     */
    protected function findVisibleJobTrack(int|string $id, ?JobType $type = null): JobTrack
    {
        $jobTrack = app(JobTrackRepository::class)->findOrFail($id);

        abort_if(
            $type !== null
            && ($jobTrack->type !== $type->value || $jobTrack->jobInstance?->type !== $type->value),
            404
        );

        $this->abortIfHiddenJobType($jobTrack->jobInstance?->entity_type);

        if ($jobTrack->jobInstance instanceof JobInstances) {
            $this->abortIfForbiddenJobType($jobTrack->jobInstance);
        }

        return $jobTrack;
    }
}
