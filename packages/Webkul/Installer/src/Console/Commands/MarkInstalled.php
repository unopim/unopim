<?php

namespace Webkul\Installer\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Webkul\Installer\Helpers\DatabaseManager;

#[Description('Mark the configured database as installed after deployment setup completes')]
#[Signature('unopim:install:mark-complete')]
class MarkInstalled extends Command
{
    public function handle(DatabaseManager $databaseManager): void
    {
        $databaseManager->persistInstalledFlag();
    }
}
