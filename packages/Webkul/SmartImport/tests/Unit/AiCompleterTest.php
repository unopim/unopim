<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Webkul\Core\RequestMemo;
use Webkul\MagicAI\Facades\MagicAI;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunAnalyser;

beforeEach(function (): void {
    $this->owner = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->actingAs($this->owner, 'admin');

    config(['smart_import.ai.enabled' => true]);

    magicAiEnabled(true);
});

function magicAiEnabled(bool $enabled): void
{
    DB::table('core_config')->updateOrInsert(
        ['code' => 'general.magic_ai.settings.enabled'],
        ['value' => $enabled ? '1' : '0', 'created_at' => now(), 'updated_at' => now()],
    );

    app(RequestMemo::class)->forget('core_config.');
}

function aiRun(int $adminId, string $csv): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', $csv);

    $run = SmartImportRun::query()->create(['admin_id' => $adminId, 'file_name' => 'erp.csv', 'file_path' => $path, 'state' => RunState::Uploaded]);

    app(RunAnalyser::class)->analyse($run);

    return $run->refresh();
}

function aiAnswers(string $answer, ?array &$prompts = null): void
{
    $prompts = [];

    MagicAI::shouldReceive('useDefault')->andReturnSelf();
    MagicAI::shouldReceive('setSystemPrompt')->andReturnSelf();
    MagicAI::shouldReceive('setPrompt')->andReturnUsing(function (string $prompt) use (&$prompts) {
        $prompts[] = $prompt;

        return MagicAI::getFacadeRoot();
    });
    MagicAI::shouldReceive('ask')->andReturn($answer);
}

function aiTargets(SmartImportRun $run): array
{
    return array_column($run->definition['targets'], 'to', 'from');
}

it('does nothing when disabled', function () {
    config(['smart_import.ai.enabled' => false]);
    MagicAI::shouldReceive('useDefault')->never();

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku'])
        ->and($run->analysis['matches'])->toBe(['SKU' => 'name']);
});

it('does nothing when MagicAI is off', function () {
    magicAiEnabled(false);
    MagicAI::shouldReceive('useDefault')->never();

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku']);
});

it('maps only columns nothing else mapped', function () {
    aiAnswers('{"Teile-Bez.":"name","SKU":"price"}');

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku', 'Teile-Bez.' => 'name'])
        ->and($run->analysis['matches'])->toBe(['SKU' => 'name', 'Teile-Bez.' => 'ai']);
});

it('accepts an answer wrapped in a code fence', function () {
    aiAnswers("```json\n{\"Teile-Bez.\":\"name\"}\n```");

    expect(aiTargets(aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n")))->toHaveKey('Teile-Bez.');
});

it('ignores answers it cannot use', function (string $csv, string $answer, array $expected) {
    aiAnswers($answer);

    $run = aiRun($this->owner->id, $csv);

    expect(aiTargets($run))->toBe($expected)
        ->and($run->analysis['matches'])->not->toContain('ai');
})->with([
    'unknown target'     => ["SKU,Teile-Bez.\nA-1,Bohrer\n", '{"Teile-Bez.":"no_such_field"}', ['SKU' => 'sku']],
    'column not in file' => ["SKU,Teile-Bez.\nA-1,Bohrer\n", '{"Ghost":"name"}', ['SKU' => 'sku']],
    'slot already taken' => ["SKU,Name,Teile-Bez.\nA-1,Drill,Bohrer\n", '{"Teile-Bez.":"name"}', ['SKU' => 'sku', 'Name' => 'name']],
    'values do not fit'  => ["Teile-Bez.\nhttps://shop.test/a\n", '{"Teile-Bez.":"name"}', []],
    'not JSON'           => ["SKU,Teile-Bez.\nA-1,Bohrer\n", 'Sorry, I cannot help with that.', ['SKU' => 'sku']],
    'not a map'          => ["SKU,Teile-Bez.\nA-1,Bohrer\n", '["name"]', ['SKU' => 'sku']],
]);

it('reports a provider failure and still completes the analysis', function () {
    Exceptions::fake();

    MagicAI::shouldReceive('useDefault')->andReturnSelf();
    MagicAI::shouldReceive('setSystemPrompt')->andReturnSelf();
    MagicAI::shouldReceive('setPrompt')->andReturnSelf();
    MagicAI::shouldReceive('ask')->andThrow(new RuntimeException('provider down'));

    $run = aiRun($this->owner->id, "SKU,Teile-Bez.\nA-1,Bohrer\n");

    expect(aiTargets($run))->toBe(['SKU' => 'sku']);

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'provider down');
});

it('sends headers and only the configured samples', function () {
    $csv = "SKU,Teile-Bez.\nA-1,Bohrer1\nA-2,Bohrer2\nA-3,Bohrer3\nA-4,Bohrer4\nA-5,Bohrer5\n";

    config(['smart_import.ai.samples' => 0]);
    aiAnswers('{}', $none);
    aiRun($this->owner->id, $csv);

    expect($none)->toHaveCount(1)
        ->and($none[0])->toContain('Teile-Bez.')->not->toContain('Bohrer')->not->toContain('A-1');

    Mockery::close();
    config(['smart_import.ai.samples' => 3]);
    aiAnswers('{}', $some);
    aiRun($this->owner->id, $csv);

    expect(substr_count($some[0], 'Bohrer'))->toBe(3)->and($some[0])->not->toContain('A-1');
});

it('asks nothing when every column is mapped', function () {
    MagicAI::shouldReceive('useDefault')->never();

    aiRun($this->owner->id, "SKU,Name\nA-1,Drill\n");
});
