<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Webkul\Attribute\Models\AttributeFamilyProxy;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Core\Models\Locale;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductProxy;
use Webkul\Publication\Contracts\LotReleaseResolver;
use Webkul\Publication\Enums\PublicationStatus;
use Webkul\Publication\Events\PublicationPublished;
use Webkul\Publication\Exceptions\ImmutableVersionException;
use Webkul\Publication\Listeners\SyncPublicationGtin;
use Webkul\Publication\Models\Publication;
use Webkul\Publication\Models\PublicationGtinProxy;
use Webkul\Publication\Models\PublicationRelease;
use Webkul\Publication\Models\PublicationVersion;
use Webkul\Publication\Services\NullLotReleaseResolver;
use Webkul\Publication\Services\Publisher;

/**
 * Return the key of the GTIN attribute in the product's common values.
 */
function gtinAttributeCode(Product $product, string $gtin): string
{
    return (string) array_key_first(array_filter($product->values['common'], fn (mixed $value): bool => $value === $gtin));
}

it('binds the null lot resolver by default so qualified scans behave like unqualified ones', function (): void {
    expect(resolve(LotReleaseResolver::class))->toBeInstanceOf(NullLotReleaseResolver::class);

    [, , $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    $live = '/p/'.$publication->uuid.'/'.$versions[0]->locale->code;

    $this->get('/01/4006381333931/10/LOT-1')->assertRedirect($live);
    $this->get('/01/4006381333931/21/SN0001')->assertRedirect($live);
    $this->get('/01/4006381333931/10/LOT-1/21/SN0001')->assertRedirect($live);
});

it('routes a scanned lot to the release the bound resolver names', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    app()->bind(LotReleaseResolver::class, fn (): LotReleaseResolver => new class implements LotReleaseResolver
    {
        /**
         * Route lot L1 to the first release and every other lot to the live passport.
         */
        public function resolve(Publication $publication, ?string $lot, ?string $serial): ?PublicationRelease
        {
            return $lot === 'L1' ? $publication->releases()->where('sequence', 1)->first() : null;
        }
    });

    $this->get('/01/4006381333931/10/L1')
        ->assertRedirect('/p/'.$publication->uuid.'/r/1/'.$versions[0]->locale->code)
        ->assertHeader('Vary', 'Accept-Language');
});

it('hands the resolver the lot and the serial from the route on all three qualifier routes', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931');

    $recorder = new class implements LotReleaseResolver
    {
        /** @var list<array{0: ?string, 1: ?string}> */
        public array $calls = [];

        /**
         * Record the lot and serial the route hands over, resolving no release.
         */
        public function resolve(Publication $publication, ?string $lot, ?string $serial): ?PublicationRelease
        {
            $this->calls[] = [$lot, $serial];

            return null;
        }
    };

    app()->instance(LotReleaseResolver::class, $recorder);

    $this->get('/01/4006381333931/10/L1')->assertRedirect();
    $this->get('/01/4006381333931/21/S1')->assertRedirect();
    $this->get('/01/4006381333931/10/L1/21/S1')->assertRedirect();

    expect($recorder->calls)->toBe([['L1', null], [null, 'S1'], ['L1', 'S1']]);
});

it('lands a lot the bound resolver does not know on the live passport rather than a dead end', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    app()->bind(LotReleaseResolver::class, fn (): LotReleaseResolver => new class implements LotReleaseResolver
    {
        /**
         * Resolve no release so the scan falls back to the live passport.
         */
        public function resolve(Publication $publication, ?string $lot, ?string $serial): ?PublicationRelease
        {
            return null;
        }
    });

    $this->get('/01/4006381333931/10/UNKNOWN')
        ->assertRedirect('/p/'.$publication->uuid.'/'.$versions[0]->locale->code);
});

it('404s a qualifier outside the GS1 grammar instead of guessing', function (): void {
    $this->publishGtinPassport('4006381333931');

    $this->get('/01/4006381333931/10/'.str_repeat('A', 21))->assertNotFound();
    $this->get('/01/4006381333931/21/bad%7Cpipe')->assertNotFound();
    $this->get('/01/4006381333931/10/LOT1%0A')->assertNotFound();
});

