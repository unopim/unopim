<?php

namespace Webkul\Installer\Database\Seeders;

use Illuminate\Database\Seeder;
use Webkul\AiAgent\Database\Seeders\AgenticPimConfigSeeder;
use Webkul\HistoryControl\Services\BaselineHistory;
use Webkul\Installer\Database\Seeders\Attribute\DatabaseSeeder as AttributeSeeder;
use Webkul\Installer\Database\Seeders\Category\DatabaseSeeder as CategorySeeder;
use Webkul\Installer\Database\Seeders\Core\DatabaseSeeder as CoreSeeder;
use Webkul\Installer\Database\Seeders\User\DatabaseSeeder as UserSeeder;
use Webkul\MagicAI\Database\Seeders\MagicAiPromptSeeder;
use Webkul\MagicAI\Database\Seeders\MagicAISystemPromptSeeder;
use Webkul\Measurement\Database\Seeders\MeasurementFamilySeeder;
use Webkul\User\Models\AdminProxy;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database, then give the seeded entities their first history version.
     *
     * @param  array  $parameters
     */
    public function run($parameters = []): void
    {
        $this->call(AttributeSeeder::class, false, ['parameters' => $parameters]);
        $this->call(CategorySeeder::class, false, ['parameters' => $parameters]);
        $this->call(CoreSeeder::class, false, ['parameters' => $parameters]);
        $this->call(MeasurementFamilySeeder::class, false, ['parameters' => $parameters]);
        $this->call(UserSeeder::class, false, ['parameters' => $parameters]);
        $this->call(MagicAiPromptSeeder::class, false, ['parameters' => $parameters]);
        $this->call(MagicAISystemPromptSeeder::class, false, ['parameters' => $parameters]);
        $this->call(AgenticPimConfigSeeder::class);

        resolve(BaselineHistory::class)->recordMissing(except: [AdminProxy::class]);
    }
}
