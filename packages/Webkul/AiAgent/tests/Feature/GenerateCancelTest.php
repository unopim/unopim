<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Webkul\AiAgent\Chat\ChatCancellation;
use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Services\EnrichmentService;
use Webkul\AiAgent\Services\ProductWriterService;
use Webkul\AiAgent\Services\VisionService;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

/**
 * Create an admin with generation permissions.
 */
function generateAdmin(array $permissions): Admin
{
    return Admin::factory()->create([
        'role_id' => Role::factory()->create(['permission_type' => 'custom', 'permissions' => $permissions])->id,
    ]);
}

/**
 * List files persisted by the generator.
 */
function storedGenerateImages(): array
{
    return File::glob(storage_path('app/public/ai-agent/images').'/*');
}

beforeEach(function (): void {
    $this->imagesBefore = storedGenerateImages();

    $this->admin = generateAdmin(['ai-agent', 'ai-agent.generate', 'catalog', 'catalog.products', 'catalog.products.create']);
    $this->actingAs($this->admin, 'admin');

    $this->credentialId = DB::table('ai_agent_credentials')->insertGetId([
        'label'      => 'Test',
        'provider'   => 'openai',
        'apiUrl'     => 'https://api.openai.com/v1',
        'apiKey'     => 'sk-test',
        'model'      => 'gpt-4o',
        'status'     => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->requestId = (string) Str::uuid();
});

afterEach(function (): void {
    File::delete(array_diff(storedGenerateImages(), $this->imagesBefore));
});

/**
 * Build a generation request with a cancellation ID.
 */
function generatePayload(int $credentialId, string $requestId): array
{
    return [
        'images'        => [UploadedFile::fake()->image('tee.jpg')],
        'credential_id' => $credentialId,
        'request_id'    => $requestId,
    ];
}

it('creates nothing when the admin stops while the image is analysed', function (): void {
    $this->mock(VisionService::class)
        ->shouldReceive('analyze')->once()
        ->andReturnUsing(function (): ImageProductContext {
            resolve(ChatCancellation::class)->request($this->admin->id, $this->requestId);

            return new ImageProductContext(attributes: ['name' => 'Tee']);
        });

    $this->mock(EnrichmentService::class)->shouldNotReceive('enrich');
    $this->mock(ProductWriterService::class)->shouldNotReceive('createProduct');

    $this->postJson(route('ai-agent.generate.process'), generatePayload($this->credentialId, $this->requestId))
        ->assertStatus(409)
        ->assertJson(['cancelled' => true, 'message' => trans('ai-agent::app.generate.cancelled')]);

    expect(storedGenerateImages())->toEqual($this->imagesBefore);
});

it('creates nothing when the admin stops while the content is written', function (): void {
    $this->mock(VisionService::class)->shouldReceive('analyze')->once()
        ->andReturn(new ImageProductContext(attributes: ['name' => 'Tee']));

    $this->mock(EnrichmentService::class)->shouldReceive('enrich')->once()
        ->andReturnUsing(function (ImageProductContext $ctx): ImageProductContext {
            resolve(ChatCancellation::class)->request($this->admin->id, $this->requestId);

            return $ctx;
        });

    $this->mock(ProductWriterService::class)->shouldNotReceive('createProduct');

    $this->postJson(route('ai-agent.generate.process'), generatePayload($this->credentialId, $this->requestId))
        ->assertStatus(409);
});

it('ignores a stop sent by another admin for the same request id', function (): void {
    resolve(ChatCancellation::class)->request($this->admin->id + 1000, $this->requestId);

    $this->mock(VisionService::class)->shouldReceive('analyze')->once()
        ->andReturn(new ImageProductContext(attributes: ['name' => 'Tee']));
    $this->mock(EnrichmentService::class)->shouldReceive('enrich')->once()->andReturnArg(0);
    $this->mock(ProductWriterService::class)->shouldReceive('createProduct')->once()->andReturnArg(0);

    $this->postJson(route('ai-agent.generate.process'), generatePayload($this->credentialId, $this->requestId))
        ->assertOk();
});

it('records a stop request for the signed-in admin only', function (): void {
    $this->postJson(route('ai-agent.generate.cancel'), ['request_id' => $this->requestId])
        ->assertOk()
        ->assertJson(['cancelled' => true]);

    $cancellation = resolve(ChatCancellation::class);

    expect($cancellation->requestedBy($this->admin->id, $this->requestId))->toBeTrue()
        ->and($cancellation->requestedBy($this->admin->id + 1, $this->requestId))->toBeFalse();
});

it('rejects a stop request without a valid request id', function (): void {
    $this->postJson(route('ai-agent.generate.cancel'), ['request_id' => 'nope'])
        ->assertUnprocessable();
});

it('refuses a stop request from a role without image generation access', function (): void {
    $this->actingAs(generateAdmin(['dashboard', 'ai-agent']), 'admin');

    $this->postJson(route('ai-agent.generate.cancel'), ['request_id' => $this->requestId])
        ->assertForbidden();
});