it('keeps resolving a gtin the publication carried before a correction', function (): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '10614141000415']]);
    $product->save();

    $corrected = resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp');

    expect($corrected)->not->toBeNull()
        ->and($publication->fresh()->gtin)->toBe('10614141000415')
        ->and($publication->gtins()->pluck('gtin')->all())->toEqualCanonicalizing(['4006381333931', '10614141000415']);

    $live = '/p/'.$publication->uuid.'/'.$versions[0]->locale->code;

    $this->get('/01/10614141000415')->assertRedirect($live);
    $this->get('/01/4006381333931')->assertRedirect($live);
});

it('resolves a retired gtin to the publication that carried it most recently', function (int $firstOffset, int $secondOffset, int $expected): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931', 2);
    $publications = [$versions[0]->publication->fresh(), $versions[1]->publication->fresh()];

    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '10614141000415']]);
    $product->save();

    foreach ([0, 1] as $index) {
        resolve(Publisher::class)->publish($product, $channels[$index], $versions[$index]->locale, 'dpp');
    }

    $base = now()->startOfSecond();

    foreach ([0 => $firstOffset, 1 => $secondOffset] as $index => $offset) {
        DB::table('publication_gtins')
            ->where('publication_id', $publications[$index]->id)
            ->where('gtin', '4006381333931')
            ->update(['recorded_at' => $base->copy()->addSeconds($offset)]);
    }

    $this->get('/01/4006381333931')
        ->assertRedirect('/p/'.$publications[$expected]->uuid.'/'.$versions[$expected]->locale->code);
})->with([
    'later on the higher channel'    => [-3600, 0, 1],
    'later on the lower channel'     => [0, -3600, 0],
    'same instant, highest id wins'  => [0, 0, 1],
]);

it('prefers a published carrier of a retired gtin over a newer one that was withdrawn', function (): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931', 2);
    $publications = [$versions[0]->publication->fresh(), $versions[1]->publication->fresh()];

    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '10614141000415']]);
    $product->save();

    foreach ([0, 1] as $index) {
        resolve(Publisher::class)->publish($product, $channels[$index], $versions[$index]->locale, 'dpp');
    }

    $base = now()->startOfSecond();

    DB::table('publication_gtins')->where('publication_id', $publications[0]->id)->where('gtin', '4006381333931')->update(['recorded_at' => $base->copy()->subHour()]);
    DB::table('publication_gtins')->where('publication_id', $publications[1]->id)->where('gtin', '4006381333931')->update(['recorded_at' => $base]);

    $publications[1]->update(['status' => PublicationStatus::Withdrawn]);

    $this->get('/01/4006381333931')
        ->assertRedirect('/p/'.$publications[0]->uuid.'/'.$versions[0]->locale->code);

    $publications[0]->update(['status' => PublicationStatus::Withdrawn]);

    $this->get('/01/4006381333931')
        ->assertRedirect('/p/'.$publications[1]->uuid.'/'.$versions[1]->locale->code);
});

