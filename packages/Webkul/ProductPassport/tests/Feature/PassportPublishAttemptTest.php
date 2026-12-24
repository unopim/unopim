<?php

use Illuminate\Support\Facades\Bus;
use Webkul\Core\Models\Locale;
use Webkul\Publication\Enums\PublicationStatus;
use Webkul\Publication\Enums\PublishAttemptStatus;
use Webkul\Publication\Jobs\PublishPassportForProductChannelJob;
use Webkul\Publication\Models\PublicationPublishAttempt;
use Webkul\Publication\Services\Publisher;

it('hands the panel an attempt to follow when a publish is queued', function (): void {
    [$product, $context] = $this->productWithSecretAndDppAttributes();

    $this->enablePassportPublishing($context->channel->code);
    $this->enablePublicTier($context->channel->code);

    $admin = $this->loginWithPermissions('all');

    Bus::fake();

    $response = $this->postJson(route('admin.catalog.passports.publish', $product->id), [
        'channel_id' => $context->channel->id,
        'locale_ids' => [$context->locale->id],
    ])->assertOk();

    $attempt = PublicationPublishAttempt::query()->latest('id')->first();

    expect($attempt)->not->toBeNull()
        ->and($attempt->requested_by_id)->toBe($admin->id)
        ->and($attempt->status)->toBe(PublishAttemptStatus::Queued)
        ->and($attempt->locale_ids)->toBe([$context->locale->id]);

    $response->assertJsonPath('attempt_url', route('admin.catalog.passports.publish_attempt', $attempt->id));

    Bus::assertDispatched(PublishPassportForProductChannelJob::class);
});

