<?php

namespace Webkul\DataTransfer\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Webkul\DataTransfer\Services\TrackedFileMigrator;

/**
 * Standalone and opt-in on purpose: it touches arbitrary customer files, so it
 * is not wired into `unopim:upgrade`'s unattended pipeline. An operator runs
 * it once after upgrading, reviews the dry-run list, then re-runs with
 * `--move`. See UPGRADE.md.
 */
#[Description('List, or move with --move, job-tracker files an earlier release left on the public disk.')]
#[Signature('unopim:data-transfer:migrate-tracked-files
        { --move : Move the files instead of only listing them. }')]
class MigrateTrackedFilesCommand extends Command
{
    public function handle(TrackedFileMigrator $migrator): int
    {
        if (! $this->option('move')) {
            $pending = $migrator->pending();

            if ($pending === []) {
                $this->info('No tracked files are left on the public disk.');

                return self::SUCCESS;
            }

            $this->line('Files still on the public disk (re-run with --move to migrate them):');

            foreach ($pending as $path) {
                $this->line("  {$path}");
            }

            return self::SUCCESS;
        }

        $result = $migrator->migrate();

        $this->info("Moved {$result['moved']} file(s) to the private disk.");

        if ($result['failed'] !== []) {
            $this->warn(sprintf('%d file(s) could not be moved and were left on the public disk:', count($result['failed'])));

            foreach ($result['failed'] as $path) {
                $this->line("  {$path}");
            }

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