it('loads only the winning publication and version when a retired gtin has many withdrawn carriers', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    DB::table('publications')->where('id', $publication->id)->update(['gtin' => '10614141000415']);

    $now = now();
    $stamp = $now->toDateTimeString();
    $later = $now->copy()->addMinute()->toDateTimeString();

    $productRows = [];

    for ($i = 1; $i <= 250; $i++) {
        $productRows[] = [
            'sku'         => 'withdrawn-gtin-'.$i,
            'type'        => 'simple',
            'values'      => '[]',
            'created_at'  => $stamp,
            'updated_at'  => $stamp,
        ];
    }

    DB::table('products')->insert($productRows);

    $productIds = DB::table('products')->where('sku', 'like', 'withdrawn-gtin-%')->orderBy('id')->pluck('id')->all();

    $publicationRows = [];

    foreach ($productIds as $productId) {
        $publicationRows[] = [
            'uuid'       => (string) Str::uuid(),
            'product_id' => $productId,
            'channel_id' => $publication->channel_id,
            'type'       => 'dpp',
            'status'     => PublicationStatus::Withdrawn->value,
            'gtin'       => '10614141000415',
            'created_at' => $stamp,
            'updated_at' => $stamp,
        ];
    }

    DB::table('publications')->insert($publicationRows);

    $publicationIds = DB::table('publications')->whereIn('product_id', $productIds)->orderBy('id')->pluck('id')->all();

    $versionRows = [];
    $historyRows = [];

    foreach ($publicationIds as $publicationId) {
        $versionRows[] = [
            'publication_id' => $publicationId,
            'locale_id'      => $versions[0]->locale_id,
            'version'        => 1,
            'checksum'       => hash('sha256', 'withdrawn-'.$publicationId),
            'is_current'     => true,
            'published_at'   => $stamp,
            'created_at'     => $stamp,
            'updated_at'     => $stamp,
        ];

        $historyRows[] = [
            'publication_id' => $publicationId,
            'gtin'           => '4006381333931',
            'recorded_at'    => $later,
            'created_at'     => $stamp,
            'updated_at'     => $stamp,
        ];
    }

    DB::table('publication_versions')->insert($versionRows);
    DB::table('publication_gtins')->insert($historyRows);

    $loaded = ['publications' => 0, 'versions' => 0];

    Event::listen('eloquent.retrieved: '.Publication::class, function () use (&$loaded): void {
        $loaded['publications']++;
    });
    Event::listen('eloquent.retrieved: '.PublicationVersion::class, function () use (&$loaded): void {
        $loaded['versions']++;
    });

    $this->get('/01/4006381333931')
        ->assertRedirect('/p/'.$publication->uuid.'/'.$versions[0]->locale->code);

    expect($loaded)->toBe(['publications' => 1, 'versions' => 1]);
});

it('stops resolving a revoked gtin from the history', function (): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '10614141000415']]);
    $product->save();

    resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp');

    $publication->gtins()->where('gtin', '4006381333931')->first()->revoke();

    $this->get('/01/4006381333931')->assertNotFound();
    $this->get('/01/10614141000415')->assertRedirect('/p/'.$publication->uuid.'/'.$versions[0]->locale->code);
});

it('keeps a revoked history row append-only apart from the revocation itself', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931');

    $row = $versions[0]->publication->fresh()->gtins()->first();

    expect(fn (): bool => $row->update(['gtin' => '10614141000415']))->toThrow(ImmutableVersionException::class)
        ->and(fn (): ?bool => $row->delete())->toThrow(ImmutableVersionException::class);

    $row = $row->fresh();
    $row->revoke();

    expect($row->fresh()->revoked_at)->not->toBeNull()
        ->and(fn (): ?bool => $row->fresh()->forceFill(['revoked_at' => null])->save())->toThrow(ImmutableVersionException::class);
});

it('revokes a retired gtin through the artisan command', function (): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '10614141000415']]);
    $product->save();

    resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp');

    $this->artisan('unopim:publication:revoke-gtin', ['gtin' => '4006381333931'])->assertSuccessful();

    expect($publication->gtins()->where('gtin', '4006381333931')->first()->revoked_at)->not->toBeNull()
        ->and($publication->gtins()->where('gtin', '10614141000415')->first()->revoked_at)->toBeNull();

    $this->get('/01/4006381333931')->assertNotFound();
});

it('refuses to revoke a gtin a publication still carries', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931');

    $this->artisan('unopim:publication:revoke-gtin', ['gtin' => '4006381333931'])->assertFailed();

    expect($versions[0]->publication->fresh()->gtins()->first()->revoked_at)->toBeNull();
});

it('rejects a malformed gtin in the revoke command', function (): void {
    $this->artisan('unopim:publication:revoke-gtin', ['gtin' => 'not-a-gtin'])->assertFailed();
});

