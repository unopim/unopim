<?php

namespace Webkul\Admin\Traits;

use Illuminate\Support\Facades\Event;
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
     * Respond 404 for a job instance a package keeps from the current admin.
     *
     * A listener of `data_transfer.job_instance.visible` answers false to hide a job instance it owns,
     * such as one holding another admin's file, and nothing to leave the decision to others.
     */
    protected function abortIfWithheldJobInstance(?JobInstances $jobInstance): void
    {
        abort_if($jobInstance !== null && Event::until('data_transfer.job_instance.visible', [$jobInstance]) === false, 404);
    }

    /**
     * Find a job instance, responding 404 when it is missing, is not of the given type, its module is switched off
     * or a package keeps it from the current admin.
     */
    protected function findVisibleJobInstance(int|string $id, ?JobType $type = null): JobInstances
    {
        $jobInstance = app(JobInstancesRepository::class)->findOrFail($id);

        abort_if($type !== null && $jobInstance->type !== $type->value, 404);

        $this->abortIfHiddenJobType($jobInstance->entity_type);

        $this->abortIfWithheldJobInstance($jobInstance);

        return $jobInstance;
    }

    /**
     * Find a job track, responding 404 when it is missing, it or its job instance is not of the given type,
     * its job instance belongs to a switched-off module or a package keeps that job instance from the current admin.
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

        $this->abortIfWithheldJobInstance($jobTrack->jobInstance);

        return $jobTrack;
    }
}
