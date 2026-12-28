<?php

namespace Webkul\SmartImport\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\SmartImport\Contracts\SmartImportRun;
use Webkul\SmartImport\Enums\RunState;

class SmartImportRunRepository extends Repository
{
    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return SmartImportRun::class;
    }

    /**
     * Create a run owned by the admin; the owner is set here and never mass assigned.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createFor(?int $adminId, array $attributes): SmartImportRun
    {
        return $this->getModel()->newQuery()->forceCreate([...$attributes, 'admin_id' => $adminId]);
    }

    /**
     * Version of the file the latest run of a feed took.
     */
    public function lastFeedVersion(string $feed): ?string
    {
        return $this->getModel()->newQuery()->where('feed', mb_substr($feed, 0, 100))->latest('id')->value('feed_version');
    }

    /**
     * Whether this version already has a delivery or must wait before another attempt.
     */
    public function hasFeedVersion(string $feed, string $version): bool
    {
        $attempts = max(1, (int) config('smart_import.limits.feed_attempts', 3));
        $recent = $this->getModel()->newQuery()->where('feed', mb_substr($feed, 0, 100))->where('feed_version', $version)
            ->latest('id')->limit($attempts)->get(['state', 'updated_at']);

        return $recent->count() >= $attempts
            || $recent->contains(fn ($run): bool => $run->state !== RunState::Failed)
            || $recent->first()?->updated_at?->gt(now()->subMinutes((int) config('smart_import.limits.feed_retry_minutes', 5))) === true;
    }

    /**
     * The feed's primary key serializes the version check and run creation, even for its first delivery.
     */
    public function claimFeed(int $adminId, string $feed, string $version, array $file): ?SmartImportRun
    {
        $feed = mb_substr($feed, 0, 100);
        $connection = $this->getModel()->getConnection();

        return $connection->transaction(function () use ($connection, $adminId, $feed, $version, $file): ?SmartImportRun {
            $connection->table('smart_import_feed_claims')->upsert([['feed' => $feed]], ['feed'], ['feed']);

            if ($this->hasFeedVersion($feed, $version)) {
                return null;
            }

            return $this->createFor($adminId, [
                'feed'         => $feed,
                'feed_version' => $version,
                'file_name'    => $file['name'],
                'file_path'    => $file['path'],
                'state'        => RunState::Uploaded,
            ]);
        });
    }

    /**
     * Move a run to a state only from one of the given ones, in one statement, so two requests cannot both move it.
     *
     * @param  array<int, RunState>  $from
     */
    public function move(int $id, array $from, RunState $to): bool
    {
        return $this->getModel()->newQuery()->whereKey($id)->whereIn('state', $from)->update([
            'state' => $to,
            ...($to === RunState::Importing ? ['importing_since' => now(), 'staged_at' => null, 'job_track_id' => null, 'error' => null] : []),
        ]) === 1;
    }

    /**
     * Allow a retry only while no publication worker has claimed this run.
     */
    public function releaseUnclaimedImport(int $id, int $chain): void
    {
        $this->getModel()->newQuery()
            ->whereKey($id)
            ->where('state', RunState::Importing)
            ->where('chain', $chain)
            ->update(['state' => RunState::Ready, 'importing_since' => null]);
    }
}