it('rejects a malformed publication uuid in the revoke command', function (?string $uuid): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '10614141000415']]);
    $product->save();

    resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp');

    $parameters = [
        'gtin'          => '4006381333931',
        '--publication' => $uuid,
    ];

    $this->artisan('unopim:publication:revoke-gtin', $parameters)
        ->expectsOutputToContain('The publication must be a valid UUID.')
        ->assertFailed();

    expect($publication->gtins()->where('gtin', '4006381333931')->first()->revoked_at)->toBeNull();

    $exitCode = Artisan::call('unopim:publication:revoke-gtin', $parameters);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('The publication must be a valid UUID.')
        ->and($publication->gtins()->where('gtin', '4006381333931')->first()->revoked_at)->toBeNull();
})->with([
    'not-a-uuid' => ['not-a-uuid'],
    'zero'       => ['0'],
    'empty'      => [''],
    'bare'       => [null],
]);

it('rejects a bare or empty publication option on the command line', function (string $option): void {
    $process = new Process([
        PHP_BINARY,
        'artisan',
        'unopim:publication:revoke-gtin',
        '00000000',
        $option,
    ], base_path());

    $process->run();

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput().$process->getErrorOutput())->toContain('The publication must be a valid UUID.');
})->with([
    'bare'  => ['--publication'],
    'empty' => ['--publication='],
]);

it('does not resolve a serial containing an encoded slash, a known limitation of the route grammar', function (): void {
    $this->publishGtinPassport('4006381333931');

    $this->get('/01/4006381333931/21/A%2F1')->assertNotFound();
});

it('skips the gtin writes when a publish carries the gtin the publication already has', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    DB::enableQueryLog();

    resolve(SyncPublicationGtin::class)->handle(new PublicationPublished($publication, $versions[0]));

    $writes = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => (str_contains($sql, 'publication_gtins') && ! str_starts_with($sql, 'select')) || preg_match('/^update .publications. set .gtin. =/i', $sql) === 1);

    expect($writes)->toBeEmpty()
        ->and($publication->gtins()->count())->toBe(1);
});

it('warns and falls back to live when the lot resolver returns a release of another publication', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931', 2);
    $publication = $versions[0]->publication->fresh();
    $foreign = $versions[1]->publication->fresh()->releases()->where('sequence', 1)->first();

    app()->bind(LotReleaseResolver::class, fn (): LotReleaseResolver => new class($foreign) implements LotReleaseResolver
    {
        public function __construct(private readonly PublicationRelease $release) {}

        /**
         * Always return the other publication's release.
         */
        public function resolve(Publication $publication, ?string $lot, ?string $serial): ?PublicationRelease
        {
            return $this->release;
        }
    });

    Log::spy();

    $this->get('/01/4006381333931/10/L1')
        ->assertRedirect('/p/'.$publication->uuid.'/'.$versions[0]->locale->code);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'another publication') && $context['release_id'] === $foreign->id)
        ->once();
});

it('keeps a gtin outside the route grammar as routing metadata only, never in the history', function (string $gtin): void {
    [, , $versions] = $this->publishGtinPassport($gtin);
    $publication = $versions[0]->publication->fresh();

    expect($publication->gtin)->toBe($gtin)
        ->and($publication->alias_identifier)->toBeNull()
        ->and($publication->gtins()->count())->toBe(0);
})->with([
    'separator inside'   => ['4006381-333931'],
    'longer than gtin14' => ['4006381333931000'],
    'trailing line feed' => ["40063813339310\n"],
]);

it('refreshes recorded_at when a publication takes a gtin back, leaving a revocation alone', function (): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $republishWith = function (string $gtin) use ($product, $gtinCode, $channels, $versions): void {
        $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => $gtin]]);
        $product->save();

        resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp');
    };

    $republishWith('10614141000415');

    $longAgo = now()->subYear()->startOfSecond();

    DB::table('publication_gtins')
        ->where('publication_id', $publication->id)
        ->where('gtin', '4006381333931')
        ->update(['recorded_at' => $longAgo, 'revoked_at' => $longAgo]);

    $republishWith('4006381333931');

    $row = $publication->gtins()->where('gtin', '4006381333931')->firstOrFail();

    expect($publication->gtins()->count())->toBe(2)
        ->and($row->recorded_at->greaterThan($longAgo))->toBeTrue()
        ->and($row->revoked_at?->equalTo($longAgo))->toBeTrue();
});

