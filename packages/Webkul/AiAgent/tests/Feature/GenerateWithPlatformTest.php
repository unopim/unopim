<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Services\EnrichmentService;
use Webkul\AiAgent\Services\ProductWriterService;
use Webkul\AiAgent\Services\VisionService;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

/**
 * Create an admin for platform generation tests.
 */
function platformGenerateAdmin(): Admin
{
    return Admin::factory()->create([
        'role_id' => Role::factory()->create([
            'permission_type' => 'custom',
            'permissions'     => ['ai-agent', 'ai-agent.generate', 'catalog', 'catalog.products', 'catalog.products.create'],
        ])->id,
    ]);
}

/**
 * List images on the configured disk.
 */
function generateImagesOnDisk(): array
{
    return File::glob(storage_path('app/public/ai-agent/images').'/*');
}

beforeEach(function (): void {
    $this->imagesBefore = generateImagesOnDisk();

    DB::table('ai_agent_credentials')->delete();
    MagicAIPlatform::query()->delete();

    $this->platform = MagicAIPlatform::create([
        'label'      => 'OpenAI',
        'provider'   => 'openai',
        'api_key'    => 'sk-test',
        'models'     => 'gpt-4o-mini',
        'status'     => true,
        'is_default' => true,
    ]);

    $this->actingAs(platformGenerateAdmin(), 'admin');
});

afterEach(function (): void {
    File::delete(array_diff(generateImagesOnDisk(), $this->imagesBefore));
});

it('offers the active Magic AI platforms on the generate page', function (): void {
    $this->get(route('ai-agent.generate.index'))
        ->assertOk()
        ->assertViewHas('platforms', fn (array $platforms): bool => collect($platforms)->pluck('id')->contains($this->platform->id));
});

it('generates a product with a Magic AI platform when no agent credential exists', function (): void {
    $this->mock(VisionService::class)
        ->shouldReceive('analyze')->once()
        ->withArgs(fn (string $image, int $credentialId, ?AiApiClient $apiClient): bool => $credentialId === 0
            && $apiClient?->getModel() === 'gpt-4o-mini'
            && $apiClient->getProvider() === 'openai')
        ->andReturn(new ImageProductContext(attributes: ['name' => 'Tee']));

    $this->mock(EnrichmentService::class)->shouldReceive('enrich')->once()->andReturnArg(0);
    $this->mock(ProductWriterService::class)->shouldReceive('createProduct')->once()->andReturnArg(0);

    $this->postJson(route('ai-agent.generate.process'), [
        'images'      => [UploadedFile::fake()->image('tee.jpg')],
        'platform_id' => $this->platform->id,
    ])->assertOk();
});

it('refuses a disabled platform', function (): void {
    $this->platform->update(['status' => false]);

    $this->mock(VisionService::class)->shouldNotReceive('analyze');

    $this->postJson(route('ai-agent.generate.process'), [
        'images'      => [UploadedFile::fake()->image('tee.jpg')],
        'platform_id' => $this->platform->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('platform_id');
});

it('asks for a platform when none is sent', function (): void {
    $this->postJson(route('ai-agent.generate.process'), [
        'images' => [UploadedFile::fake()->image('tee.jpg')],
    ])->assertUnprocessable()->assertJsonValidationErrors('platform_id');
});
