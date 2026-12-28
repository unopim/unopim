<?php

namespace Webkul\Installer\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Webkul\Installer\Helpers\DatabaseManager;

#[Description('Mark the configured database as installed after deployment setup completes')]
#[Signature('unopim:install:mark-complete {--if-populated : Only seal a database that already has an administrator}')]
class MarkInstalled extends Command
{
    public function handle(DatabaseManager $databaseManager): void
    {
        if ($this->option('if-populated') && ! $databaseManager->hasAdministrators()) {
            return;
        }

        $databaseManager->persistInstalledFlag();
    }
}