it('backfills only well-formed gtins into the history', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931', 2);
    [$wellFormed, $malformed] = [$versions[0]->publication_id, $versions[1]->publication_id];

    DB::table('publications')->where('id', $malformed)->update(['gtin' => "40063813339310\n"]);
    DB::table('publication_gtins')->delete();

    $migration = require base_path('packages/Webkul/Publication/src/Database/Migrations/2026_09_04_000013_create_publication_gtins_table.php');

    (fn (): mixed => $this->backfill())->call($migration);

    expect(DB::table('publication_gtins')->where('publication_id', $wellFormed)->pluck('gtin')->all())->toBe(['4006381333931'])
        ->and(DB::table('publication_gtins')->where('publication_id', $malformed)->exists())->toBeFalse();
});

it('re-runs the gtin history migration without failing on the existing table or duplicating rows', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931', 2);
    $publicationIds = collect($versions)->pluck('publication_id')->all();

    DB::table('publication_gtins')->where('publication_id', $publicationIds[1])->delete();

    $migration = require base_path('packages/Webkul/Publication/src/Database/Migrations/2026_09_04_000013_create_publication_gtins_table.php');

    $migration->up();
    $migration->up();

    expect(DB::table('publication_gtins')->whereIn('publication_id', $publicationIds)->orderBy('publication_id')->pluck('gtin')->all())
        ->toBe(['4006381333931', '4006381333931']);
});

it('rolls the gtin update back when the history write fails, so the next publish retries it', function (): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '10614141000415']]);
    $product->save();

    $failing = true;

    DB::listen(function (QueryExecuted $query) use (&$failing): void {
        if ($failing && str_contains($query->sql, 'publication_gtins') && str_starts_with(strtolower($query->sql), 'insert')) {
            throw new RuntimeException('history write failed');
        }
    });

    expect(fn (): mixed => resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp'))
        ->toThrow(RuntimeException::class);

    expect($publication->fresh()->gtin)->toBe('4006381333931')
        ->and(PublicationGtinProxy::modelClass()::query()->where('gtin', '10614141000415')->exists())->toBeFalse();

    $live = '/p/'.$publication->uuid.'/'.$versions[0]->locale->code;

    $this->get('/01/4006381333931')->assertRedirect($live);
    $this->get('/01/10614141000415')->assertNotFound();

    $failing = false;

    expect(resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp'))->toBeNull();

    expect($publication->fresh()->gtin)->toBe('10614141000415')
        ->and($publication->gtins()->where('gtin', '10614141000415')->exists())->toBeTrue();

    $this->get('/01/4006381333931')->assertRedirect($live);
    $this->get('/01/10614141000415')->assertRedirect($live);
});

it('retries the gtin sync when a correction is taken back to an earlier gtin', function (bool $revokeEarlier): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();
    $gtinCode = gtinAttributeCode($product, '4006381333931');

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '10614141000415']]);
    $product->save();

    resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp');

    expect($publication->fresh()->gtin)->toBe('10614141000415');

    if ($revokeEarlier) {
        $publication->gtins()->where('gtin', '4006381333931')->firstOrFail()->revoke();
    }

    $product->values = array_replace_recursive($product->values, ['common' => [$gtinCode => '4006381333931']]);
    $product->save();

    $failing = true;

    DB::listen(function (QueryExecuted $query) use (&$failing): void {
        if ($failing && str_contains($query->sql, 'publication_gtins') && str_starts_with(strtolower($query->sql), 'insert')) {
            throw new RuntimeException('history write failed');
        }
    });

    expect(fn (): mixed => resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp'))
        ->toThrow(RuntimeException::class);

    expect($publication->fresh()->gtin)->toBe('10614141000415');

    $failing = false;

    expect(resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp'))->toBeNull();

    $publication->refresh();

    expect($publication->gtin)->toBe('4006381333931')
        ->and($publication->gtins()->where('gtin', '4006381333931')->firstOrFail()->revoked_at !== null)->toBe($revokeEarlier);

    $this->get('/01/4006381333931')->assertRedirect('/p/'.$publication->uuid.'/'.$versions[0]->locale->code);
})->with([
    'active'  => [false],
    'revoked' => [true],
]);