it('refuses locale ids sent with keys, so a dotted key cannot skip the channel check', function (): void {
    [$product, $context] = $this->productWithSecretAndDppAttributes();

    $this->enablePassportPublishing($context->channel->code);
    $this->enablePublicTier($context->channel->code);

    $this->loginWithPermissions('all');

    Bus::fake();

    $this->postJson(route('admin.catalog.passports.publish', $product->id), [
        'channel_id' => $context->channel->id,
        'locale_ids' => ['0' => $context->locale->id, 'a.b' => Locale::factory()->create()->id],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale_ids');

    Bus::assertNotDispatched(PublishPassportForProductChannelJob::class);
});

it('reports the published version once the job has run', function (): void {
    [$product, $context] = $this->productWithSecretAndDppAttributes();

    $this->enablePassportPublishing($context->channel->code);

    $admin = $this->loginWithPermissions('custom', ['catalog.passport.view', 'catalog.passport.publish']);

    $attempt = PublicationPublishAttempt::query()->create([
        'product_id'      => $product->id,
        'channel_id'      => $context->channel->id,
        'type'            => 'dpp',
        'locale_ids'      => [$context->locale->id],
        'status'          => PublishAttemptStatus::Queued,
        'requested_by_id' => $admin->id,
    ]);

    (new PublishPassportForProductChannelJob(
        $product->id,
        $context->channel->id,
        'dpp',
        [$context->locale->id],
        $admin->id,
        $attempt->id,
    ))->handle(resolve(Publisher::class));

    $response = $this->getJson(route('admin.catalog.passports.publish_attempt', $attempt->id))
        ->assertOk()
        ->assertJsonPath('status', PublishAttemptStatus::Completed->value)
        ->assertJsonPath('settled', true)
        ->assertJsonPath('refused', false)
        ->assertJsonPath('refused_message', null)
        ->assertJsonPath('locales.0.version', 1)
        ->assertJsonPath('locales.0.published', true);

    $locale = $response->json('locales.0');

    expect($locale['operator_link'])->toContain('tier=operator')
        ->and($locale['authority_link'])->toContain('tier=authority')
        ->and($locale['carrier_link'])->toContain('/carrier');
});

it('returns status without passport links unless the caller is the requesting publisher', function (bool $canPublish, string $owner): void {
    $version = $this->publishedPassportFixture();
    $permissions = ['catalog.passport.view'];

    if ($canPublish) {
        $permissions[] = 'catalog.passport.publish';
    }

    $admin = $this->loginWithPermissions('custom', $permissions);
    $attempt = PublicationPublishAttempt::query()->create([
        'product_id'      => $version->publication->product_id,
        'channel_id'      => $version->publication->channel_id,
        'type'            => 'dpp',
        'locale_ids'      => [$version->locale_id],
        'status'          => PublishAttemptStatus::Completed,
        'requested_by_id' => match ($owner) {
            'self'  => $admin->id,
            'other' => $this->createAdminWithPermissions('all')->id,
            'none'  => null,
        },
    ]);

    $this->getJson(route('admin.catalog.passports.publish_attempt', $attempt->id))
        ->assertOk()
        ->assertJsonPath('settled', true)
        ->assertJsonPath('locales.0.version', $version->version)
        ->assertJsonPath('locales.0.operator_link', null)
        ->assertJsonPath('locales.0.authority_link', null)
        ->assertJsonPath('locales.0.carrier_link', null);
})->with([
    'requester with view permission only' => [false, 'self'],
    'another publisher'                   => [true, 'other'],
    'attempt without a requester'         => [true, 'none'],
]);

it('settles an attempt whose payload was already current without claiming a new version', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $attempt = PublicationPublishAttempt::query()->create([
        'product_id' => $publication->product_id,
        'channel_id' => $publication->channel_id,
        'type'       => 'dpp',
        'locale_ids' => [$version->locale_id],
        'status'     => PublishAttemptStatus::Queued,
    ]);

    (new PublishPassportForProductChannelJob(
        $publication->product_id,
        $publication->channel_id,
        'dpp',
        [$version->locale_id],
        null,
        $attempt->id,
    ))->handle(resolve(Publisher::class));

    $this->loginWithPermissions('all');

    $this->getJson(route('admin.catalog.passports.publish_attempt', $attempt->id))
        ->assertOk()
        ->assertJsonPath('settled', true)
        ->assertJsonPath('locales.0.published', false)
        ->assertJsonPath('locales.0.version', 1);
});

it('marks the attempt refused and says why when the passport is withdrawn or redacted', function (PublicationStatus $status, string $messageKey): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $admin = $this->loginWithPermissions('all');

    $status === PublicationStatus::Redacted
        ? resolve(Publisher::class)->redactAll($publication, $admin->id, 'erasure request')
        : resolve(Publisher::class)->withdraw($publication);

    $attempt = PublicationPublishAttempt::query()->create([
        'product_id' => $publication->product_id,
        'channel_id' => $publication->channel_id,
        'type'       => 'dpp',
        'locale_ids' => [$version->locale_id],
        'status'     => PublishAttemptStatus::Queued,
    ]);

    (new PublishPassportForProductChannelJob(
        $publication->product_id,
        $publication->channel_id,
        'dpp',
        [$version->locale_id],
        null,
        $attempt->id,
    ))->handle(resolve(Publisher::class));

    $this->getJson(route('admin.catalog.passports.publish_attempt', $attempt->id))
        ->assertOk()
        ->assertJsonPath('settled', true)
        ->assertJsonPath('refused', true)
        ->assertJsonPath('refused_message', trans($messageKey));
})->with([
    'withdrawn' => [PublicationStatus::Withdrawn, 'passport::app.publications.publish-withdrawn'],
    'redacted'  => [PublicationStatus::Redacted, 'passport::app.publications.publish-redacted'],
]);

it('marks the attempt failed when the job dies', function (): void {
    [$product, $context] = $this->productWithSecretAndDppAttributes();

    $attempt = PublicationPublishAttempt::query()->create([
        'product_id' => $product->id,
        'channel_id' => $context->channel->id,
        'type'       => 'dpp',
        'locale_ids' => [$context->locale->id],
        'status'     => PublishAttemptStatus::Queued,
    ]);

    (new PublishPassportForProductChannelJob(
        $product->id,
        $context->channel->id,
        'dpp',
        [$context->locale->id],
        null,
        $attempt->id,
    ))->failed(new RuntimeException('worker died'));

    expect($attempt->refresh()->status)->toBe(PublishAttemptStatus::Failed);
});

it('keeps the attempt endpoint behind the passport view permission', function (): void {
    $version = $this->publishedPassportFixture();

    $attempt = PublicationPublishAttempt::query()->create([
        'product_id' => $version->publication->product_id,
        'channel_id' => $version->publication->channel_id,
        'type'       => 'dpp',
        'locale_ids' => [$version->locale_id],
        'status'     => PublishAttemptStatus::Queued,
    ]);

    $this->loginWithPermissions('custom', ['dashboard']);

    $this->getJson(route('admin.catalog.passports.publish_attempt', $attempt->id))
        ->assertForbidden();
});