it('does not redispatch the publish event when the publication already carries the gtin but its history row is missing', function (): void {
    [$product, $channels, $versions] = $this->publishGtinPassport('4006381333931');
    $publication = $versions[0]->publication->fresh();

    DB::table('publication_gtins')->where('publication_id', $publication->id)->delete();

    $events = 0;

    Event::listen(PublicationPublished::class, function () use (&$events): void {
        $events++;
    });

    expect(resolve(Publisher::class)->publish($product, $channels[0], $versions[0]->locale, 'dpp'))->toBeNull()
        ->and($events)->toBe(0)
        ->and($publication->gtins()->where('gtin', '4006381333931')->exists())->toBeFalse();
});

it('does not redispatch the publish event when every locale gtin is already in the history', function (): void {
    $gtinAttribute = $this->passportSourceAttribute(['value_per_locale' => 1]);
    $family = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create();

    $this->passportTemplateFor($family, [
        'dpp_gtin' => ['attribute' => $gtinAttribute, 'label' => 'GTIN', 'role' => 'gtin'],
    ]);

    $channel = ChannelProxy::factory()->create();
    $firstLocale = $channel->locales()->first() ?: tap(Locale::factory()->create(), fn ($locale) => $channel->locales()->attach($locale));
    $secondLocale = Locale::factory()->create();
    $channel->locales()->attach($secondLocale);

    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $family->id,
        'values'              => ['locale_specific' => [
            $firstLocale->code  => [$gtinAttribute->code => '4006381333931'],
            $secondLocale->code => [$gtinAttribute->code => '10614141000415'],
        ]],
    ]);

    $this->enablePublicTier($channel->code);
    $this->enablePassportPublishing($channel->code);

    resolve(Publisher::class)->publish($product, $channel, $firstLocale, 'dpp');
    $second = resolve(Publisher::class)->publish($product, $channel, $secondLocale, 'dpp');
    $publication = $second->publication->fresh();

    expect($publication->gtins()->orderBy('gtin')->pluck('gtin')->all())->toBe(['10614141000415', '4006381333931']);

    $events = 0;
    $gtinBefore = $publication->gtin;

    Event::listen(PublicationPublished::class, function () use (&$events): void {
        $events++;
    });

    foreach (range(1, 3) as $round) {
        expect(resolve(Publisher::class)->publish($product, $channel, $firstLocale, 'dpp'))->toBeNull()
            ->and(resolve(Publisher::class)->publish($product, $channel, $secondLocale, 'dpp'))->toBeNull();
    }

    expect($events)->toBe(0)
        ->and($publication->fresh()->gtin)->toBe($gtinBefore);
});

it('logs how many publications the history backfill skipped for a malformed gtin', function (): void {
    [, , $versions] = $this->publishGtinPassport('4006381333931', 2);

    DB::table('publications')->where('id', $versions[1]->publication_id)->update(['gtin' => '4006381-333931']);
    DB::table('publication_gtins')->delete();

    $migration = require base_path('packages/Webkul/Publication/src/Database/Migrations/2026_09_04_000013_create_publication_gtins_table.php');

    Log::spy();

    (fn (): mixed => $this->backfill())->call($migration);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'skipped') && $context['skipped'] === 1)
        ->once();
});

it('creates history rows through the factory', function (): void {
    $row = PublicationGtinProxy::modelClass()::factory()->create();

    expect($row->gtin)->toBe('04006381333931')
        ->and($row->revoked_at)->toBeNull()
        ->and($row->publication)->not->toBeNull();
});
